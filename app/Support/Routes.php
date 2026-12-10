<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/** Rutas con nombre para el frontend: route('leads.show', id) en React. */
class Routes
{
    public static function manifest(): array
    {
        return collect(Route::getRoutes()->getRoutesByName())
            ->reject(fn ($r, $name) => str_starts_with($name, 'ignition.') || str_starts_with($name, 'storage.'))
            ->map(fn ($r) => '/' . ltrim($r->uri(), '/'))
            ->all();
    }
}
