<?php

namespace App\Console\Commands;

use App\Tenancy\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

class TenantsMigrate extends Command
{
    protected $signature = 'tenants:migrate {--tenant= : Solo una empresa (subdominio)}';

    protected $description = 'Aplica las migraciones pendientes en la base de cada empresa';

    public function handle(TenantManager $manager): int
    {
        $tenants = Tenant::query()->when($this->option('tenant'), fn ($q, $s) => $q->where('slug', $s))->orderBy('id')->get();
        $failed = 0;
        foreach ($tenants as $tenant) {
            $this->line("<info>{$tenant->slug}</info> ({$tenant->database})");
            try {
                $out = trim($manager->migrate($tenant));
                $this->line($out ? preg_replace('/^/m', '  ', $out) : '  sin cambios');
            } catch (\Throwable $e) {
                $failed++;
                $this->error('  ' . $e->getMessage());
            }
        }
        $this->info($tenants->count() . ' empresas revisadas' . ($failed ? ", {$failed} con error" : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
