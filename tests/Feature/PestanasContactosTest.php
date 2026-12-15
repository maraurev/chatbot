<?php

namespace Tests\Feature;

use App\Models\ClientField;
use App\Models\Contact;
use App\Models\ContactMembership;
use App\Models\ContactType;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\PromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Pestañas de contactos: Clientes, Proveedores, Transportistas… cada una con su tabla. */
class PestanasContactosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private Contact $contact;
    private Conversation $conv;
    private ContactType $clients;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $line = WhatsAppLine::first();
        $this->seller = User::create(['name' => 'Ana', 'email' => 'ana@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);
        $this->seller->lines()->attach($line->id);
        $this->clients = ContactType::clients();

        $this->contact = Contact::create(['phone' => '51984111222', 'name' => 'Transportes Sullca']);
        $this->conv = Conversation::create(['contact_id' => $this->contact->id, 'whatsapp_line_id' => $line->id, 'last_message_at' => now()]);
        $this->conv->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'type' => 'text', 'body' => 'Nuestro RUC es 20601234567']);
        Lead::create(['contact_id' => $this->contact->id, 'whatsapp_line_id' => $line->id, 'status' => 'ganado', 'interest' => 'Grúa']);
    }

    private function newTab(string $name): ContactType
    {
        $this->actingAs($this->admin)->post('/clientes/pestanas', ['name' => $name])->assertSessionHasNoErrors();

        return ContactType::where('name', $name)->firstOrFail();
    }

    public function test_los_clientes_de_antes_estan_en_la_pestana_clientes_y_solo_admin_crea_pestanas(): void
    {
        $this->assertTrue($this->clients->is_system);
        $this->assertSame(['ruc_dni', 'correo'], ClientField::ordered($this->clients->id)->pluck('key')->all());

        $this->actingAs($this->seller)->post('/clientes/pestanas', ['name' => 'Proveedores'])->assertForbidden();
        $prov = $this->newTab('Proveedores');
        $this->assertSame('Proveedor', $prov->singular());
        $this->assertSame('Cliente', $this->clients->singular());
        $this->assertSame('Transportista', (new ContactType(['name' => 'Transportistas']))->singular());
        $this->actingAs($this->admin)->post('/clientes/pestanas', ['name' => 'proveedores'])->assertSessionHasErrors('name');
    }

    public function test_un_contacto_en_dos_pestanas_con_datos_propios_en_cada_una(): void
    {
        $prov = $this->newTab('Proveedores');
        $this->actingAs($this->admin)->post('/clientes/columnas', ['type_id' => $prov->id, 'label' => 'RUC', 'type' => 'document']);
        $this->actingAs($this->admin)->post('/clientes/columnas', ['type_id' => $prov->id, 'label' => 'Condición de pago', 'type' => 'select', 'options' => ['Contado', 'Crédito 30 días']]);

        // La vendedora lo guarda como cliente y como proveedor
        $this->actingAs($this->seller)->post("/contactos/{$this->contact->id}/cliente", ['type_id' => $this->clients->id, 'rating' => 'bueno'])->assertSessionHas('ok');
        $this->actingAs($this->seller)->post("/contactos/{$this->contact->id}/cliente", ['type_id' => $prov->id, 'rating' => 'regular', 'notes' => 'Entrega tarde'])->assertSessionHas('ok');
        $this->assertSame(2, $this->contact->memberships()->count());
        $this->assertTrue($this->contact->fresh()->is_client);

        // Cada ficha con su dato: el RUC se detectó solo en las dos tablas (cada una su columna)
        $this->assertSame('20601234567', $this->fichaData($this->contact)['ruc_dni']['v']);
        $this->assertSame('20601234567', $this->fichaData($this->contact, $prov)['ruc']['v']);
        $this->actingAs($this->seller)->put("/clientes/{$this->contact->id}/datos", ['type_id' => $prov->id, 'data' => ['condicion_de_pago' => 'Crédito 30 días']])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('condicion_de_pago', $this->fichaData($this->contact));

        $this->actingAs($this->admin)->get("/clientes?tipo={$prov->id}")->assertInertia(fn (Assert $p) => $p
            ->where('type.name', 'Proveedores')
            ->where('total', 1)
            ->has('fields', 2)
            ->where('clients.data.0.rating', 'regular')
            ->where('clients.data.0.data.condicion_de_pago.value', 'Crédito 30 días')
            ->where('clients.data.0.otherTypes.0', 'Cliente'));

        $this->actingAs($this->admin)->get("/clientes/{$this->contact->id}")->assertInertia(fn (Assert $p) => $p->has('sections', 2));

        $csv = $this->actingAs($this->admin)->get("/clientes/exportar?tipo={$prov->id}")->streamedContent();
        $this->assertStringContainsString('Nombre;Teléfono;RUC;"Condición de pago";Calificación', $csv);
        $this->assertStringContainsString('"Crédito 30 días";Regular', $csv);
    }

    public function test_mover_a_otra_pestana_conserva_las_columnas_con_el_mismo_nombre(): void
    {
        $trans = $this->newTab('Transportistas');
        $this->actingAs($this->admin)->post('/clientes/columnas', ['type_id' => $trans->id, 'label' => 'RUC / DNI', 'type' => 'document']);
        $this->actingAs($this->admin)->post('/clientes/columnas', ['type_id' => $trans->id, 'label' => 'Placa', 'type' => 'text']);
        $this->markAs($this->contact, 'bueno', null, null, ['ruc_dni' => ['v' => '20601234567', 'src' => 'manual'], 'correo' => ['v' => 'a@b.pe', 'src' => 'manual']]);

        $this->actingAs($this->seller)->post("/contactos/{$this->contact->id}/mover", ['from' => $this->clients->id, 'to' => $trans->id])->assertSessionHas('ok');

        $this->assertSame([$trans->id], $this->contact->memberships()->pluck('contact_type_id')->all());
        $data = $this->fichaData($this->contact, $trans);
        $this->assertSame(['v' => '20601234567', 'src' => 'manual'], $data['ruc_dni']);
        $this->assertArrayNotHasKey('correo', $data, 'Transportistas no tiene columna Correo');
        $this->assertFalse($this->contact->fresh()->is_client, 'Ya no es cliente: el bot no lo saluda como tal');

        // No se puede mover a una pestaña donde ya está
        $this->markAs($this->contact);
        $this->actingAs($this->seller)->post("/contactos/{$this->contact->id}/mover", ['from' => $trans->id, 'to' => $this->clients->id])->assertSessionHasErrors('to');
    }

    public function test_quitar_de_una_pestana_y_eliminar_una_pestana_entera(): void
    {
        $prov = $this->newTab('Proveedores');
        $this->actingAs($this->admin)->post('/clientes/columnas', ['type_id' => $prov->id, 'label' => 'Rubro', 'type' => 'text']);
        $this->markAs($this->contact);
        $this->markAs($this->contact, null, null, $prov);

        $this->actingAs($this->seller)->delete("/contactos/{$this->contact->id}/cliente", ['type_id' => $this->clients->id, 'stay' => 1])->assertSessionHas('ok');
        $this->assertSame([$prov->id], $this->contact->memberships()->pluck('contact_type_id')->all());

        $this->actingAs($this->admin)->delete("/clientes/pestanas/{$this->clients->id}")->assertSessionHas('error');
        $this->actingAs($this->seller)->delete("/clientes/pestanas/{$prov->id}")->assertForbidden();
        $this->actingAs($this->admin)->delete("/clientes/pestanas/{$prov->id}")->assertSessionHas('ok');

        $this->assertNull(ContactType::find($prov->id));
        $this->assertSame(0, ClientField::where('contact_type_id', $prov->id)->count(), 'Sus columnas se van con la tabla');
        $this->assertSame(0, $this->contact->memberships()->count());
        $this->assertNotNull(Conversation::find($this->conv->id), 'La conversación se conserva');
        $this->assertSame(1, Lead::count(), 'Los leads se conservan');
    }

    public function test_graficos_por_pestana_incluido_uno_por_columna(): void
    {
        $prov = $this->newTab('Proveedores');
        $this->actingAs($this->admin)->post('/clientes/columnas', ['type_id' => $prov->id, 'label' => 'Rubro', 'type' => 'select', 'options' => ['Repuestos', 'Combustible']]);
        $rubro = ClientField::where('contact_type_id', $prov->id)->where('key', 'rubro')->first();
        foreach (['51900000001' => 'Repuestos', '51900000002' => 'Repuestos', '51900000003' => 'Combustible'] as $phone => $value) {
            $this->markAs(Contact::create(['phone' => $phone]), null, null, $prov, ['rubro' => ['v' => $value, 'src' => 'manual']]);
        }

        $this->actingAs($this->admin)->put("/clientes/pestanas/{$prov->id}", ['charts' => ['ratings', "field:{$rubro->id}", 'inventado']])->assertSessionHas('ok');
        $this->assertSame(['ratings', "field:{$rubro->id}"], $prov->fresh()->charts);

        $this->actingAs($this->admin)->get("/clientes?tipo={$prov->id}")->assertInertia(fn (Assert $p) => $p
            ->where('type.charts', ['ratings', "field:{$rubro->id}"])
            ->where('stats.byField.0.title', 'Por «Rubro»')
            ->where('stats.byField.0.items.0', ['label' => 'Repuestos', 'count' => 2])
            ->where('stats.byField.0.items.1', ['label' => 'Combustible', 'count' => 1]));
    }

    public function test_el_bot_solo_reconoce_a_los_clientes_y_la_limpieza_protege_cualquier_pestana(): void
    {
        $prov = $this->newTab('Proveedores');
        $this->markAs($this->contact, null, null, $prov);
        $prompt = app(PromptBuilder::class)->build($this->contact->fresh(), null, $this->conv->line->effectiveProfile());
        $this->assertStringNotContainsString('CLIENTE RECURRENTE', $prompt, 'Un proveedor no es tratado como cliente');

        $this->conv->update(['last_message_at' => now()->subYears(2)]);
        $this->artisan('app:limpiar')->assertSuccessful();
        $this->assertNotNull(Conversation::find($this->conv->id), 'Guardado en una pestaña: no se limpia');

        // Al eliminar su conversación, sale de todas sus pestañas (con aviso previo)
        $this->actingAs($this->admin)->get("/conversaciones/{$this->conv->id}")->assertInertia(fn (Assert $p) => $p->where('removal.lists', ['Proveedores']));
    }
}
