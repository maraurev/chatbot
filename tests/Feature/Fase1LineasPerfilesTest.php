<?php

namespace Tests\Feature;

use App\Models\BotProfile;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fase 1: líneas, perfiles de bot, bolsa de leads y visibilidad por asesor. */
class Fase1LineasPerfilesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private User $otherSeller;
    private WhatsAppLine $ventas;
    private WhatsAppLine $reclamos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Setting::setMany(['ai_api_key' => 'test-key', 'ai_model' => 'modelo-test', 'company_name' => 'PDMaquinaria']);

        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->seller = User::create(['name' => 'Vendedor 1', 'email' => 'v1@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations', 'simulator']]);
        $this->otherSeller = User::create(['name' => 'Vendedor 2', 'email' => 'v2@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);

        $this->ventas = WhatsAppLine::first();
        $this->ventas->update(['name' => 'Ventas 1', 'phone_number_id' => '1001', 'access_token' => 'tok-ventas']);
        $this->ventas->users()->sync([$this->seller->id, $this->otherSeller->id]);

        $reclamosProfile = BotProfile::create(['name' => 'Reclamos', 'catalog_mode' => 'none']);
        $reclamosProfile->fields()->create(['key' => 'numero_pedido', 'label' => 'Número de pedido', 'type' => 'string', 'active' => true]);
        $this->reclamos = WhatsAppLine::create(['name' => 'Reclamos', 'phone_number_id' => '2002', 'access_token' => 'tok-reclamos', 'bot_profile_id' => $reclamosProfile->id]);
        $this->reclamos->users()->sync([$this->otherSeller->id]);
    }

    /** Respuesta falsa de la IA: primero llama a guardar_lead y, con el resultado de la herramienta, contesta. */
    private function fakeAiAndWhatsApp(array $leadArgs = ['nombre' => 'Juan']): void
    {
        Http::fake([
            'graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.OUT.' . uniqid('', true)]]]),
            '*/chat/completions' => function ($request) use ($leadArgs) {
                $last = collect($request['messages'])->last();
                if (($last['role'] ?? null) === 'tool') {
                    return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '¡Hola Juan! ¿En qué te ayudo?']]],
                        'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 15, 'total_tokens' => 135]]);
                }

                return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                    'id' => 'call_1', 'type' => 'function',
                    'function' => ['name' => 'guardar_lead', 'arguments' => json_encode($leadArgs)],
                ]]]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10, 'total_tokens' => 110]]);
            },
        ]);
    }

    private function webhook(string $phoneNumberId, string $from, string $text, string $waId)
    {
        return $this->postJson('/webhook/whatsapp', ['entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => $phoneNumberId],
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Cliente']]],
            'messages' => [['id' => $waId, 'from' => $from, 'type' => 'text', 'text' => ['body' => $text]]],
        ]]]]]]);
    }

    public function test_admin_puede_abrir_todas_las_pantallas(): void
    {
        $this->actingAs($this->admin);
        foreach (['/', '/leads', '/leads?perfil=todos', '/conversaciones', '/perfiles', '/perfiles/' . $this->ventas->bot_profile_id, '/lineas',
                  '/usuarios', '/configuracion', '/configuracion?tab=ia', '/catalogo?editar=nuevo', '/catalogo?vista=archivos', '/simulador', '/catalogo', '/informacion', '/mi-perfil'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_el_webhook_enruta_cada_mensaje_a_su_linea_y_responde_por_esa_linea(): void
    {
        $this->fakeAiAndWhatsApp();

        $this->webhook('2002', '51911111111', 'tengo un reclamo', 'wamid.IN1')->assertOk();

        $conversation = Conversation::firstOrFail();
        $this->assertSame($this->reclamos->id, $conversation->whatsapp_line_id);
        $this->assertNull($conversation->assigned_user_id, 'Entra a la bolsa');

        $lead = Lead::firstOrFail();
        $this->assertSame($this->reclamos->id, $lead->whatsapp_line_id);
        $this->assertSame($this->reclamos->bot_profile_id, $lead->bot_profile_id);
        $this->assertNull($lead->assigned_user_id);

        // La respuesta salió por el Phone Number ID de Reclamos, con su token
        Http::assertSent(fn ($r) => str_contains($r->url(), '/2002/messages') && $r->hasHeader('Authorization', 'Bearer tok-reclamos'));
        $this->assertDatabaseHas('ai_usages', ['whatsapp_line_id' => $this->reclamos->id, 'requests' => 2, 'total_tokens' => 245]);
    }

    public function test_el_mismo_cliente_tiene_una_conversacion_por_linea(): void
    {
        $this->fakeAiAndWhatsApp();
        $this->webhook('1001', '51922222222', 'quiero cotizar', 'wamid.A')->assertOk();
        $this->webhook('2002', '51922222222', 'tengo un reclamo', 'wamid.B')->assertOk();

        $this->assertSame(1, Contact::count());
        $this->assertSame(2, Conversation::count());
        $this->assertSame(2, Lead::count());
    }

    public function test_numero_desconocido_se_ignora(): void
    {
        Http::fake();
        $this->webhook('9999', '51933333333', 'hola', 'wamid.X')->assertOk();
        $this->assertSame(0, Conversation::count());
    }

    public function test_bolsa_visibilidad_y_tomar_lead(): void
    {
        $this->fakeAiAndWhatsApp();
        $this->webhook('1001', '51944444444', 'cotizar excavadora', 'wamid.V1')->assertOk();
        $lead = Lead::firstOrFail();

        // Ambos vendedores de Ventas 1 ven el lead en la bolsa
        $this->actingAs($this->seller)->get('/leads?vista=bolsa')->assertOk()->assertSee('Juan');
        $this->actingAs($this->otherSeller)->get('/leads/' . $lead->id)->assertOk();

        // Vendedor 1 lo toma
        $this->actingAs($this->seller)->post("/leads/{$lead->id}/tomar")->assertRedirect();
        $this->assertSame($this->seller->id, $lead->fresh()->assigned_user_id);
        $this->assertSame($this->seller->id, Conversation::first()->assigned_user_id);

        // Vendedor 2 ya no lo ve ni puede tomarlo
        $this->actingAs($this->otherSeller)->get('/leads/' . $lead->id)->assertForbidden();
        $this->actingAs($this->otherSeller)->post("/leads/{$lead->id}/tomar")->assertForbidden();

        // El admin lo ve y lo reasigna
        $this->actingAs($this->admin)->get('/leads/' . $lead->id)->assertOk();
        $this->actingAs($this->admin)->post("/leads/{$lead->id}/asignar", ['user_id' => $this->otherSeller->id])->assertRedirect();
        $this->assertSame($this->otherSeller->id, $lead->fresh()->assigned_user_id);
    }

    public function test_vendedor_no_ve_la_bolsa_de_lineas_que_no_atiende(): void
    {
        $this->fakeAiAndWhatsApp();
        $this->webhook('2002', '51955555555', 'reclamo', 'wamid.R1')->assertOk();
        $lead = Lead::firstOrFail();

        $this->actingAs($this->seller)->get('/leads/' . $lead->id)->assertForbidden();
        $this->actingAs($this->otherSeller)->get('/leads/' . $lead->id)->assertOk();
    }

    public function test_responder_desde_la_bolsa_toma_la_conversacion_y_registra_al_asesor(): void
    {
        $this->fakeAiAndWhatsApp();
        $this->webhook('1001', '51966666666', 'hola', 'wamid.Q1')->assertOk();
        $conversation = Conversation::firstOrFail();

        $this->actingAs($this->seller)->post("/conversaciones/{$conversation->id}/responder", ['body' => 'Hola, soy tu asesor'])->assertRedirect();

        $conversation->refresh();
        $this->assertSame($this->seller->id, $conversation->assigned_user_id);
        $this->assertFalse($conversation->bot_active);
        $this->assertDatabaseHas('messages', ['sender' => 'agente', 'user_id' => $this->seller->id, 'body' => 'Hola, soy tu asesor']);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/1001/messages') && ($r['text']['body'] ?? null) === 'Hola, soy tu asesor');
    }

    public function test_pestanas_de_leads_por_perfil_muestran_sus_columnas(): void
    {
        $this->fakeAiAndWhatsApp(['nombre' => 'Ana', 'numero_pedido' => 'PED-77']);
        $this->webhook('2002', '51977777777', 'reclamo', 'wamid.T1')->assertOk();

        $this->actingAs($this->admin)
            ->get('/leads?perfil=' . $this->reclamos->bot_profile_id)
            ->assertOk()->assertInertia(fn ($page) => $page->component('Leads/Index')
                ->where('fields.0.label', 'Número de pedido')
                ->where('leads.data.0.data.numero_pedido', 'PED-77'));

        $this->actingAs($this->admin)
            ->get('/leads/exportar?perfil=' . $this->reclamos->bot_profile_id)
            ->assertOk();
    }

    public function test_simulador_usa_la_linea_elegida_y_asigna_el_lead_a_quien_prueba(): void
    {
        $this->fakeAiAndWhatsApp();

        $this->actingAs($this->admin)->postJson('/simulador/enviar', ['message' => 'hola', 'linea' => $this->reclamos->id])
            ->assertOk()->assertJsonPath('reply', '¡Hola Juan! ¿En qué te ayudo?');

        $lead = Lead::firstOrFail();
        $this->assertSame($this->reclamos->id, $lead->whatsapp_line_id);
        $this->assertSame($this->admin->id, $lead->assigned_user_id);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com'));
    }

    public function test_bot_apagado_en_una_linea_no_responde(): void
    {
        $this->reclamos->update(['bot_active' => false]);
        $this->fakeAiAndWhatsApp();
        $this->webhook('2002', '51988888888', 'hola', 'wamid.OFF')->assertOk();

        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
        Http::assertNothingSent();
    }

    public function test_crear_perfil_desde_plantilla_base_y_guardar_como_plantilla(): void
    {
        $this->actingAs($this->admin)->post('/perfiles', ['name' => 'Turismo', 'source' => 'base:paquetes_turisticos', 'catalog_mode' => 'none'])->assertRedirect();
        $profile = BotProfile::where('name', 'Turismo')->firstOrFail();
        $this->assertTrue($profile->fields()->where('key', 'pasajeros')->exists());

        $this->actingAs($this->admin)->post('/plantillas', ['bot_profile_id' => $profile->id, 'name' => 'Mi turismo'])->assertRedirect();
        $this->assertDatabaseHas('business_templates', ['name' => 'Mi turismo']);
    }

    public function test_vendedor_no_puede_entrar_a_lineas_ni_usuarios(): void
    {
        $this->actingAs($this->seller)->get('/lineas')->assertRedirect('/');
        $this->actingAs($this->seller)->get('/usuarios')->assertRedirect('/');
        $this->actingAs($this->seller)->get('/perfiles')->assertRedirect('/');
    }
}
