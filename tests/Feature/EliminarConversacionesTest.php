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

        $contact = Contact::create(['phone' => '51911222333', 'name' => 'Pedro', 'is_client' => true]);
        $this->conv = Conversation::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $line->id, 'assigned_user_id' => $this->seller->id, 'last_message_at' => now()]);
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => 'hola']);
        Storage::disk('local')->put("media/{$this->conv->id}/foto.jpg", 'x');
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'image', 'body' => '', 'media_path' => "media/{$this->conv->id}/foto.jpg"]);
        Lead::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $line->id, 'status' => 'nuevo']);
    }

    public function test_admin_elimina_con_motivo_y_queda_en_el_historial(): void
    {
        $this->actingAs($this->admin)->delete("/conversaciones/{$this->conv->id}", ['reason' => 'Número equivocado, no era cliente nuestro'])
            ->assertRedirect(route('conversations.index'))->assertSessionHas('ok');

        $this->assertNull(Conversation::find($this->conv->id));
        $this->assertSame(0, Message::count());
        Storage::disk('local')->assertMissing("media/{$this->conv->id}/foto.jpg");
        $this->assertSame(1, Lead::count(), 'Los leads se conservan');

        $d = ConversationDeletion::sole();
        $this->assertSame('Pedro', $d->contact_name);
        $this->assertSame(2, $d->messages_count);
        $this->assertTrue($d->was_client);
        $this->assertSame('Ana', $d->assignee_name);
        $this->assertSame('Administrador', $d->deleted_by_name);

        $this->actingAs($this->admin)->get('/conversaciones/eliminadas')
            ->assertInertia(fn (Assert $p) => $p->component('Conversations/Deleted')->where('items.data.0.reason', 'Número equivocado, no era cliente nuestro')->where('retentionDays', 120));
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
