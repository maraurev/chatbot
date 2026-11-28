<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', ['users' => User::with('lines')->orderByDesc('active')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('users.form', [
            'user' => new User(['role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]),
            'lines' => WhatsAppLine::orderBy('name')->get(),
            'userLines' => [],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create($data);
        $user->lines()->sync($request->input('lines', []));

        return redirect()->route('users.index')->with('ok', 'Usuario creado.');
    }

    public function edit(User $user)
    {
        return view('users.form', [
            'user' => $user,
            'lines' => WhatsAppLine::orderBy('name')->get(),
            'userLines' => $user->lines()->pluck('whatsapp_lines.id')->all(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        // No dejar el sistema sin ningún administrador activo
        $losesAdmin = $user->isAdmin() && $user->active && ($data['role'] !== 'admin' || ! $data['active']);
        if ($losesAdmin && User::where('role', 'admin')->where('active', true)->count() <= 1) {
            return back()->withInput()->with('error', 'Debe quedar al menos un administrador activo.');
        }
        if ($user->is($request->user()) && ! $data['active']) {
            return back()->withInput()->with('error', 'No puedes desactivar tu propio usuario.');
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        $user->lines()->sync($request->input('lines', []));

        return redirect()->route('users.index')->with('ok', 'Usuario actualizado.');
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
