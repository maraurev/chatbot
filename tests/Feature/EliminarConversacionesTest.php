<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationDeletion;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Solo administradores eliminan conversaciones, con motivo; el historial se limpia solo. */
class EliminarConversacionesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private Conversation $conv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $line = WhatsAppLine::first();
        $this->seller = User::create(['name' => 'Ana', 'email' => 'ana@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);
        $this->seller->lines()->attach($line->id);

        $contact = Contact::create(['phone' => '51911222333', 'name' => 'Pedro']);
        $this->markAs($contact);
        $this->conv = Conversation::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $line->id, 'assigned_user_id' => $this->seller->id, 'last_message_at' => now()]);
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => 'hola']);
        Storage::disk('local')->put("media/{$this->conv->id}/foto.jpg", 'x');
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'image', 'body' => '', 'media_path' => "media/{$this->conv->id}/foto.jpg"]);
        Lead::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $line->id, 'status' => 'nuevo', 'name' => 'Pedro']);
        Lead::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $line->id, 'status' => 'ganado']);
    }

    public function test_admin_elimina_con_motivo_y_queda_en_el_historial(): void
    {
        $this->actingAs($this->admin)->delete("/conversaciones/{$this->conv->id}", ['reason' => 'Número equivocado, no era cliente nuestro'])
            ->assertRedirect(route('conversations.index'))->assertSessionHas('ok');

        $this->assertNull(Conversation::find($this->conv->id));
        $this->assertSame(0, Message::count());
        Storage::disk('local')->assertMissing("media/{$this->conv->id}/foto.jpg");
        $this->assertSame(0, Lead::count(), 'Conversación y leads van amarrados: se borran todos');

        $d = ConversationDeletion::sole();
        $this->assertSame('Pedro', $d->contact_name);
        $this->assertSame(2, $d->messages_count);
        $this->assertSame(2, $d->leads_deleted);
        $this->assertTrue($d->was_client);
        $this->assertSame('Ana', $d->assignee_name);
        $this->assertSame('Administrador', $d->deleted_by_name);

        $this->actingAs($this->admin)->get('/conversaciones/eliminadas')
            ->assertInertia(fn (Assert $p) => $p->component('Conversations/Deleted')->where('items.data.0.reason', 'Número equivocado, no era cliente nuestro')->where('retentionDays', 120));
    }

    public function test_eliminar_el_lead_elimina_tambien_su_conversacion(): void
    {
        $lead = Lead::where('status', 'nuevo')->first();
        $this->actingAs($this->admin)->get("/leads/{$lead->id}")
            ->assertInertia(fn (Assert $p) => $p->where('removal.messages', 2)->where('removal.leads', 2)->where('removal.won', 1));

        $this->actingAs($this->seller)->delete("/leads/{$lead->id}", ['reason' => 'No corresponde'])->assertForbidden();
        $this->actingAs($this->admin)->delete("/leads/{$lead->id}", ['reason' => 'Lead de prueba interna'])->assertRedirect(route('leads.index'));

        $this->assertSame(0, Lead::count());
        $this->assertNull(Conversation::find($this->conv->id));
        $this->assertSame('Lead de prueba interna', ConversationDeletion::sole()->reason);
    }

    public function test_si_vuelve_a_escribir_el_bot_empieza_de_cero(): void
    {
        $this->actingAs($this->admin)->delete("/conversaciones/{$this->conv->id}", ['reason' => 'Prueba terminada, empezar de nuevo']);
        $line = WhatsAppLine::first();
        $new = app(\App\Services\ChatbotService::class)->conversationFor('51911222333', 'Pedro', $line);

        $this->assertNotSame($this->conv->id, $new->id);
        $this->assertNull(app(\App\Services\ChatbotService::class)->openLead($new), 'No arrastra el lead anterior');
        $this->assertSame(0, $new->messages()->count());
    }

    public function test_motivo_de_no_enviado_en_palabras_simples(): void
    {
        $this->assertStringContainsString('token de acceso de la línea venció', \App\Support\Present::sendError('Error WhatsApp (401): Error validating access token: Session has expired on Saturday'));
        $this->assertStringContainsString('destinatarios', \App\Support\Present::sendError('Error WhatsApp (400): (#131030) Recipient phone number not in allowed list'));
        $this->assertStringContainsString('token de acceso', \App\Support\Present::sendError('Error WhatsApp (401): Authentication Error'));
        $this->assertSame('Otro error raro', \App\Support\Present::sendError('Otro error raro'));
    }

    public function test_sin_pantallas_de_error_404_en_el_panel(): void
    {
        $id = $this->conv->id;
        $this->actingAs($this->admin)->delete("/conversaciones/{$id}", ['reason' => 'Prueba terminada']);
        $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => '', 'X-Requested-With' => 'XMLHttpRequest'];

        // La pantalla seguía actualizándose sola (o un segundo clic): aviso amable y a la lista
        $this->actingAs($this->admin)->get("/conversaciones/{$id}", $inertia + ['X-Inertia-Partial-Data' => 'messages', 'X-Inertia-Partial-Component' => 'Conversations/Show'])
            ->assertRedirect('/conversaciones')->assertSessionHas('error', 'Eso ya no existe: pudo haber sido eliminado.');
        $this->actingAs($this->admin)->delete("/conversaciones/{$id}", ['reason' => 'doble clic'], $inertia + ['Referer' => url('/conversaciones')])
            ->assertRedirect(url('/conversaciones'));

        // Fuera del panel (enlaces directos, bots) sigue siendo un 404 normal
        $this->actingAs($this->admin)->get("/conversaciones/{$id}")->assertNotFound();
    }

    public function test_el_motivo_es_obligatorio(): void
    {
        $this->actingAs($this->admin)->delete("/conversaciones/{$this->conv->id}", ['reason' => ' '])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->delete("/conversaciones/{$this->conv->id}", ['reason' => 'abc'])->assertSessionHasErrors('reason');
        $this->assertNotNull(Conversation::find($this->conv->id));
        $this->assertSame(0, ConversationDeletion::count());
    }

    public function test_un_asesor_no_puede_eliminar_ni_ver_el_historial(): void
    {
        $this->actingAs($this->seller)->delete("/conversaciones/{$this->conv->id}", ['reason' => 'quiero borrarla'])->assertForbidden();
        $this->actingAs($this->seller)->get('/conversaciones/eliminadas')->assertForbidden();
        $this->assertNotNull(Conversation::find($this->conv->id));
    }

    public function test_el_historial_se_borra_solo_segun_los_dias_configurados(): void
    {
        $old = ConversationDeletion::create(['phone' => '1', 'reason' => 'viejo', 'deleted_by_name' => 'X']);
        $old->forceFill(['created_at' => now()->subDays(121)])->save();
        $new = ConversationDeletion::create(['phone' => '2', 'reason' => 'nuevo', 'deleted_by_name' => 'X']);
        $new->forceFill(['created_at' => now()->subDays(100)])->save();

        $this->artisan('app:limpiar')->assertSuccessful();
        $this->assertNull(ConversationDeletion::find($old->id));
        $this->assertNotNull(ConversationDeletion::find($new->id));

        // Con 0 no se borra nunca
        $this->actingAs($this->admin)->post('/configuracion/limpieza', ['retention_media_days' => 90, 'retention_chat_days' => 180, 'retention_personal_days' => 7, 'retention_deletions_days' => 0])->assertSessionHasNoErrors();
        $new->forceFill(['created_at' => now()->subYears(5)])->save();
        $this->artisan('app:limpiar')->assertSuccessful();
        $this->assertNotNull(ConversationDeletion::find($new->id));
    }
}
