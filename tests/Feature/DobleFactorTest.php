<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Doble factor al ingresar y control de acceso por el administrador. */
class DobleFactorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->seller = User::create(['name' => 'Vendedora', 'email' => 'v@t.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads']]);
    }

    private function enable(User $user): string
    {
        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        return $secret;
    }

    private function codeFor(string $secret, int $offset = 0): string
    {
        return Totp::code($secret, intdiv(time(), Totp::PERIOD) + $offset);
    }

    public function test_totp_cumple_los_vectores_del_rfc_6238(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
    }

    public function test_activar_desde_mi_perfil_con_qr_y_codigo(): void
    {
        $this->actingAs($this->seller)->post('/mi-perfil/doble-factor')->assertRedirect();
        $secret = session('two_factor_setup');
        $this->assertNotNull($secret);
        $this->get('/mi-perfil')->assertInertia(fn ($p) => $p->where('twoFactor.enabled', false)->has('twoFactor.pending.uri'));

        $this->post('/mi-perfil/doble-factor/confirmar', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/mi-perfil/doble-factor/confirmar', ['code' => $this->codeFor($secret)])->assertSessionHasNoErrors();

        $this->assertTrue($this->seller->fresh()->hasTwoFactor());
        $this->get('/mi-perfil')->assertInertia(fn ($p) => $p->where('twoFactor.enabled', true)->where('twoFactor.codesLeft', 8)->has('recoveryCodes', 8));
    }

    public function test_ingresar_con_doble_factor_pide_el_codigo_y_no_acepta_reusarlo(): void
    {
        $secret = $this->enable($this->seller);

        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123'])->assertRedirect('/login/verificar');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');

        $this->post('/login/verificar', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = $this->codeFor($secret);
        $this->post('/login/verificar', ['code' => $code])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->seller);

        // El mismo código no sirve dos veces
        auth()->logout();
        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123']);
        $this->post('/login/verificar', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_codigo_de_recuperacion_sirve_una_sola_vez(): void
    {
        $this->enable($this->seller);
        $codes = $this->seller->newRecoveryCodes();

        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123']);
        $this->post('/login/verificar', ['code' => strtolower($codes[0])])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->seller);
        $this->assertCount(7, $this->seller->fresh()->two_factor_recovery_codes);

        auth()->logout();
        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123']);
        $this->post('/login/verificar', ['code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_sin_doble_factor_entra_directo(): void
    {
        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->seller);
    }

    public function test_desactivar_pide_contrasena(): void
    {
        $this->enable($this->seller);
        $this->actingAs($this->seller)->delete('/mi-perfil/doble-factor', ['password' => 'mala'])->assertSessionHasErrorsIn('twoFactor', 'password');
        $this->assertTrue($this->seller->fresh()->hasTwoFactor());
        $this->delete('/mi-perfil/doble-factor', ['password' => 'secret123'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->seller->fresh()->hasTwoFactor());
    }

    public function test_admin_quita_el_doble_factor_si_el_usuario_perdio_el_celular(): void
    {
        $this->enable($this->seller);
        $this->actingAs($this->admin)->get('/usuarios')->assertInertia(fn ($p) => $p->where('users.1.twoFactor', true));
        $this->delete("/usuarios/{$this->seller->id}/doble-factor")->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->seller->fresh()->hasTwoFactor());

        auth()->logout();
        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123'])->assertRedirect('/');
    }

    public function test_admin_cierra_las_sesiones_del_usuario(): void
    {
        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123']);
        $this->get('/')->assertOk();
        $sellerSession = session()->all();

        // El admin (en otra sesión) cierra sus sesiones
        $this->seller->fresh()->logoutEverywhere();
        $this->app['auth']->forgetGuards(); // en una petición real el usuario se vuelve a leer de la base

        $this->withSession($sellerSession)->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_bloquea_y_desbloquea(): void
    {
        $this->actingAs($this->admin)->post("/usuarios/{$this->seller->id}/bloqueo")->assertSessionHasNoErrors();
        $this->assertFalse($this->seller->fresh()->active);
        $this->assertSame(1, $this->seller->fresh()->session_epoch);

        auth()->logout();
        $this->post('/login', ['email' => 'v@t.com', 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->admin)->post("/usuarios/{$this->seller->id}/bloqueo");
        $this->assertTrue($this->seller->fresh()->active);
    }

    public function test_el_admin_no_puede_bloquearse_ni_desconectarse_a_si_mismo(): void
    {
        $this->actingAs($this->admin)->post("/usuarios/{$this->admin->id}/bloqueo")->assertSessionHas('error');
        $this->post("/usuarios/{$this->admin->id}/desconectar")->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->active);
    }

    public function test_un_vendedor_no_puede_usar_las_acciones_de_admin(): void
    {
        $this->enable($this->admin);
        $this->actingAs($this->seller)->post("/usuarios/{$this->admin->id}/bloqueo");
        $this->delete("/usuarios/{$this->admin->id}/doble-factor");
        $this->assertTrue($this->admin->fresh()->active);
        $this->assertTrue($this->admin->fresh()->hasTwoFactor());
    }
}
