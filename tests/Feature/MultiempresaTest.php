<?php

namespace Tests\Feature;

use App\Jobs\ProcessIncomingMessage;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Tenancy\PlatformAdmin;
use App\Tenancy\Tenancy;
use App\Tenancy\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Un solo código, una base por empresa y un subdominio para cada una. */
class MultiempresaTest extends TestCase
{
    private const DOMAIN = 'andeanbot.test';

    public function createApplication()
    {
        foreach (['TENANCY_ENABLED' => 'true', 'CENTRAL_DOMAIN' => self::DOMAIN] as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();
        File::deleteDirectory(database_path('tenants'));
        Artisan::call('migrate', ['--path' => 'database/migrations/central', '--force' => true]);
    }

    protected function tearDown(): void
    {
        app(Tenancy::class)->end();
        File::deleteDirectory(database_path('tenants'));
        foreach (['TENANCY_ENABLED', 'CENTRAL_DOMAIN'] as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    private function company(string $slug, string $name): array
    {
        return app(TenantManager::class)->create($slug, ['company' => $name, 'admin_name' => 'Admin', 'admin_email' => "admin@{$slug}.pe", 'preset' => 'alquiler_maquinaria']);
    }

    private function url(string $slug, string $path = '/'): string
    {
        return "http://{$slug}." . self::DOMAIN . $path;
    }

    public function test_cada_empresa_tiene_su_propia_base_de_datos(): void
    {
        config(['cache.default' => 'database']); // como en producción: la caché de ajustes no se mezcla entre empresas
        $a = $this->company('pdmaquinaria', 'PDMaquinaria');
        $b = $this->company('cusco-tours', 'Cusco Tours');

        $this->assertFileExists(database_path('tenants/andeanbot_pdmaquinaria.sqlite'));
        $this->assertFileExists(database_path('tenants/andeanbot_cusco_tours.sqlite'));
        $this->assertNotEmpty($a['password']);

        $tenancy = app(Tenancy::class);
        $tenancy->run($a['tenant'], fn () => Lead::create(['status' => 'nuevo', 'name' => 'Cliente de PDM', 'contact_id' => \App\Models\Contact::create(['phone' => '51999'])->id]));
        // El lead quedó en el archivo de la base de PDMaquinaria, no en la central
        $pdo = new \PDO('sqlite:' . database_path('tenants/andeanbot_pdmaquinaria.sqlite'));
        $this->assertSame(1, (int) $pdo->query('select count(*) from leads')->fetchColumn());
        $this->assertFalse(DB::connection('central')->getSchemaBuilder()->hasTable('leads'));
        $this->assertSame(1, $tenancy->run($a['tenant'], fn () => Lead::count()));
        $this->assertSame(0, $tenancy->run($b['tenant'], fn () => Lead::count()));
        $this->assertSame('Cusco Tours', $tenancy->run($b['tenant'], fn () => Setting::get('company_name')));
        $this->assertSame('PDMaquinaria', $tenancy->run($a['tenant'], fn () => Setting::get('company_name')));
    }

    public function test_el_subdominio_elige_la_empresa_y_su_login(): void
    {
        $a = $this->company('pdmaquinaria', 'PDMaquinaria');
        $this->company('cusco-tours', 'Cusco Tours');

        $this->get($this->url('pdmaquinaria', '/login'))->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login')->where('company', 'PDMaquinaria'));
        $this->get($this->url('cusco-tours', '/login'))->assertInertia(fn ($p) => $p->where('company', 'Cusco Tours'));

        // El admin de una empresa no existe en la otra
        $this->post($this->url('cusco-tours', '/login'), ['email' => 'admin@pdmaquinaria.pe', 'password' => $a['password']])->assertSessionHasErrors('email');
        app(Tenancy::class)->end();
        $this->post($this->url('pdmaquinaria', '/login'), ['email' => 'admin@pdmaquinaria.pe', 'password' => $a['password']])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_subdominio_inexistente_o_empresa_suspendida(): void
    {
        $a = $this->company('pdmaquinaria', 'PDMaquinaria');
        $this->get($this->url('noexiste', '/login'))->assertNotFound()->assertInertia(fn ($p) => $p->component('Tenant/Unavailable')->where('suspended', false));

        $a['tenant']->update(['status' => 'suspended']);
        $this->get($this->url('pdmaquinaria', '/login'))->assertForbidden()->assertInertia(fn ($p) => $p->where('suspended', true));
        $this->post($this->url('pdmaquinaria', '/webhook/whatsapp'), [])->assertForbidden();
    }

    public function test_el_dominio_principal_solo_tiene_el_panel_de_andeanbot(): void
    {
        $this->get('http://' . self::DOMAIN . '/')->assertRedirect('/admin');
        $this->get('http://' . self::DOMAIN . '/leads')->assertRedirect('/admin');
        $this->get('http://' . self::DOMAIN . '/admin')->assertRedirect('/admin/login');
        $this->get('http://' . self::DOMAIN . '/privacidad')->assertOk();

        $this->company('pdmaquinaria', 'PDMaquinaria');
        $this->get($this->url('pdmaquinaria', '/admin/login'))->assertNotFound();
    }

    public function test_el_superadmin_crea_y_suspende_empresas_desde_el_panel(): void
    {
        $admin = PlatformAdmin::create(['name' => 'Marco', 'email' => 'marco@andeanbot.tech', 'password' => 'secreta123']);
        $base = 'http://' . self::DOMAIN;

        $this->post("{$base}/admin/login", ['email' => 'marco@andeanbot.tech', 'password' => 'secreta123'])->assertRedirect('/admin');
        $this->post("{$base}/admin/empresas", ['name' => 'Cusco Tours', 'slug' => 'admin', 'admin_name' => 'Ana', 'admin_email' => 'ana@ct.pe'])->assertSessionHasErrors('slug');
        $this->post("{$base}/admin/empresas", ['name' => 'Cusco Tours', 'slug' => 'cusco-tours', 'admin_name' => 'Ana', 'admin_email' => 'ana@ct.pe', 'preset' => 'paquetes_turisticos', 'samples' => true])
            ->assertSessionHasNoErrors()->assertSessionHas('created');

        $tenant = Tenant::where('slug', 'cusco-tours')->firstOrFail();
        $this->assertTrue(app(Tenancy::class)->run($tenant, fn () => User::where('email', 'ana@ct.pe')->exists()));

        $this->get("{$base}/admin")->assertInertia(fn ($p) => $p->component('Platform/Index')->where('tenants.0.slug', 'cusco-tours')->where('tenants.0.stats.lines', 1));

        $this->post("{$base}/admin/empresas/{$tenant->id}/estado");
        $this->assertSame('suspended', $tenant->fresh()->status);
    }

    public function test_los_trabajos_de_la_cola_se_ejecutan_en_la_base_de_su_empresa(): void
    {
        $a = $this->company('pdmaquinaria', 'PDMaquinaria');
        $this->company('cusco-tours', 'Cusco Tours');
        config(['queue.default' => 'database']);

        $tenancy = app(Tenancy::class);
        $tenancy->initialize($a['tenant']);
        dispatch(new \Tests\Feature\Support\RecordCompanyJob());
        $tenancy->end();

        $payload = json_decode(DB::connection('central')->table('jobs')->value('payload'), true);
        $this->assertSame($a['tenant']->id, $payload['tenant_id']);

        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);
        $this->assertSame('PDMaquinaria', \Tests\Feature\Support\RecordCompanyJob::$seen);
        $this->assertNull($tenancy->current(), 'Después del trabajo se vuelve al contexto central');
    }

    public function test_migrar_todas_las_empresas(): void
    {
        $this->company('pdmaquinaria', 'PDMaquinaria');
        $this->assertSame(0, Artisan::call('tenants:migrate'));
        $this->assertSame(0, Artisan::call('app:migrate'));
    }
}
