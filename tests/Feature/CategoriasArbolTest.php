<?php

namespace Tests\Feature;

use App\Models\BotProfile;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\CatalogSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Categorías en árbol: panel, ítems por rama y el bot bajando nivel por nivel. */
class CategoriasArbolTest extends TestCase
{
    use RefreshDatabase;

    private BotProfile $profile;
    private Category $maq, $exc, $orugas, $ruedas, $herr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@admin.com')->first());
        CatalogItem::query()->delete();
        Category::query()->delete();
        $this->profile = WhatsAppLine::first()->effectiveProfile();
        $this->profile->update(['catalog_mode' => 'all']);

        $this->maq = Category::create(['name' => 'Maquinaria']);
        $this->exc = Category::create(['name' => 'Excavadoras', 'parent_id' => $this->maq->id, 'description' => 'Para movimiento de tierras']);
        $this->orugas = Category::create(['name' => 'De orugas', 'parent_id' => $this->exc->id]);
        $this->ruedas = Category::create(['name' => 'De ruedas', 'parent_id' => $this->exc->id]);
        $this->herr = Category::create(['name' => 'Herramientas']);

        CatalogItem::create(['name' => 'CAT 320', 'category_id' => $this->orugas->id, 'currency' => 'PEN', 'price' => 1800, 'active' => true]);
        CatalogItem::create(['name' => 'Komatsu PC200', 'category_id' => $this->orugas->id, 'currency' => 'PEN', 'active' => true]);
        CatalogItem::create(['name' => 'JCB 3CX', 'category_id' => $this->ruedas->id, 'currency' => 'PEN', 'active' => true]);
        CatalogItem::create(['name' => 'Taladro', 'category_id' => $this->herr->id, 'currency' => 'PEN', 'active' => true]);
    }

    public function test_rutas_y_conteos_del_arbol(): void
    {
        $this->assertSame('/' . $this->maq->id . '/' . $this->exc->id . '/' . $this->orugas->id . '/', $this->orugas->fresh()->path);
        $this->assertSame(2, $this->orugas->fresh()->depth);
        $this->assertSame('Maquinaria > Excavadoras > De orugas', CatalogItem::where('name', 'CAT 320')->value('category'));

        $tree = Category::tree();
        $maq = collect($tree)->firstWhere('name', 'Maquinaria');
        $this->assertSame(3, $maq['count']);
        $this->assertSame(2, $maq['children'][0]['children'][0]['count']);
    }

    public function test_texto_de_plantillas_crea_la_rama(): void
    {
        $item = CatalogItem::create(['name' => 'Grúa', 'category' => 'Maquinaria > Grúas > Telescópicas', 'currency' => 'PEN', 'active' => true]);
        $this->assertSame('Telescópicas', $item->categoryNode->name);
        $this->assertSame($this->maq->id, $item->categoryNode->parent->parent_id);
        $this->assertSame(1, Category::where('name', 'Maquinaria')->count(), 'Reutiliza la rama que ya existe');
    }

    public function test_renombrar_mover_y_eliminar_desde_el_panel(): void
    {
        $this->put("/categorias/{$this->exc->id}", ['name' => 'Excavadoras hidráulicas', 'parent_id' => $this->maq->id])->assertSessionHasNoErrors();
        $this->assertSame('Maquinaria > Excavadoras hidráulicas > De orugas', CatalogItem::where('name', 'CAT 320')->value('category'));

        // Mover la rama de excavadoras a la raíz
        $this->put("/categorias/{$this->exc->id}", ['name' => 'Excavadoras hidráulicas', 'parent_id' => null]);
        $this->assertSame(1, $this->orugas->fresh()->depth);
        $this->assertSame('Excavadoras hidráulicas > De orugas', CatalogItem::where('name', 'CAT 320')->value('category'));

        // No se puede mover dentro de sí misma
        $this->put("/categorias/{$this->exc->id}", ['name' => 'X', 'parent_id' => $this->orugas->id])->assertSessionHasErrors('parent_id');

        // Eliminar: sus subcategorías e ítems suben un nivel
        $this->delete("/categorias/{$this->exc->id}")->assertSessionHasNoErrors();
        $this->assertNull($this->orugas->fresh()->parent_id);
        $this->post('/categorias', ['name' => 'Nueva', 'parent_id' => $this->herr->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Category::where('name', 'Nueva')->value('depth'));
    }

    public function test_filtrar_el_catalogo_por_una_rama(): void
    {
        $this->get("/catalogo?cat={$this->maq->id}")->assertInertia(fn ($p) => $p->where('items.total', 3)->where('tree.0.name', 'Herramientas'));
        $this->get("/catalogo?cat={$this->ruedas->id}")->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.name', 'JCB 3CX'));
        $this->get('/catalogo?cat=sin')->assertInertia(fn ($p) => $p->where('items.total', 0));
    }

    public function test_el_bot_recibe_solo_el_primer_nivel_y_baja_por_el_arbol(): void
    {
        $search = app(CatalogSearch::class);
        $index = $search->index($this->profile);
        $this->assertStringContainsString("[Cat {$this->maq->id}] Maquinaria (3 ítems, 1 subcategorías)", $index);
        $this->assertStringNotContainsString('De orugas', $index);
        $this->assertStringNotContainsString('CAT 320', $index);

        $view = $search->categoryView($this->profile, $this->exc->id);
        $this->assertStringContainsString('Ruta: Maquinaria > Excavadoras', $view);
        $this->assertStringContainsString("[Cat {$this->orugas->id}] De orugas (2 ítems)", $view);
        $this->assertStringNotContainsString('CAT 320', $view, 'Aún no lista ítems: tiene subcategorías');

        $leaf = $search->categoryView($this->profile, $this->orugas->id);
        $this->assertStringContainsString('CAT 320', $leaf);

        $found = $search->search($this->profile, null, null, [], null, 5, $this->maq->id);
        $this->assertSame(3, $found['total']);
    }

    public function test_perfil_con_solo_una_rama(): void
    {
        $this->profile->update(['catalog_mode' => 'categories', 'catalog_categories' => [$this->exc->id]]);
        $this->assertSame(3, $this->profile->fresh()->catalogQuery()->count());

        $search = app(CatalogSearch::class);
        $index = $search->index($this->profile->fresh());
        $this->assertStringContainsString("[Cat {$this->exc->id}] Excavadoras", $index);
        $this->assertStringNotContainsString('Herramientas', $index);
        $this->assertNull($search->categoryView($this->profile->fresh(), $this->herr->id), 'Fuera de su rama');
    }
}
