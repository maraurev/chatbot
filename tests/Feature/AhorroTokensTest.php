<?php

namespace Tests\Feature;

use App\Models\BotProfile;
use App\Models\CatalogItem;
use App\Models\Conversation;
use App\Models\KnowledgeEntry;
use App\Models\Setting;
use App\Models\WhatsAppLine;
use App\Services\CatalogSearch;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** La IA recibe solo lo necesario: índice del catálogo, búsquedas cortas, historial corto con resumen. */
class AhorroTokensTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppLine $line;
    private BotProfile $profile;
    private array $requests = [];
    private array $script = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::setMany(['ai_api_key' => 'k', 'ai_model' => 'gemini-2.5-flash', 'ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai']);
        $this->line = WhatsAppLine::first();
        $this->profile = $this->line->effectiveProfile();
        $this->profile->update(['catalog_mode' => 'all']);

        Http::fake(function (Request $request) {
            $this->requests[] = $request->data();
            $system = $request['messages'][0]['content'] ?? '';
            if (str_starts_with($system, 'Resume en español')) {
                return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '- Cliente busca excavadora para obra en Cusco']]], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 20, 'total_tokens' => 320]]);
            }
            $msgs = $request['messages'];
            $last = end($msgs);
            $next = ($last['role'] ?? '') === 'tool' ? null : array_shift($this->script);
            $message = $next
                ? ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c' . uniqid(), 'type' => 'function', 'function' => ['name' => $next[0], 'arguments' => json_encode($next[1])]]]]
                : ['role' => 'assistant', 'content' => 'Listo'];

            return Http::response(['choices' => [['message' => $message]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 50, 'total_tokens' => 1050]]);
        });
    }

    private function bigCatalog(int $n = 120): void
    {
        CatalogItem::query()->delete();
        for ($i = 1; $i <= $n; $i++) {
            CatalogItem::create([
                'name' => "Producto genérico {$i}", 'category' => $i % 2 ? 'Generadores' : 'Compresoras',
                'description' => str_repeat('Descripción larga del equipo. ', 10), 'price' => 100 + $i, 'currency' => 'PEN', 'active' => true,
            ]);
        }
        $exc = CatalogItem::create(['name' => 'Excavadora CAT 320', 'category' => 'Excavadoras', 'description' => 'Hidráulica de 20 toneladas', 'price' => 1800, 'currency' => 'PEN', 'active' => true]);
        $exc->syncTags('20 toneladas, con operador');
        CatalogItem::create(['name' => 'Mini excavadora Bobcat', 'category' => 'Excavadoras', 'description' => '3 toneladas', 'price' => 600, 'currency' => 'PEN', 'active' => true]);
    }

    private function chat(string $text): Conversation
    {
        $service = app(ChatbotService::class);
        $conv = $service->conversationFor('51999000111', 'Ana', $this->line);
        $service->storeInbound($conv, $text);
        $service->reply($conv);

        return $conv->fresh();
    }

    private function mainRequests(): array
    {
        return array_values(array_filter($this->requests, fn ($r) => ! str_starts_with($r['messages'][0]['content'] ?? '', 'Resume en español')));
    }

    public function test_un_catalogo_grande_no_va_en_el_prompt_solo_su_indice(): void
    {
        $this->bigCatalog();
        $this->chat('Hola, ¿qué excavadoras tienen?');

        $system = $this->mainRequests()[0]['messages'][0]['content'];
        $this->assertStringNotContainsString('Producto genérico 7', $system);
        $this->assertStringContainsString('122 ítems', $system);
        $this->assertMatchesRegularExpression('/\[Cat \d+\] Excavadoras \(2 ítems\)/u', $system);
        $this->assertStringContainsString('20 toneladas (1)', $system);
        $this->assertLessThan(6000, mb_strlen($system));

        $tools = collect($this->mainRequests()[0]['tools'])->pluck('function.name');
        $this->assertTrue($tools->contains('buscar_catalogo') && $tools->contains('ver_item'));
    }

    public function test_un_catalogo_pequeno_va_completo(): void
    {
        $this->chat('Hola');
        $this->assertStringContainsString('[ID 1] Excavadora CAT 320', $this->mainRequests()[0]['messages'][0]['content']);
    }

    public function test_la_busqueda_ignora_tildes_ordena_por_relevancia_y_devuelve_pocos_resultados(): void
    {
        $this->bigCatalog();
        $search = app(CatalogSearch::class);

        $found = $search->search($this->profile, 'excavadóras de 20 TONELADAS');
        $this->assertSame('Excavadora CAT 320', $found['items']->first()->name);

        $byTag = $search->search($this->profile, null, null, ['Con Operador']);
        $this->assertSame(1, $byTag['total']);

        $generic = $search->search($this->profile, 'producto');
        $this->assertSame(120, $generic['total']);
        $this->assertCount(CatalogSearch::RESULTS, $generic['items']);
        $text = $search->forAi($generic['items'], $generic['total']);
        $this->assertLessThan(200, mb_strlen(explode("\n", $text)[0])); // descripción recortada
        $this->assertStringContainsString('Hay 120 coincidencias', $text);

        $cheap = $search->search($this->profile, 'excavadora', null, [], 1000);
        $this->assertSame(['Mini excavadora Bobcat'], $cheap['items']->pluck('name')->all());
    }

    public function test_el_bot_busca_y_luego_pide_la_ficha_completa(): void
    {
        $this->bigCatalog();
        $exc = CatalogItem::where('name', 'Excavadora CAT 320')->first();
        $this->script = [['buscar_catalogo', ['texto' => 'excavadora 20 toneladas']]];
        $this->chat('Necesito una excavadora de 20 toneladas');

        $toolMsg = collect($this->mainRequests()[1]['messages'])->firstWhere('role', 'tool');
        $this->assertStringContainsString("[ID {$exc->id}] Excavadora CAT 320", $toolMsg['content']);
        $this->assertStringNotContainsString('Producto genérico', $toolMsg['content']);

        $this->requests = [];
        $this->script = [['ver_item', ['item_id' => $exc->id]]];
        $this->chat('¿Qué incluye?');
        $toolMsg = collect($this->mainRequests()[1]['messages'])->firstWhere('role', 'tool');
        $this->assertStringContainsString('Hidráulica de 20 toneladas', json_decode($toolMsg['content'], true)['item']);
    }

    public function test_historial_corto_con_resumen_de_lo_anterior_y_tokens_por_conversacion(): void
    {
        $service = app(ChatbotService::class);
        $conv = $service->conversationFor('51999000111', 'Ana', $this->line);
        for ($i = 1; $i <= 24; $i++) {
            $i % 2 ? $service->storeInbound($conv, "mensaje del cliente {$i}") : $service->storeOutbound($conv, "respuesta {$i}");
        }
        $service->storeInbound($conv, 'último mensaje');
        $service->reply($conv);

        $main = $this->mainRequests()[0]['messages'];
        $this->assertCount(1 + ChatbotService::HISTORY_LIMIT, $main);
        $this->assertStringContainsString('RESUMEN DE LA CONVERSACIÓN ANTERIOR', $main[0]['content']);
        $this->assertStringContainsString('Cliente busca excavadora', $main[0]['content']);

        $conv->refresh();
        $this->assertNotNull($conv->summary_until_id);
        $this->assertSame(2, $conv->ai_requests); // resumen + respuesta
        $this->assertSame(1370, (int) $conv->ai_tokens);

        // El siguiente mensaje reutiliza el resumen sin volver a llamar para resumir
        $this->requests = [];
        $service->storeInbound($conv, 'otro');
        $service->reply($conv);
        $this->assertCount(1, $this->requests);
    }

    public function test_informacion_larga_va_solo_con_titulos_y_se_lee_con_leer_info(): void
    {
        KnowledgeEntry::query()->delete();
        $info = KnowledgeEntry::create(['title' => 'Políticas de pago', 'content' => str_repeat('Detalle de pagos. ', 200), 'active' => true, 'sort' => 1]);
        $this->profile->update(['knowledge_mode' => 'all']);
        $this->script = [['leer_info', ['info_id' => $info->id]]];
        $this->chat('¿Cómo se paga?');

        $system = $this->mainRequests()[0]['messages'][0]['content'];
        $this->assertStringContainsString("[Info {$info->id}] Políticas de pago", $system);
        $this->assertStringNotContainsString('Detalle de pagos. Detalle de pagos.', $system);
        $toolMsg = collect($this->mainRequests()[1]['messages'])->firstWhere('role', 'tool');
        $this->assertStringContainsString('Detalle de pagos.', $toolMsg['content']);
    }
}
