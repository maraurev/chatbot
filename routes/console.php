<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Limpieza automática de archivos y conversaciones antiguas (nunca de clientes). Ver Configuración › Limpieza.
\Illuminate\Support\Facades\Schedule::command('app:limpiar')->dailyAt('04:10')->withoutOverlapping();
