<?php

namespace Tests\Feature;

use App\Models\BotProfile;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Clientes: correo/RUC de sus leads, cuadro estadístico, exportación y borrado amarrado. */
class ClientesEstadisticasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private WhatsAppLine $line;
    private Category $exc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->line = WhatsAppLine::first();
        $maq = Category::create(['name' => 'Maquinaria']);
        $this->exc = Category::create(['name' => 'Excavadoras', 'parent_id' => $maq->id]);
    }

    private function client(string $phone, string $name, array $leads, ?string $rating = null): Contact
    {
        $c = Contact::create(['phone' => $phone, 'name' => $name]);
        $m = $this->markAs($c, $rating);
        Conversation::create(['contact_id' => $c->id, 'whatsapp_line_id' => $this->line->id, 'last_message_at' => now()]);
        foreach ($leads as $l) {
            Lead::create(['contact_id' => $c->id, 'whatsapp_line_id' => $this->line->id] + $l);
        }
        app(\App\Services\ClientProfile::class)->autofill($m->load('contact'));

        return $c->fresh();
    }

    public function test_correo_y_ruc_del_lead_estadisticas_y_lo_mas_pedido(): void
    {
        $this->client('51900000001', 'Constructora Inca', [
            ['status' => 'ganado', 'interest' => 'Alquiler excavadora', 'category_id' => $this->exc->id, 'data' => ['correo' => 'viejo@inca.pe']],
            ['status' => 'ganado', 'interest' => 'Excavadora 20 t', 'category_id' => $this->exc->id, 'data' => ['correo' => 'compras@inca.pe', 'ruc' => '20123456789']],
        ], 'bueno');
        $this->client('51900000002', 'Juan', [
            ['status' => 'ganado', 'interest' => 'Martillo hidráulico'],
            ['status' => 'perdido', 'interest' => 'Grúa'],
        ]);
        $this->client('51900000003', 'Rosa', [['status' => 'nuevo', 'interest' => 'Volquete', 'data' => ['numero_dni' => '45678912']]], 'malo');

        $this->actingAs($this->admin)->get('/clientes')->assertInertia(fn (Assert $p) => $p
            ->where('stats.total', 3)
            ->where('stats.buyers', 2)
            ->where('stats.recurrent', 1)
            ->where('stats.wonTotal', 3)
            ->where('stats.top.0.label', 'Maquinaria > Excavadoras')
            ->where('stats.top.0.count', 2)
            ->where('stats.top.0.category', true)
            ->where('stats.top.1.label', 'Martillo hidráulico')
            ->where('stats.top.1.category', false)
            ->where('stats.ratings.0.count', 1)
            ->has('clients.data', 3)
        );

        $inca = Contact::where('name', 'Constructora Inca')->first();
        $this->assertSame(['email' => 'compras@inca.pe', 'document' => '20123456789'], $inca->leadDetails(), 'El dato más reciente gana');
        $this->assertSame('45678912', Contact::where('name', 'Rosa')->first()->leadDetails()['document']);
    }

    public function test_exportar_respeta_los_filtros(): void
    {
        $this->client('51900000001', 'Constructora Inca', [['status' => 'ganado', 'interest' => 'Excavadora', 'data' => ['email' => 'compras@inca.pe', 'ruc' => '20123456789']]], 'bueno');
        $this->client('51900000002', 'Juan', [['status' => 'nuevo', 'interest' => 'Grúa']], 'malo');

        $csv = $this->actingAs($this->admin)->get('/clientes/exportar?calificacion=bueno')->assertOk()->streamedContent();
        $this->assertStringContainsString('Nombre;Teléfono;"RUC / DNI";Correo', $csv);
        $this->assertStringContainsString('"Constructora Inca";51900000001;20123456789;compras@inca.pe;Bueno', $csv);
        $this->assertStringNotContainsString('Juan', $csv);
    }

    public function test_el_bot_anota_el_item_y_la_categoria_del_catalogo(): void
    {
        $item = CatalogItem::create(['name' => 'Excavadora CAT 320', 'category_id' => $this->exc->id, 'active' => true, 'price' => 100]);
        $profile = $this->line->effectiveProfile();
        $contact = Contact::create(['phone' => '51911111111']);
        $conv = Conversation::create(['contact_id' => $contact->id, 'whatsapp_line_id' => $this->line->id]);
        $bot = app(ChatbotService::class);
        $save = new \ReflectionMethod($bot, 'toolSaveLead');

        $save->invoke($bot, ['nombre' => 'Ana', 'item_id' => $item->id], $conv, $profile);
        $lead = Lead::sole();
        $this->assertSame($item->id, $lead->catalog_item_id);
        $this->assertSame($this->exc->id, $lead->category_id);

        $save->invoke($bot, ['item_id' => 99999, 'categoria_id' => 88888], $conv, $profile);
        $this->assertSame($this->exc->id, $lead->fresh()->category_id, 'IDs inventados se ignoran');

        $tools = json_encode((new \ReflectionMethod($bot, 'toolDefinitions'))->invoke($bot, $profile));
        $this->assertStringContainsString('categoria_id', $tools);
    }

    public function test_eliminar_a_un_cliente_lo_quita_de_la_lista_con_aviso(): void
    {
        $c = $this->client('51900000001', 'Constructora Inca', [['status' => 'ganado', 'interest' => 'Excavadora']], 'bueno');
        $conv = Conversation::where('contact_id', $c->id)->first();

        $this->actingAs($this->admin)->get("/conversaciones/{$conv->id}")->assertInertia(fn (Assert $p) => $p->where('removal.isClient', true));
        $this->actingAs($this->admin)->delete("/conversaciones/{$conv->id}", ['reason' => 'Cliente pidió borrar sus datos']);

        $c->refresh();
        $this->assertFalse($c->is_client);
        $this->assertSame(0, $c->memberships()->count(), 'Sale de todas sus pestañas');
        $this->actingAs($this->admin)->get('/clientes')->assertInertia(fn (Assert $p) => $p->where('total', 0));
    }
}
