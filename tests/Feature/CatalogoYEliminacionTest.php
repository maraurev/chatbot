<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\BotProfile;
use App\Models\CatalogFile;
use App\Models\CatalogItem;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Tag;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\MediaProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Catálogo grande (etiquetas, filtros, lotes, archivos de 30 MB) y eliminar líneas/perfiles con destino. */
class CatalogoYEliminacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->actingAs($this->admin);
    }

    // ------------------------------------------------------------------ catálogo

    public function test_crear_item_con_etiquetas_y_caracteristicas_desde_el_panel_lateral(): void
    {
        $this->post('/catalogo', [
            'name' => 'Grúa 50 t', 'category' => 'Grúas', 'currency' => 'PEN', 'price' => 2500, 'active' => true,
            'tags' => ['Con operador', 'Oferta'], 'specs' => [['k' => 'Alcance', 'v' => '40 m'], ['k' => '', 'v' => 'ignorado']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = CatalogItem::where('name', 'Grúa 50 t')->firstOrFail();
        $this->assertSame(['Alcance' => '40 m'], $item->specs);
        $this->assertEqualsCanonicalizing(['Con operador', 'Oferta'], $item->tags->pluck('name')->all());
        $this->assertStringContainsString('con operador', $item->fresh()->search_text);

        // Al reutilizar la etiqueta con otras mayúsculas no se duplica
        $this->put("/catalogo/{$item->id}", ['name' => 'Grúa 50 t', 'currency' => 'PEN', 'active' => true, 'tags' => ['con OPERADOR']])->assertSessionHasNoErrors();
        $this->assertSame(2, Tag::count());
        $this->assertSame(['Con operador'], $item->fresh()->tags->pluck('name')->all());

        $this->get("/catalogo?editar={$item->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Catalog/Index')->where('editing.name', 'Grúa 50 t')->where('editing.tags.0', 'Con operador'));
    }

    public function test_filtrar_por_varias_etiquetas_busqueda_sin_tildes_y_paginacion(): void
    {
        CatalogItem::query()->delete();
        for ($i = 1; $i <= 30; $i++) {
            CatalogItem::create(['name' => "Equipo {$i}", 'category' => 'Varios', 'currency' => 'PEN', 'active' => true]);
        }
        $a = CatalogItem::create(['name' => 'Excavadora CAT', 'category' => 'Excavadoras', 'currency' => 'PEN', 'active' => true]);
        $a->syncTags(['Oferta', '20 toneladas']);
        $b = CatalogItem::create(['name' => 'Mini excavadora', 'category' => 'Excavadoras', 'currency' => 'PEN', 'active' => true]);
        $b->syncTags(['Oferta']);
        $oferta = Tag::where('name', 'Oferta')->first();
        $veinte = Tag::where('name', '20 toneladas')->first();

        $this->get('/catalogo')->assertInertia(fn ($p) => $p->where('items.total', 32)->has('items.data', 25)->where('items.last_page', 2));
        $this->get("/catalogo?tags[]={$oferta->id}")->assertInertia(fn ($p) => $p->where('items.total', 2));
        $this->get("/catalogo?tags[]={$oferta->id}&tags[]={$veinte->id}")->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.name', 'Excavadora CAT'));
        $this->get('/catalogo?q=EXCAVADÓRA')->assertInertia(fn ($p) => $p->where('items.total', 2));
        $exc = \App\Models\Category::where('name', 'Excavadoras')->value('id');
        $this->get("/catalogo?cat={$exc}")->assertInertia(fn ($p) => $p->where('items.total', 2));
    }

    public function test_acciones_en_lote(): void
    {
        $ids = collect(range(1, 3))->map(fn ($i) => CatalogItem::create(['name' => "Lote {$i}", 'currency' => 'PEN', 'active' => true])->id)->all();

        $this->post('/catalogo/lote', ['ids' => $ids, 'action' => 'tag', 'tag' => 'Temporada'])->assertSessionHasNoErrors();
        $this->assertSame(3, Tag::where('name', 'Temporada')->first()->items()->count());
        $this->assertStringContainsString('temporada', CatalogItem::find($ids[0])->search_text);

        $this->post('/catalogo/lote', ['ids' => [$ids[0]], 'action' => 'untag', 'tag' => 'temporada']);
        $this->assertSame(2, Tag::where('name', 'Temporada')->first()->items()->count());

        $this->post('/catalogo/lote', ['ids' => $ids, 'action' => 'deactivate']);
        $this->assertSame(0, CatalogItem::whereIn('id', $ids)->where('active', true)->count());

        $usados = \App\Models\Category::create(['name' => 'Usados']);
        $this->post('/catalogo/lote', ['ids' => $ids, 'action' => 'category', 'category_id' => $usados->id]);
        $this->assertSame(3, CatalogItem::where('category_id', $usados->id)->where('category', 'Usados')->count());

        $this->post('/catalogo/lote', ['ids' => $ids, 'action' => 'delete'])->assertSessionHasNoErrors();
        $this->assertSame(0, CatalogItem::whereIn('id', $ids)->count());
    }

    public function test_archivos_de_hasta_30_mb_y_video_grande_se_envia_como_documento(): void
    {
        $item = CatalogItem::firstOrFail();

        $this->post("/catalogo/{$item->id}/archivos", [
            'title' => 'Video de la máquina', 'tags' => ['Video'],
            'file' => UploadedFile::fake()->create('demo.mp4', 20 * 1024, 'video/mp4'),
        ])->assertSessionHasNoErrors();

        $this->post("/catalogo/{$item->id}/archivos", [
            'title' => 'Muy grande',
            'file' => UploadedFile::fake()->create('enorme.pdf', 31 * 1024, 'application/pdf'),
        ])->assertSessionHasErrors('file');

        $file = CatalogFile::firstOrFail();
        $this->assertSame(['Video'], $file->tags->pluck('name')->all());

        $conv = Conversation::create(['contact_id' => Contact::create(['phone' => '51900000001'])->id, 'whatsapp_line_id' => WhatsAppLine::first()->id]);
        $msg = app(MediaProcessor::class)->outboundFromCatalog($conv, $file);
        $this->assertSame('document', $msg->type);
    }

    public function test_etiquetas_renombrar_y_eliminar(): void
    {
        $item = CatalogItem::firstOrFail();
        $item->syncTags(['Promo']);
        $tag = Tag::first();

        $this->put("/etiquetas/{$tag->id}", ['name' => 'Promoción', 'color' => 'amber'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('promocion', $item->fresh()->search_text);

        $this->delete("/etiquetas/{$tag->id}");
        $this->assertSame(0, $item->fresh()->tags()->count());
    }

    // ------------------------------------------------------------------ eliminar líneas y perfiles

    public function test_eliminar_linea_pasa_chats_y_leads_al_destino_y_junta_conversaciones(): void
    {
        $seller = User::create(['name' => 'V', 'email' => 'v@t.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads']]);
        $old = WhatsAppLine::first();
        $old->update(['phone_number_id' => '111']);
        $old->users()->sync([$seller->id]);
        $target = WhatsAppLine::create(['name' => 'Destino', 'bot_profile_id' => $old->bot_profile_id]);

        $ana = Contact::create(['phone' => '51911111111']);
        $luis = Contact::create(['phone' => '51922222222']);
        $c1 = Conversation::create(['contact_id' => $ana->id, 'whatsapp_line_id' => $old->id]);
        $c1->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'body' => 'hola desde la línea vieja']);
        $c2 = Conversation::create(['contact_id' => $ana->id, 'whatsapp_line_id' => $target->id]);
        $c2->messages()->create(['direction' => 'in', 'sender' => 'cliente', 'body' => 'hola desde el destino']);
        Conversation::create(['contact_id' => $luis->id, 'whatsapp_line_id' => $old->id]);
        Lead::create(['contact_id' => $ana->id, 'whatsapp_line_id' => $old->id, 'bot_profile_id' => $old->bot_profile_id, 'status' => 'nuevo']);
        AiUsage::record($old->id, ['total_tokens' => 500]);

        // Con historial, hay que elegir el destino
        $this->delete("/lineas/{$old->id}")->assertSessionHasErrors('target_id');

        $this->delete("/lineas/{$old->id}", ['target_id' => $target->id, 'move_sellers' => true])->assertSessionHasNoErrors();

        $this->assertSoftDeleted('whatsapp_lines', ['id' => $old->id, 'phone_number_id' => null]);
        $this->assertSame(0, Conversation::where('whatsapp_line_id', $old->id)->count());
        $this->assertSame(2, Conversation::where('whatsapp_line_id', $target->id)->count());
        $this->assertSame(2, $c2->messages()->count(), 'Los mensajes de Ana se juntan en su conversación del destino');
        $this->assertSame(1, Lead::where('whatsapp_line_id', $target->id)->count());
        $this->assertTrue($target->users()->where('users.id', $seller->id)->exists());
        $this->assertSame(500, (int) AiUsage::where('whatsapp_line_id', $old->id)->value('total_tokens'), 'El consumo se conserva para el cobro');

        // El número queda libre para crear otra línea con él
        $this->post('/lineas', ['name' => 'Nueva', 'phone_number_id' => '111', 'bot_profile_id' => $old->bot_profile_id])->assertSessionHasNoErrors();
        $this->get('/lineas')->assertInertia(fn ($p) => $p->has('lines', 2));
    }

    public function test_eliminar_linea_sin_historial_no_pide_destino(): void
    {
        $line = WhatsAppLine::create(['name' => 'Vacía', 'bot_profile_id' => BotProfile::first()->id]);
        $this->delete("/lineas/{$line->id}")->assertSessionHasNoErrors();
        $this->assertSoftDeleted('whatsapp_lines', ['id' => $line->id]);
    }

    public function test_eliminar_perfil_pasa_lineas_y_leads_al_destino_y_conserva_sus_datos(): void
    {
        $line = WhatsAppLine::first();
        $old = $line->profile;
        $target = BotProfile::create(['name' => 'Destino']);
        $lead = Lead::create(['contact_id' => Contact::create(['phone' => '51933333333'])->id, 'whatsapp_line_id' => $line->id,
            'bot_profile_id' => $old->id, 'status' => 'nuevo', 'data' => ['campo_viejo' => 'valor']]);

        $this->delete("/perfiles/{$old->id}")->assertSessionHasErrors('target_id');
        $this->delete("/perfiles/{$old->id}", ['target_id' => $target->id])->assertSessionHasNoErrors();

        $this->assertModelMissing($old);
        $this->assertSame($target->id, $line->fresh()->bot_profile_id);
        $this->assertSame($target->id, $lead->fresh()->bot_profile_id);

        $this->get("/leads/{$lead->id}")->assertInertia(fn ($p) => $p->component('Leads/Show')->where('otherData.campo_viejo', 'valor'));
    }

    public function test_no_se_puede_eliminar_el_unico_perfil(): void
    {
        BotProfile::where('id', '!=', BotProfile::first()->id)->delete();
        $only = BotProfile::first();
        $this->delete("/perfiles/{$only->id}", ['target_id' => $only->id])->assertSessionHas('error');
        $this->assertModelExists($only);
    }
}
