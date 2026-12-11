<?php

namespace App\Providers;

use App\Tenancy\Tenancy;
use App\Tenancy\Tenant;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Tenancy::class);
        // Multiempresa: la conexión por defecto pasa a ser la central (si está activada)
        $this->app->make(Tenancy::class)->bootstrap();
    }

    public function boot(): void
    {
        // Fechas en español ("hace 5 minutos", "viernes 27 de noviembre")
        Carbon::setLocale('es');

        if (Tenancy::enabled()) {
            $tenancy = $this->app->make(Tenancy::class);

            // Cada trabajo de la cola recuerda de qué empresa es y se ejecuta con su base de datos
            Queue::createPayloadUsing(fn () => ['tenant_id' => $tenancy->current()?->id]);
            Event::listen(JobProcessing::class, function (JobProcessing $e) use ($tenancy) {
                $id = $e->job->payload()['tenant_id'] ?? null;
                $tenant = $id ? Tenant::find($id) : null;
                $tenant ? $tenancy->initialize($tenant) : $tenancy->end();
            });
            Event::listen([JobProcessed::class, JobFailed::class], fn () => $tenancy->end());
        }
    }
}
