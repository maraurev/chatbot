<?php

namespace App\Http\Middleware;

use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** Datos que reciben todas las pantallas del panel (React). */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        // Panel de AndeanBot (dominio principal): sin datos de ninguna empresa
        if (app(\App\Tenancy\Tenancy::class)->isCentral()) {
            $admin = auth('platform')->user();

            return [
                ...parent::share($request),
                'platform' => config('andeanbot.name'),
                'company' => config('andeanbot.name'),
                'auth' => null,
                'admin' => $admin ? $admin->only('name', 'email') : null,
                'statuses' => [],
                'flash' => fn () => $this->flash($request),
            ];
        }

        $user = $request->user();

        return [
            ...parent::share($request),
            'company' => fn () => Setting::get('company_name', 'Mi empresa'),
            'platform' => config('andeanbot.name'),
            'auth' => fn () => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'isAdmin' => $user->isAdmin(),
                'roleLabel' => $user->roleLabel(),
                'modules' => collect(array_keys(User::MODULES))->push('lines', 'users')
                    ->filter(fn ($m) => $user->canAccess($m))->values(),
            ] : null,
            // Leads en la bolsa o que requieren atención (contador del menú)
            'waiting' => fn () => $user && $user->canAccess('leads')
                ? Lead::visibleTo($user)->where(fn ($q) => $q->where('status', 'requiere_atencion')
                    ->orWhere(fn ($p) => $p->whereNull('assigned_user_id')->whereIn('status', ['nuevo', 'en_proceso'])))->count()
                : 0,
            'statuses' => fn () => \App\Support\Present::statuses(),
            // Pestañas de Contactos (Clientes, Proveedores…) para "Guardar como…"
            'contactTypes' => fn () => \App\Models\ContactType::ordered()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'singular' => $t->singular(), 'isSystem' => $t->is_system]),
            'flash' => fn () => $this->flash($request),
        ];
    }

    private function flash(Request $request): array
    {
        return [
            'ok' => $request->session()->get('ok'),
            'error' => $request->session()->get('error'),
            'id' => $request->session()->get('ok') || $request->session()->get('error') ? uniqid() : null,
        ];
    }
}
