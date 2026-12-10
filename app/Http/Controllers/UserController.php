<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Users/Index', [
            'users' => User::with('lines')->orderByDesc('active')->orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'roleLabel' => $u->roleLabel(),
                'isAdmin' => $u->isAdmin(), 'active' => $u->active, 'permissions' => array_values((array) $u->permissions),
                'lines' => $u->lines->pluck('id'), 'lineNames' => $u->lines->pluck('name'),
                'lastLogin' => $u->last_login_at?->diffForHumans() ?? 'Nunca', 'me' => $u->is($request->user()),
            ]),
            'modules' => User::MODULES,
            'lines' => WhatsAppLine::orderBy('name')->get(['id', 'name', 'display_phone']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create($data);
        $user->lines()->sync($request->input('lines', []));

        return back()->with('ok', 'Usuario creado.');
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        // No dejar el sistema sin ningún administrador activo
        $losesAdmin = $user->isAdmin() && $user->active && ($data['role'] !== 'admin' || ! $data['active']);
        if ($losesAdmin && User::where('role', 'admin')->where('active', true)->count() <= 1) {
            return back()->with('error', 'Debe quedar al menos un administrador activo.');
        }
        if ($user->is($request->user()) && ! $data['active']) {
            return back()->with('error', 'No puedes desactivar tu propio usuario.');
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        $user->lines()->sync($request->input('lines', []));

        return back()->with('ok', 'Usuario actualizado.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'No puedes eliminar tu propio usuario.');
        }
        if ($user->isAdmin() && User::where('role', 'admin')->count() <= 1) {
            return back()->with('error', 'No puedes eliminar al único administrador.');
        }

        $user->delete();

        return back()->with('ok', 'Usuario eliminado.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(array_keys(User::MODULES))],
            'lines' => ['nullable', 'array'],
            'lines.*' => ['integer', 'exists:whatsapp_lines,id'],
        ]);

        $data['active'] = $request->boolean('active');
        $data['permissions'] = $data['role'] === 'admin' ? [] : array_values($data['permissions'] ?? []);
        unset($data['lines']);

        return $data;
    }
}
