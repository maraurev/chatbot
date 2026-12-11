<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si un administrador bloquea a un usuario o cierra sus sesiones,
 * se le saca del panel en su siguiente clic (o en la siguiente actualización en vivo).
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $epoch = $request->session()->get('auth_epoch');
        if ($epoch === null) {
            // Sesiones abiertas antes de esta función, o recordadas con "mantener sesión"
            $request->session()->put('auth_epoch', $user->session_epoch);
        } elseif ((int) $epoch !== (int) $user->session_epoch) {
            return $this->kick($request, 'Tu sesión fue cerrada por un administrador. Vuelve a ingresar.');
        }

        if (! $user->active) {
            return $this->kick($request, 'Tu usuario está bloqueado. Contacta al administrador.');
        }

        return $next($request);
    }

    private function kick(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
