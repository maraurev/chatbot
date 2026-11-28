<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso en rutas: ->middleware('module:leads') */
class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canAccess($module)) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'error' => 'No tienes permiso para este módulo.'], 403);
            }
            return redirect()->route('dashboard')->with('error', 'No tienes permiso para entrar a ese módulo.');
        }

        return $next($request);
    }
}
