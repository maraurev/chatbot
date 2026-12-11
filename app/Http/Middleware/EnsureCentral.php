<?php

namespace App\Http\Middleware;

use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** El panel de AndeanBot solo existe con la multiempresa activa y en el dominio principal. */
class EnsureCentral
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(Tenancy::class)->isCentral(), 404);

        return $next($request);
    }
}
