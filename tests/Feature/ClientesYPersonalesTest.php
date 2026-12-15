<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Clientes recurrentes (reconocimiento, historial, calificación) y números personales (el bot no los atiende). */
class ClientesYPersonalesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private WhatsAppLine $line;
    private WhatsAppLine $line2;
    private array $chatRequests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        Setting::setMany(['ai_api_key' => 'k', 'ai_model' => 'gemini-2.5-flash', 'ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai']);

        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->line = WhatsAppLine::first();
        $this->line->update(['phone_number_id' => '1001', 'access_token' => 'tok']);
        $this->line2 = WhatsAppLine::create(['name' => 'Ventas 2', 'phone_number_id' => '2002', 'access_token' => 'tok', 'active' => true, 'bot_active' => true, 'bot_profile_id' => $this->line->bot_profile_id]);
        $this->seller = User::create(['name' => 'Vendedora Ana', 'email' => 'ana@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);
        $this->seller->lines()->attach([$this->line->id, $this->line2->id]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/chat/completions')) {
                $this->chatRequests[] = $request->data();

                return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Hola']]]]);
            }

            return Http::response(['messages' => [['id' => 'wamid.' . uniqid('', true)]]]);
        });
    }

    private function webhook(string $from, string $text, string $phoneId = '1001')
    {
        return $this->postJson('/webhook/whatsapp', ['entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => $phoneId],
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Perfil WA']]],
            'messages' => [['from' => $from, 'id' => 'wamid.' . uniqid('', true), 'type' => 'text', 'text' => ['body' => $text]]],
        ]]]]]]);
    }

    private function systemPrompt(): string
    {
        return end($this->chatRequests)['messages'][0]['content'];
    }

    // ---------------------------------------------------------------- números personales

    public function test_numero_silenciado_llega_a_personales_sin_ia_ni_lead_ni_bolsa(): void
    {
        $this->actingAs($this->admin)->post('/numeros-personales', ['phone' => '987 654 321', 'note' => 'Mamá', 'mode' => 'silenciar'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contacts', ['phone' => '51987654321', 'personal_mode' => 'silenciar', 'personal_note' => 'Mamá']);

        $this->webhook('51987654321', '¿A qué hora llegas?')->assertOk();

        $conv = Conversation::firstOrFail();
        $this->assertTrue($conv->is_personal);
        $this->assertNull($conv->assigned_user_id);
        $this->assertSame(1, Message::count(), 'El mensaje se guarda para que no se pierda');
        $this->assertSame([], $this->chatRequests, 'No se gasta IA');
        $this->assertSame(0, Lead::count());

        // Admin: no está en la lista normal, sí en Personales. La vendedora no la ve.
        $this->actingAs($this->admin)->get('/conversaciones')->assertInertia(fn (Assert $p) => $p->where('conversations.total', 0)->where('personalCount', 1));
        $this->actingAs($this->admin)->get('/conversaciones?filtro=personales')->assertInertia(fn (Assert $p) => $p->where('conversations.total', 1)->where('conversations.data.0.personalNote', 'Mamá'));
        $this->actingAs($this->seller)->get('/conversaciones?filtro=personales')->assertInertia(fn (Assert $p) => $p->where('conversations.total', 0));
        $this->actingAs($this->seller)->get("/conversaciones/{$conv->id}")->assertForbidden();
    }

    public function test_numero_ignorado_no_guarda_nada(): void
    {
        $this->actingAs($this->admin)->post('/numeros-personales', ['phone' => '+51 999 000 111', 'mode' => 'ignorar'])->assertSessionHasNoErrors();
        $this->webhook('51999000111', 'Oferta imperdible!!!')->assertOk();

        $this->assertSame(0, Conversation::count());
        $this->assertSame(0, Message::count());
        $this->assertSame([], $this->chatRequests);
    }

    public function test_numero_personal_solo_en_una_linea(): void
    {
        $this->actingAs($this->admin)->post('/numeros-personales', ['phone' => '51911000222', 'mode' => 'silenciar', 'lines' => [$this->line2->id]]);

        $this->webhook('51911000222', 'hola', '2002');
        $this->assertSame([], $this->chatRequests, 'En la línea 2 el bot no responde');

        $this->webhook('51911000222', 'quiero cotizar', '1001');
        $this->assertCount(1, $this->chatRequests, 'En la línea 1 sí lo atiende');
        $this->assertFalse(Conversation::where('whatsapp_line_id', $this->line->id)->first()->is_personal);
    }

    public function test_desde_la_conversacion_y_deshacer(): void
    {
        $this->webhook('51922333444', 'hola');
        $conv = Conversation::firstOrFail();
        $this->assertFalse($conv->is_personal);

        $this->actingAs($this->seller)->post("/conversaciones/{$conv->id}/personal")->assertRedirect(); // sin permiso: lo manda al inicio
        $this->assertFalse($conv->fresh()->is_personal);

        $this->actingAs($this->admin)->post("/conversaciones/{$conv->id}/personal", ['note' => 'Primo Luis'])->assertSessionHas('ok');
        $this->assertTrue($conv->fresh()->is_personal);
        $this->assertSame('Primo Luis', $conv->contact->fresh()->personal_note);

        $this->actingAs($this->admin)->post("/conversaciones/{$conv->id}/personal", ['undo' => 1]);
        $this->assertFalse($conv->fresh()->is_personal);
        $this->assertNull($conv->contact->fresh()->personal_mode);
    }

    public function test_no_se_repite_el_numero_y_solo_admin_ve_la_lista(): void
    {
        $this->actingAs($this->admin)->post('/numeros-personales', ['phone' => '51987654321', 'mode' => 'silenciar']);
        $this->actingAs($this->admin)->post('/numeros-personales', ['phone' => '987654321', 'mode' => 'ignorar'])->assertSessionHasErrors('phone');
        $this->actingAs($this->admin)->get('/numeros-personales')->assertInertia(fn (Assert $p) => $p->component('PersonalNumbers/Index')->has('numbers', 1));
        $this->actingAs($this->seller)->get('/numeros-personales')->assertRedirect(route('dashboard'));
    }

    // ---------------------------------------------------------------- clientes

    public function test_cliente_recurrente_el_bot_lo_reconoce_sin_ver_la_calificacion(): void
    {
        $this->webhook('51955666777', 'hola');
        $conv = Conversation::firstOrFail();
        $conv->update(['assigned_user_id' => $this->seller->id]);
        Lead::create([
            'contact_id' => $conv->contact_id, 'whatsapp_line_id' => $this->line->id, 'assigned_user_id' => $this->seller->id,
            'name' => 'Juan Quispe', 'interest' => 'Alquiler de excavadora', 'status' => 'ganado', 'data' => ['ubicacion_obra' => 'Huancayo'],
        ]);

        // La vendedora que lo atendió lo guarda como cliente
        $this->actingAs($this->seller)->post("/contactos/{$conv->contact_id}/cliente", ['name' => 'Juan Quispe', 'rating' => 'malo', 'notes' => 'Pidió crédito y no pagó'])->assertSessionHas('ok');
        $contact = $conv->contact->fresh();
        $this->assertTrue($contact->is_client);
        $this->assertSame($this->seller->id, $contact->clientMembership()->marked_by);

        // Vuelve a escribir: el bot sabe quién es, pero no la calificación ni las notas internas
        $this->webhook('51955666777', 'Hola, necesito otra máquina');
        $prompt = $this->systemPrompt();
        $this->assertStringContainsString('CLIENTE RECURRENTE: *Juan Quispe*', $prompt);
        $this->assertStringContainsString('Alquiler de excavadora (concretado)', $prompt);
        $this->assertStringContainsString('ubicacion_obra: Huancayo', $prompt);
        $this->assertStringNotContainsString('no pagó', $prompt);
        $this->assertStringNotContainsString('recomendable', $prompt);
        $this->assertStringNotContainsString('nombre de perfil de WhatsApp', $prompt);

        // El asesor sí ve el aviso
        $this->actingAs($this->seller)->get("/conversaciones/{$conv->id}")
            ->assertInertia(fn (Assert $p) => $p->where('contact.isClient', true)->where('contact.rating', 'malo')->where('contact.notes', 'Pidió crédito y no pagó'));
    }

    public function test_cliente_que_escribe_a_otra_linea_va_a_su_asesor_anterior(): void
    {
        $contact = Contact::create(['phone' => '51944555666', 'name' => 'Rosa']);
        $this->markAs($contact);
        Lead::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id, 'assigned_user_id' => $this->seller->id, 'status' => 'ganado']);

        $this->webhook('51944555666', 'hola', '2002');
        $this->assertSame($this->seller->id, Conversation::where('whatsapp_line_id', $this->line2->id)->value('assigned_user_id'));

        // Un desconocido sigue entrando a la bolsa
        $this->webhook('51900000001', 'hola', '2002');
        $this->assertNull(Conversation::whereHas('contact', fn ($q) => $q->where('phone', '51900000001'))->value('assigned_user_id'));
    }

    public function test_lista_y_ficha_de_clientes_con_permisos(): void
    {
        $this->webhook('51955666777', 'hola');
        $conv = Conversation::firstOrFail();
        $other = User::create(['name' => 'Otro', 'email' => 'o@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);

        // Asesor sin acceso a esa conversación no puede marcarlo
        $this->actingAs($other)->post("/contactos/{$conv->contact_id}/cliente", ['rating' => 'bueno'])->assertForbidden();
        $this->actingAs($this->admin)->post("/contactos/{$conv->contact_id}/cliente", ['rating' => 'bueno', 'notes' => 'Paga puntual']);

        $this->actingAs($this->admin)->get('/clientes')->assertInertia(fn (Assert $p) => $p->component('Clients/Index')->where('total', 1)->where('clients.data.0.rating', 'bueno'));
        $this->actingAs($this->admin)->get('/clientes?calificacion=malo')->assertInertia(fn (Assert $p) => $p->where('clients.total', 0));
        $this->actingAs($this->admin)->get("/clientes/{$conv->contact_id}")->assertInertia(fn (Assert $p) => $p->component('Clients/Show')->where('client.notes', 'Paga puntual'));
        $this->actingAs($other)->get("/clientes/{$conv->contact_id}")->assertNotFound();

        $this->actingAs($this->admin)->delete("/contactos/{$conv->contact_id}/cliente")->assertRedirect(route('clients.index', ['tipo' => \App\Models\ContactType::clients()->id]));
        $this->assertFalse($conv->contact->fresh()->is_client);
    }

    // ---------------------------------------------------------------- limpieza

    public function test_limpieza_borra_lo_viejo_de_no_clientes_y_nunca_de_clientes(): void
    {
        $make = function (string $phone, bool $client, int $daysAgo, bool $personal = false) {
            $contact = Contact::create(['phone' => $phone]);
            if ($client) {
                $this->markAs($contact);
            }
            $conv = Conversation::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id, 'last_message_at' => now()->subDays($daysAgo), 'is_personal' => $personal]);
            Storage::disk('local')->put("media/{$conv->id}/a.ogg", 'x');
            $msg = $conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'audio', 'body' => '', 'media_path' => "media/{$conv->id}/a.ogg"]);
            $msg->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
            Lead::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id, 'status' => 'perdido']);

            return $conv;
        };

        $oldProspect = $make('51900000010', false, 200);
        $oldClient = $make('51900000011', true, 400);
        $midProspect = $make('51900000012', false, 100);
        $oldPersonal = $make('51900000013', false, 10, true);
        $recent = $make('51900000014', false, 5);

        $this->artisan('app:limpiar')->assertSuccessful();

        $this->assertNull(Conversation::find($oldProspect->id), 'Prospecto sin actividad 200 días: se borra');
        Storage::disk('local')->assertMissing("media/{$oldProspect->id}/a.ogg");
        $this->assertSame(3, Lead::count(), 'Con las conversaciones viejas se van sus leads (salvo los ganados); los del cliente se quedan');

        $this->assertNotNull(Conversation::find($oldClient->id), 'Cliente: nunca se toca');
        Storage::disk('local')->assertExists("media/{$oldClient->id}/a.ogg");

        $this->assertNotNull(Conversation::find($midProspect->id));
        $this->assertNull($midProspect->messages()->first()->media_path, 'Archivo de más de 90 días: se borra, el mensaje queda');
        Storage::disk('local')->assertMissing("media/{$midProspect->id}/a.ogg");

        $this->assertNull(Conversation::find($oldPersonal->id), 'Personal de más de 7 días: se borra');
        $this->assertNotNull(Conversation::find($recent->id)->messages()->first()->media_path);
    }

    public function test_limpieza_se_configura_y_cero_es_nunca(): void
    {
        $this->actingAs($this->admin)->post('/configuracion/limpieza', ['retention_media_days' => 0, 'retention_chat_days' => 0, 'retention_personal_days' => 3, 'retention_deletions_days' => 120])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/configuracion/limpieza', ['retention_media_days' => -1, 'retention_chat_days' => 0, 'retention_personal_days' => 3, 'retention_deletions_days' => 120])->assertSessionHasErrors('retention_media_days');

        $contact = Contact::create(['phone' => '51900000020']);
        $conv = Conversation::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id, 'last_message_at' => now()->subYears(3)]);
        $this->artisan('app:limpiar')->assertSuccessful();
        $this->assertNotNull(Conversation::find($conv->id));
    }
}
