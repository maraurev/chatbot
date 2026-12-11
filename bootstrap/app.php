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
        // Sesión vencida (419) en el panel: volver a la pantalla con un aviso, sin la página de error
        $exceptions->respond(function ($response, $e, $request) {
            if ($response->getStatusCode() === 419 && $request->header('X-Inertia')) {
                return back()->with('error', 'La sesión expiró. Vuelve a intentarlo.');
            }
            return $response;
        });
    })->create();
