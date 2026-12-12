<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Meta envía el webhook sin token CSRF
        $middleware->validateCsrfTokens(except: ['webhook/whatsapp']);
        // Detrás de Cloudflare y Nginx: usar la IP real del visitante (límite de intentos de login por persona, no global)
        $middleware->trustProxies(at: '*');

        // Multiempresa: la empresa se elige por el subdominio antes que la sesión
        $middleware->prepend(\App\Http\Middleware\IdentifyTenant::class);

        $middleware->redirectGuestsTo(fn ($request) => $request->is('admin', 'admin/*') ? '/admin/login' : '/login');
        $middleware->redirectUsersTo(fn ($request) => $request->is('admin', 'admin/*') ? '/admin' : '/');

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'module' => \App\Http\Middleware\EnsureModuleAccess::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // En el panel (Inertia) nunca mostramos páginas de error técnicas: aviso en palabras simples
        // y a una pantalla que sí existe. Ej.: se eliminó la última conversación mientras la pantalla
        // seguía actualizándose sola, u otro admin borró lo que estabas viendo.
        $exceptions->respond(function ($response, $e, $request) {
            if (! $request->header('X-Inertia')) {
                return $response;
            }
            $status = $response->getStatusCode();
            $message = match (true) {
                $status === 419 => 'La sesión expiró. Vuelve a intentarlo.',
                $status === 404 => 'Eso ya no existe: pudo haber sido eliminado.',
                $status === 403 => 'No tienes permiso para hacer eso.',
                $status === 429 => 'Demasiados intentos seguidos. Espera un momento.',
                $status >= 500 && ! config('app.debug') => 'Algo salió mal. Vuelve a intentarlo en un momento.',
                default => null,
            };
            if (! $message) {
                return $response;
            }

            // A dónde volver sin caer otra vez en el error
            $current = '/' . trim($request->path(), '/');
            $parent = preg_replace('#/[^/]+$#', '', $current) ?: '/';
            $referer = $request->headers->get('referer');
            $refererPath = $referer ? (parse_url($referer, PHP_URL_PATH) ?: '/') : null;

            $target = match (true) {
                // la pantalla actual es la que ya no existe (o se actualizaba sola): subir un nivel
                $request->isMethod('GET') => $parent,
                $refererPath && $refererPath !== $current => $referer,
                default => $parent,
            };

            // Nunca redirigir a la misma pantalla que falló (evita bucles); ahí avisa el navegador
            if ((parse_url($target, PHP_URL_PATH) ?: '/') === $current) {
                return $response;
            }

            return redirect($target)->with('error', $message);
        });
    })->create();
