<?php

namespace App\Console\Commands;

use App\Tenancy\PlatformAdmin as Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class PlatformAdmin extends Command
{
    protected $signature = 'platform:admin {email} {--name=Administrador AndeanBot}';

    protected $description = 'Crea (o reinicia la contraseña de) un administrador del panel de AndeanBot';

    public function handle(): int
    {
        $password = Str::password(16, symbols: false);
        Admin::updateOrCreate(['email' => $this->argument('email')], ['name' => $this->option('name'), 'password' => $password]);
        $this->info('Panel: https://' . config('tenancy.central_domain') . '/admin');
        $this->line("Usuario: {$this->argument('email')} / {$password}  (anótalo: no se vuelve a mostrar)");

        return self::SUCCESS;
    }
}
