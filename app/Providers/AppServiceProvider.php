<?php

namespace App\Providers;

use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Fechas en español ("hace 5 minutos", "viernes 27 de noviembre")
        Carbon::setLocale(config('app.locale', 'es'));
    }
}
