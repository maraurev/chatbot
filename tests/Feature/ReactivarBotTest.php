<?php

namespace Tests\Feature;

use App\Models\BotProfile;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Reactivar el bot = cerrar el capítulo anterior (no repetir la derivación) y elegir perfil. */
class ReactivarBotTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private WhatsAppLine $line;
    private Conversation $conv;
    private array $chats = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::setMany(['ai_api_key' => 'k', 'ai_model' => 'gemini-2.5-flash', 'ai_base_url' => 'https://x/v1']);
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->line = WhatsAppLine::first();
        $this->line->update(['phone_number_id' => '1001', 'access_token' => 'tok']);

        Http::fake(function (Request $r) {
            if (str_contains($r->url(), '/chat/completions')) {
                $this->chats[] = $r->data();

                return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '¡Hola de nuevo!']]]]);
            }

            return Http::response(['messages' => [['id' => 'wamid.' . uniqid()]]]);
        });

        // Atención anterior: el bot pidió datos, derivó, y un asesor atendió
        $contact = Contact::create(['phone' => '51921165772', 'name' => 'Marco']);
        $this->conv = Conversation::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id, 'assigned_user_id' => $this->admin->id, 'bot_active' => false, 'last_message_at' => now(), 'last_inbound_at' => now()]);
        foreach ([['in', 'cliente', 'Quiero alquilar una excavadora'], ['out', 'bot', 'Te derivo con un asesor'], ['out', 'agente', 'Hola Marco, te envío la cotización']] as [$d, $s, $b]) {
            $this->conv->messages()->create(['direction' => $d, 'sender' => $s, 'type' => 'text', 'body' => $b]);
        }
        Lead::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id, 'status' => 'requiere_atencion', 'name' => 'Marco', 'interest' => 'Alquiler de excavadora']);
    }

    private function clientWrites(string $text): string
    {
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => $text]);
        app(ChatbotService::class)->reply($this->conv->fresh());
        $req = end($this->chats);

        return json_encode($req['messages'], JSON_UNESCAPED_UNICODE);
    }

    public function test_reactivar_con_pedido_concretado_empieza_un_capitulo_nuevo(): void
    {
        $this->actingAs($this->admin)->get("/conversaciones/{$this->conv->id}")
            ->assertInertia(fn (Assert $p) => $p->where('reactivation.openLead.interest', 'Alquiler de excavadora'));

        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", ['outcome' => 'ganado'])->assertSessionHas('ok');

        $this->assertTrue($this->conv->fresh()->bot_active);
        $this->assertSame('ganado', Lead::first()->status);

        $sent = $this->clientWrites('Hola, ahora necesito un repuesto');
        $this->assertStringContainsString('ATENCIÓN ANTERIOR (YA TERMINADA', $sent);
        $this->assertStringContainsString('Alquiler de excavadora', $sent);
        $this->assertStringContainsString('necesito un repuesto', $sent);
        $this->assertStringNotContainsString('Te derivo con un asesor', $sent, 'No relee la atención anterior');
        $this->assertStringNotContainsString('te envío la cotización', $sent);
    }

    public function test_si_sigue_abierto_continua_el_mismo_pedido_sin_volver_a_derivar(): void
    {
        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", ['outcome' => 'abierto']);
        $this->assertSame('en_proceso', Lead::first()->status, 'Ya no figura como pendiente de un humano');

        $sent = $this->clientWrites('¿Y para cuándo estaría?');
        $this->assertStringContainsString('UN ASESOR YA ATENDIÓ A ESTE CLIENTE', $sent);
        $this->assertStringContainsString('no lo derives otra vez', $sent);
    }

    public function test_elegir_otro_perfil_al_reactivar(): void
    {
        $postventa = BotProfile::create(['name' => 'Postventa', 'instructions' => 'ERES EL BOT DE POSTVENTA: atiendes garantías y repuestos.']);
        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", ['outcome' => 'ganado', 'profile_id' => $postventa->id]);

        $this->assertSame($postventa->id, $this->conv->fresh()->bot_profile_id);
        $this->assertStringContainsString('ERES EL BOT DE POSTVENTA', $this->clientWrites('Se malogró el equipo'));
    }

    public function test_cliente_que_vuelve_a_otra_linea_usa_el_perfil_para_clientes(): void
    {
        $postventa = BotProfile::create(['name' => 'Postventa', 'instructions' => 'Postventa']);
        $line2 = WhatsAppLine::create(['name' => 'Ventas 2', 'phone_number_id' => '2002', 'access_token' => 't', 'active' => true, 'bot_active' => true, 'bot_profile_id' => $this->line->bot_profile_id, 'returning_profile_id' => $postventa->id]);
        $this->conv->contact->update(['is_client' => true]);

        $c = app(ChatbotService::class)->conversationFor('51921165772', 'Marco', $line2);
        $this->assertSame($postventa->id, $c->bot_profile_id);
        $this->assertNull(app(ChatbotService::class)->conversationFor('51999999999', 'Nuevo', $line2)->bot_profile_id, 'Un desconocido usa el perfil normal');
    }

    public function test_pausar_sigue_siendo_un_clic_y_el_perfil_de_la_linea_se_guarda(): void
    {
        $this->conv->update(['bot_active' => true]);
        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot")->assertSessionHas('ok');
        $this->assertFalse($this->conv->fresh()->bot_active);

        $postventa = BotProfile::create(['name' => 'Postventa', 'instructions' => 'x']);
        $this->actingAs($this->admin)->put("/lineas/{$this->line->id}", ['phone_number_id' => '1001', 'name' => $this->line->name, 'bot_profile_id' => $this->line->bot_profile_id, 'returning_profile_id' => $postventa->id, 'bot_active' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame($postventa->id, $this->line->fresh()->returning_profile_id);
    }

    public function test_siempre_pregunta_como_termino_la_atencion(): void
    {
        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", [])->assertSessionHasErrors('outcome');
        $this->assertFalse($this->conv->fresh()->bot_active);
    }

    public function test_lead_ya_marcado_ganado_en_leads_viene_elegido_y_se_puede_cambiar(): void
    {
        Lead::first()->update(['status' => 'ganado']); // lo marcaron en Leads antes de reactivar
        $this->actingAs($this->admin)->get("/conversaciones/{$this->conv->id}")
            ->assertInertia(fn (Assert $p) => $p->where('reactivation.lead.status', 'ganado')->where('reactivation.openLead', null));

        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", ['outcome' => 'reclamo']);
        $this->assertSame('reclamo', Lead::sole()->status, 'La respuesta al reactivar manda');
    }

    public function test_reclamo_sin_lead_se_registra_igual_y_cuenta_en_estadisticas(): void
    {
        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", ['outcome' => 'ganado']);
        // Nueva atención: el cliente escribe un reclamo y un asesor lo atiende directo (el bot no creó lead)
        $this->conv->refresh()->update(['bot_active' => false]);
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => 'La máquina llegó tarde']);

        $this->actingAs($this->admin)->post("/conversaciones/{$this->conv->id}/bot", ['outcome' => 'reclamo']);
        $this->assertSame(['ganado', 'reclamo'], Lead::orderBy('id')->pluck('status')->all(), 'El lead anterior no se toca; el reclamo queda como atención nueva');

        $this->conv->contact->update(['is_client' => true]);
        $this->actingAs($this->admin)->get('/clientes')->assertInertia(fn (Assert $p) => $p
            ->where('stats.attentions.0.count', 1)
            ->where('stats.attentions.2.value', 'reclamo')
            ->where('stats.attentions.2.count', 1));
    }
}
