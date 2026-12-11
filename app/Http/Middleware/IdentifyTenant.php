<?php

namespace App\Http\Middleware;

use App\Tenancy\Tenancy;
use App\Tenancy\Tenant;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Elige la empresa por el subdominio (pdmaquinaria.andeanbot.tech) antes que todo lo demás,
 * para que la sesión, la caché y los datos ya sean los de esa empresa.
 * En el dominio principal solo existe el panel de AndeanBot (/admin) y las páginas públicas.
 */
class IdentifyTenant
{
    private const CENTRAL_PATHS = ['admin', 'privacidad', 'build', 'fonts', 'up', 'favicon.ico', 'robots.txt'];

    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Tenancy::enabled()) {
            return $next($request);
        }

        $central = strtolower(config('tenancy.central_domain'));
        $host = strtolower($request->getHost());
        $first = strtok($request->path(), '/');

        if ($host === $central || $host === "www.{$central}") {
            // Dominio principal: panel de AndeanBot
            if ($request->path() === '/' || ! in_array($first, self::CENTRAL_PATHS, true)) {
                return redirect('/admin');
            }

            return $next($request);
        }

        if (! str_ends_with($host, ".{$central}")) {
            abort(404);
        }
        $slug = substr($host, 0, -strlen(".{$central}"));
        $tenant = str_contains($slug, '.') ? null : Tenant::where('slug', $slug)->first();

        if (! $tenant || ! $tenant->isActive()) {
            return Inertia::render('Tenant/Unavailable', [
                'platform' => config('andeanbot.name'),
                'suspended' => (bool) $tenant,
                'home' => $request->getScheme() . '://' . $central,
            ])->toResponse($request)->setStatusCode($tenant ? 403 : 404);
        }

        if ($first === 'admin') {
            abort(404); // el panel de AndeanBot no existe dentro de una empresa
        }

        $this->tenancy->initialize($tenant);

        return $next($request);
    }
}
