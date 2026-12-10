<?php

namespace App\Services;

use App\Models\BotProfile;
use App\Models\CatalogItem;
use App\Models\KnowledgeEntry;
use App\Models\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lo que la IA necesita del catálogo, en la menor cantidad de texto posible:
 * un índice (categorías y etiquetas) para el prompt y búsquedas con pocos resultados cortos.
 */
class CatalogSearch
{
    public const RESULTS = 5;

    /** Palabras que no ayudan a buscar. */
    private const STOPWORDS = [
        'de', 'del', 'la', 'el', 'los', 'las', 'un', 'una', 'unos', 'unas', 'y', 'o', 'en', 'con', 'para', 'por',
        'que', 'me', 'mi', 'tu', 'su', 'al', 'lo', 'le', 'se', 'es', 'hay', 'tiene', 'tienen', 'quiero', 'busco',
        'necesito', 'precio', 'precios', 'cuanto', 'cuesta', 'costo', 'info', 'informacion', 'sobre', 'algo',
    ];

    /** Categorías y etiquetas con su cantidad de ítems. Unas pocas líneas, aunque el catálogo tenga miles. */
    public function index(BotProfile $profile): string
    {
        $cats = $profile->catalogQuery()->whereNotNull('category')->where('category', '!=', '')
            ->selectRaw('category, count(*) as n')->groupBy('category')->orderByDesc('n')->limit(40)
            ->get()->map(fn ($r) => "{$r->category} ({$r->n})")->implode(', ');

        $itemIds = $profile->catalogQuery()->select('id');
        $tags = Tag::query()
            ->whereHas('items', fn ($q) => $q->whereIn('catalog_items.id', $itemIds))
            ->withCount(['items' => fn ($q) => $q->whereIn('catalog_items.id', $profile->catalogQuery()->select('id'))])
            ->orderByDesc('items_count')->limit(40)->get()
            ->map(fn ($t) => "{$t->name} ({$t->items_count})")->implode(', ');

        return trim(($cats ? "Categorías: {$cats}." : '') . ($tags ? "\nEtiquetas: {$tags}." : ''));
    }

    /**
     * @return array{total:int, items:Collection<int,CatalogItem>}
     */
    public function search(BotProfile $profile, ?string $text, ?string $category = null, array $tags = [], ?float $maxPrice = null, int $limit = self::RESULTS): array
    {
        $words = $this->words($text);
        $q = $profile->catalogQuery()->with(['tags', 'files' => fn ($f) => $f->where('active', true)]);

        if ($category = CatalogItem::normalize($category)) {
            $q->whereRaw('lower(category) like ?', ['%' . $category . '%']);
        }
        if ($tags = array_filter(array_map(fn ($t) => mb_strtolower(trim((string) $t)), $tags))) {
            $q->whereHas('tags', fn ($t) => $t->whereIn(\DB::raw('lower(name)'), $tags));
        }
        if ($maxPrice) {
            $q->where('price', '<=', $maxPrice);
        }
        if ($words) {
            $q->where(function ($w) use ($words) {
                foreach ($words as $word) {
                    $w->orWhere('search_text', 'like', '%' . $word . '%');
                }
            });
        }

        // El catálogo de un perfil son cientos de ítems, no millones: se puntúa en PHP con candidatos acotados.
        $candidates = $q->limit(400)->get();
        $scored = $candidates
            ->map(fn (CatalogItem $item) => ['item' => $item, 'score' => $this->score($item, $words)])
            ->sortByDesc('score')->values();

        // Descarta coincidencias débiles ("20" en "Producto 20") cuando hay resultados mucho mejores
        if ($words && $scored->isNotEmpty()) {
            $best = $scored->first()['score'];
            $scored = $scored->filter(fn ($r) => $r['score'] >= $best * 0.5)->values();
        }

        return ['total' => $scored->count(), 'items' => $scored->take($limit)->pluck('item')];
    }

    /** Resultado compacto para la IA: ítems cortos y los archivos que tiene cada uno. */
    public function forAi(Collection $items, int $total): string
    {
        if ($items->isEmpty()) {
            return 'Sin resultados.';
        }
        $out = $items->map(function (CatalogItem $item) {
            $line = $item->toPromptShort();
            if ($item->files->isNotEmpty()) {
                $line .= "\n  Archivos: " . $item->files->map(fn ($f) => "[Archivo {$f->id}] {$f->title}")->implode(', ');
            }
            return $line;
        })->implode("\n");

        if ($total > $items->count()) {
            $out .= "\n(Hay {$total} coincidencias; se muestran las {$items->count()} más relevantes. Si no está lo que busca, pide más detalles al cliente y vuelve a buscar.)";
        }
        return $out;
    }

    /** Ficha completa de un ítem, solo cuando el cliente se interesa en él. */
    public function detail(BotProfile $profile, int $id): ?string
    {
        $item = $profile->catalogQuery()->with(['tags', 'files' => fn ($f) => $f->where('active', true)])->find($id);
        if (! $item) {
            return null;
        }
        $text = $item->toPromptLine();
        if ($item->tags->isNotEmpty()) {
            $text .= "\n  Etiquetas: " . $item->tags->pluck('name')->implode(', ');
        }
        if ($item->files->isNotEmpty()) {
            $text .= "\n  Archivos: " . $item->files->map(fn ($f) => "[Archivo {$f->id}] {$f->title}")->implode(', ');
        }
        return $text;
    }

    public function knowledge(BotProfile $profile, int $id): ?KnowledgeEntry
    {
        return $profile->knowledgeQuery()->find($id);
    }

    private function words(?string $text): array
    {
        return collect(preg_split('/[^a-z0-9.]+/', CatalogItem::normalize($text)))
            ->map(fn ($w) => trim($w, '.'))
            ->filter(fn ($w) => mb_strlen($w) >= 2 && ! in_array($w, self::STOPWORDS, true))
            ->map(fn ($w) => strlen($w) > 4 ? rtrim($w, 's') : $w) // "excavadoras" -> "excavadora"
            ->unique()->take(8)->values()->all();
    }

    private function score(CatalogItem $item, array $words): float
    {
        if (! $words) {
            return -$item->sort;
        }
        $name = CatalogItem::normalize($item->name);
        $category = CatalogItem::normalize($item->category);
        $tags = CatalogItem::normalize($item->tags->pluck('name')->implode(' '));
        $all = (string) $item->search_text;

        $score = 0;
        $hits = 0;
        foreach ($words as $w) {
            $hit = false;
            if (str_contains($name, $w)) { $score += 5; $hit = true; }
            if (str_contains($tags, $w)) { $score += 4; $hit = true; }
            if (str_contains($category, $w)) { $score += 3; $hit = true; }
            if (! $hit && str_contains($all, $w)) { $score += 1; $hit = true; }
            $hits += $hit ? 1 : 0;
        }
        if ($hits === count($words)) {
            $score += 3; // coincide con todo lo que pidió el cliente
        }
        return $score;
    }
}
