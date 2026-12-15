<?php

namespace Tests\Feature;

use App\Models\BotProfile;
use App\Models\ClientField;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\ClientProfile;
use App\Services\PromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Ficha del cliente: columnas propias, llenado automático, edición manual, IA con botón y permiso del bot. */
class FichaClienteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private Contact $client;
    private Conversation $conv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::setMany(['ai_api_key' => 'k', 'ai_model' => 'gemini-2.5-flash', 'ai_base_url' => 'https://x/v1']);
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $line = WhatsAppLine::first();
        $this->seller = User::create(['name' => 'Ana', 'email' => 'ana@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);
        $this->seller->lines()->attach($line->id);

        $this->client = Contact::create(['phone' => '51921165772', 'name' => 'Marco']);
        $this->markAs($this->client, 'malo', 'Debe una factura');
        $this->conv = Conversation::create(['contact_id' => $this->client->id, 'whatsapp_line_id' => $line->id, 'last_message_at' => now()]);
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => 'Mi RUC es 20512345678 y mi correo Compras@Inca.pe']);
        Lead::create(['contact_id' => $this->client->id, 'whatsapp_line_id' => $line->id, 'status' => 'ganado', 'interest' => 'Excavadora']);
        Lead::create(['contact_id' => $this->client->id, 'whatsapp_line_id' => $line->id, 'status' => 'reclamo']);
    }

    public function test_correo_y_ruc_se_detectan_solos_en_los_mensajes(): void
    {
        app(ClientProfile::class)->autofillContact($this->client);
        $data = $this->fichaData($this->client);

        $this->assertSame(['v' => '20512345678', 'src' => 'chat'], $data['ruc_dni']);
        $this->assertSame(['v' => 'compras@inca.pe', 'src' => 'chat'], $data['correo']);
    }

    public function test_lo_que_escribe_una_persona_no_se_sobrescribe(): void
    {
        $this->actingAs($this->seller)->put("/clientes/{$this->client->id}/datos", ['data' => ['correo' => 'gerencia@inca.pe']])->assertSessionHasNoErrors();
        app(ClientProfile::class)->autofillContact($this->client->fresh());

        $this->assertSame(['v' => 'gerencia@inca.pe', 'src' => 'manual'], $this->fichaData($this->client)['correo']);

        $this->actingAs($this->seller)->put("/clientes/{$this->client->id}/datos", ['data' => ['correo' => 'no-es-correo', 'ruc_dni' => '123']])
            ->assertSessionHasErrors(['data.correo', 'data.ruc_dni']);
    }

    public function test_columnas_propias_solo_admin_y_se_busca_el_dato_al_crearla(): void
    {
        $this->actingAs($this->seller)->post('/clientes/columnas', ['label' => 'Rubro', 'type' => 'text'])->assertForbidden();

        Lead::first()->update(['data' => ['rubro' => 'Construcción']]);
        $this->actingAs($this->admin)->post('/clientes/columnas', ['label' => 'Rubro', 'type' => 'text', 'visible_to_bot' => false])->assertSessionHas('ok');
        $this->assertSame('Construcción', $this->fichaData($this->client)['rubro']['v']);

        $this->actingAs($this->admin)->post('/clientes/columnas', ['label' => 'Tamaño', 'type' => 'select'])->assertSessionHasErrors('options');
        $this->actingAs($this->admin)->post('/clientes/columnas', ['label' => ' rubro ', 'type' => 'text'])->assertSessionHasErrors('label');

        $f = ClientField::where('key', 'rubro')->first();
        $this->actingAs($this->admin)->delete("/clientes/columnas/{$f->id}");
        $this->assertArrayNotHasKey('rubro', $this->fichaData($this->client));

        $this->actingAs($this->admin)->get('/clientes')->assertInertia(fn (Assert $p) => $p->has('fields', 2)->where('fields.0.key', 'ruc_dni'));
    }

    public function test_detectar_con_ia_completa_solo_lo_vacio(): void
    {
        $this->actingAs($this->admin)->post('/clientes/columnas', ['label' => 'Dirección de obra', 'type' => 'text']);
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => 'La obra queda en Av. La Cultura 123, Cusco']);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => "```json\n{\"direccion_de_obra\": \"Av. La Cultura 123, Cusco\"}\n```"]]], 'usage' => ['total_tokens' => 50]])]);

        $this->actingAs($this->admin)->post("/clientes/{$this->client->id}/detectar")->assertSessionHas('ok');
        $data = $this->fichaData($this->client);
        $this->assertSame(['v' => 'Av. La Cultura 123, Cusco', 'src' => 'ia'], $data['direccion_de_obra']);
        $this->assertSame('chat', $data['correo']['src'], 'Correo y RUC ya salían de los mensajes, sin IA');
    }

    public function test_el_bot_ve_la_ficha_solo_con_el_permiso_del_perfil(): void
    {
        app(ClientProfile::class)->autofillContact($this->client);
        $hidden = ClientField::create(['contact_type_id' => \App\Models\ContactType::clients()->id, 'label' => 'Límite de crédito', 'key' => 'limite', 'type' => 'number', 'visible_to_bot' => false, 'sort' => 9]);
        $m = $this->client->clientMembership();
        $m->update(['data' => (array) $m->data + ['limite' => ['v' => '5000', 'src' => 'manual']]]);
        $profile = BotProfile::first();
        $build = fn () => app(PromptBuilder::class)->build($this->client->fresh(), null, $profile->fresh());

        $this->assertStringNotContainsString('FICHA DEL CLIENTE', $build());

        $profile->update(['use_client_profile' => true]);
        $prompt = $build();
        $this->assertStringContainsString('FICHA DEL CLIENTE', $prompt);
        $this->assertStringContainsString('RUC / DNI: 20512345678', $prompt);
        $this->assertStringContainsString('concretadas: 1', $prompt);
        $this->assertStringContainsString('reclamos: 1', $prompt);
        $this->assertStringContainsString('Calificación interna: No recomendable', $prompt);
        $this->assertStringContainsString('no ofrezcas crédito', $prompt);
        $this->assertStringContainsString('Nunca menciones al cliente su calificación', $prompt);
        $this->assertStringNotContainsString('Debe una factura', $prompt, 'Las notas internas no van al bot');
        $this->assertStringNotContainsString('5000', $prompt, 'Columnas que el bot no puede ver');
    }

    public function test_el_permiso_se_guarda_en_el_perfil(): void
    {
        $p = BotProfile::first();
        $this->actingAs($this->admin)->put("/perfiles/{$p->id}", [
            'name' => $p->name, 'catalog_mode' => $p->catalog_mode ?? 'all', 'knowledge_mode' => $p->knowledge_mode ?? 'all', 'use_client_profile' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->use_client_profile);
    }
}
