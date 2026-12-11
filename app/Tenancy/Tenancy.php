<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Cambia la conexión de la app a la base de la empresa actual (y su caché y sus archivos).
 * Se llama al identificar el subdominio de cada petición y antes de cada trabajo de la cola.
 */
class Tenancy
{
    private ?Tenant $tenant = null;
    private array $central = [];

    public static function enabled(): bool
    {
        return (bool) config('tenancy.enabled');
    }

    /** Se llama una vez al arrancar: la conexión por defecto pasa a ser la central. */
    public function bootstrap(): void
    {
        if (! self::enabled()) {
            return;
        }
        $default = config('database.default');
        $base = config("database.connections.{$default}");
        config([
            'database.connections.central' => $base,
            'database.connections.tenant' => $base,
            'database.default' => 'central',
            'queue.connections.database.connection' => 'central',   // la cola es una sola para todas las empresas
            'session.connection' => 'central',
        ]);
        $this->central = [
            'cache_prefix' => config('cache.prefix'),
            'local_root' => config('filesystems.disks.local.root'),
            'session_connection' => 'central',
        ];
    }

    public function initialize(Tenant $tenant): void
    {
        if ($this->tenant && $this->tenant->is($tenant)) {
            return;
        }

        config(['database.connections.tenant.database' => self::databaseFor($tenant)]);
        DB::purge('tenant');
        DB::setDefaultConnection('tenant');

        // Sesiones, caché y archivos de cada empresa, separados
        config([
            'session.connection' => 'tenant',
            'cache.prefix' => ($this->central['cache_prefix'] ?? 'andeanbot') . '_' . $tenant->slug,
            'filesystems.disks.local.root' => ($this->central['local_root'] ?? storage_path('app/private')) . '/tenants/' . $tenant->slug,
        ]);
        $this->forgetCaches();
        URL::forceRootUrl($tenant->url(''));

        $this->tenant = $tenant;
    }

    public function end(): void
    {
        if (! $this->tenant) {
            return;
        }
        DB::purge('tenant');
        DB::setDefaultConnection('central');
        config([
            'session.connection' => 'central',
            'cache.prefix' => $this->central['cache_prefix'] ?? config('cache.prefix'),
            'filesystems.disks.local.root' => $this->central['local_root'] ?? config('filesystems.disks.local.root'),
        ]);
        $this->forgetCaches();
        URL::forceRootUrl(null);
        $this->tenant = null;
    }

    public function current(): ?Tenant
    {
        return $this->tenant;
    }

    /** true cuando la multiempresa está activa y no hay empresa (panel de AndeanBot). */
    public function isCentral(): bool
    {
        return self::enabled() && $this->tenant === null;
    }

    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->initialize($tenant);
        try {
            return $callback($tenant);
        } finally {
            $previous ? $this->initialize($previous) : $this->end();
        }
    }

    public static function databaseFor(Tenant $tenant): string
    {
        return config('database.connections.central.driver') === 'sqlite'
            ? database_path("tenants/{$tenant->database}.sqlite")
            : $tenant->database;
    }

    private function forgetCaches(): void
    {
        app('cache')->forgetDriver(config('cache.default'));
        Cache::clearResolvedInstances();
        Storage::forgetDisk('local');
        app()->forgetInstance('session.store');
    }
}
