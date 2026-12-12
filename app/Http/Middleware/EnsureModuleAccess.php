<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso en rutas: ->middleware('module:leads') o ->middleware('module:leads,conversations') (cualquiera de los dos). */
class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        $user = $request->user();
        $allowed = $user && collect($modules)->contains(fn ($m) => $user->canAccess($m));

        if (! $allowed) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'error' => 'No tienes permiso para este módulo.'], 403);
            }
            return redirect()->route('dashboard')->with('error', 'No tienes permiso para entrar a ese módulo.');
        }

        return $next($request);
    }
}
