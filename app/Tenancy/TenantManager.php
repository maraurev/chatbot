<?php

namespace App\Tenancy;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\BusinessPresets;
use App\Services\TemplateManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** Crea empresas (base de datos + tablas + admin inicial) y mantiene sus migraciones al día. */
class TenantManager
{
    public function __construct(private Tenancy $tenancy) {}

    public static function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/', $slug)
            && ! in_array($slug, config('tenancy.reserved'), true);
    }

    /**
     * @param  array{company:string, admin_name:string, admin_email:string, preset?:string|null, samples?:bool}  $setup
     * @return array{tenant:Tenant, password:string}
     */
    public function create(string $slug, array $setup, ?string $adoptDatabase = null): array
    {
        $slug = Str::lower(trim($slug));
        if (! self::validSlug($slug)) {
            throw new RuntimeException('Subdominio no válido: usa minúsculas, números o guiones (3 a 40 caracteres).');
        }
        if (Tenant::where('slug', $slug)->exists()) {
            throw new RuntimeException("Ya existe una empresa con el subdominio «{$slug}».");
        }

        $database = $adoptDatabase ?: config('tenancy.database_prefix') . str_replace('-', '_', $slug);
        $tenant = Tenant::create([
            'slug' => $slug, 'name' => $setup['company'], 'database' => $database,
            'status' => 'active', 'contact_email' => $setup['admin_email'] ?? null,
        ]);

        try {
            if (! $adoptDatabase) {
                $this->createDatabase($tenant);
            }
            $this->migrate($tenant);
            $password = $adoptDatabase ? '' : $this->tenancy->run($tenant, fn () => $this->seed($setup));
        } catch (\Throwable $e) {
            if (! $adoptDatabase) {
                $this->dropDatabase($tenant);
            }
            $tenant->delete();
            throw $e;
        }

        return ['tenant' => $tenant, 'password' => $password];
    }

    public function migrate(Tenant $tenant): string
    {
        return $this->tenancy->run($tenant, function () {
            Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations', '--force' => true]);

            return Artisan::output();
        });
    }

    public function createDatabase(Tenant $tenant): void
    {
        if (config('database.connections.central.driver') === 'sqlite') {
            File::ensureDirectoryExists(database_path('tenants'));
            touch(Tenancy::databaseFor($tenant));

            return;
        }
        $name = str_replace('`', '', $tenant->database);
        DB::connection('central')->statement("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public function dropDatabase(Tenant $tenant): void
    {
        if (config('database.connections.central.driver') === 'sqlite') {
            File::delete(Tenancy::databaseFor($tenant));

            return;
        }
        $name = str_replace('`', '', $tenant->database);
        DB::connection('central')->statement("DROP DATABASE IF EXISTS `{$name}`");
    }

    /** Datos iniciales de una empresa nueva. Devuelve la contraseña del admin. */
    private function seed(array $setup): string
    {
        $password = Str::password(14, symbols: false);
        $admin = User::create([
            'name' => $setup['admin_name'], 'email' => $setup['admin_email'], 'password' => $password,
            'role' => 'admin', 'active' => true,
        ]);

        Setting::setMany([
            'company_name' => $setup['company'],
            'bot_enabled' => '1',
            'ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'ai_model' => 'gemini-2.5-flash',
            'wa_api_version' => 'v21.0',
            'wa_verify_token' => Str::random(24),
        ]);

        $preset = $setup['preset'] ?? null;
        $data = $preset ? BusinessPresets::data($preset) : null;
        $profile = app(TemplateManager::class)->createProfile(
            $data ?? ['profile' => ['tone' => 'amable, cercano y profesional'], 'fields' => []],
            'Ventas',
            $data && ($setup['samples'] ?? false) ? 'add' : 'none',
        );
        $line = WhatsAppLine::create(['name' => 'Línea 1', 'bot_profile_id' => $profile->id]);
        $line->users()->attach($admin->id);

        return $password;
    }
}
