<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Migra lo que corresponda: una sola base, o la central y la de cada empresa (multiempresa). */
class AppMigrate extends Command
{
    protected $signature = 'app:migrate';

    protected $description = 'Aplica migraciones según el modo (una empresa o multiempresa)';

    public function handle(): int
    {
        if (! config('tenancy.enabled')) {
            return $this->call('migrate', ['--force' => true]);
        }
        $this->info('Base central');
        $this->call('migrate', ['--path' => 'database/migrations/central', '--force' => true]);
        $this->info('Empresas');

        return $this->call('tenants:migrate');
    }
}
