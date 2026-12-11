<?php

namespace App\Console\Commands;

use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

class TenantsCreate extends Command
{
    protected $signature = 'tenants:create {slug : Subdominio, ej. pdmaquinaria}
        {name : Nombre de la empresa}
        {--admin-email= : Correo del admin de la empresa}
        {--admin-name=Administrador : Nombre del admin}
        {--preset= : Rubro inicial: alquiler_maquinaria, paquetes_turisticos, venta_productos}
        {--samples : Cargar catálogo e información de ejemplo del rubro}
        {--adopt= : Usar una base de datos que YA existe (por ejemplo la de la instalación de una sola empresa)}';

    protected $description = 'Crea una empresa: su base de datos, sus tablas y su admin inicial';

    public function handle(TenantManager $manager): int
    {
        if (! config('tenancy.enabled')) {
            $this->error('Activa la multiempresa primero: TENANCY_ENABLED=true en el .env');

            return self::FAILURE;
        }
        $adopt = $this->option('adopt');
        if (! $adopt && ! $this->option('admin-email')) {
            $this->error('Falta --admin-email');

            return self::FAILURE;
        }

        try {
            $r = $manager->create($this->argument('slug'), [
                'company' => $this->argument('name'),
                'admin_name' => $this->option('admin-name'),
                'admin_email' => $this->option('admin-email'),
                'preset' => $this->option('preset'),
                'samples' => (bool) $this->option('samples'),
            ], $adopt);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Empresa lista: {$r['tenant']->url('/login')}");
        if ($r['password']) {
            $this->line("Admin: {$this->option('admin-email')} / {$r['password']}  (anótalo: no se vuelve a mostrar)");
        } else {
            $this->line('Se usó la base existente: sus usuarios y datos se conservan.');
        }

        return self::SUCCESS;
    }
}
