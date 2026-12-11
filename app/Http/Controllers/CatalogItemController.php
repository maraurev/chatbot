<?php

namespace App\Http\Controllers;

use App\Models\CatalogFile;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Tag;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Catálogo pensado para cientos de ítems: búsqueda y filtros en el servidor, etiquetas,
 * edición en un panel lateral (sin cambiar de pantalla) y acciones en lote.
 */
class CatalogItemController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request)
    {
        $tagIds = array_filter(array_map('intval', (array) $request->input('tags', [])));

        $items = CatalogItem::with('tags')->withCount('files')
            ->when($request->q, fn ($q, $t) => $q->where('search_text', 'like', '%' . CatalogItem::normalize($t) . '%'))
            ->when($request->cat, fn ($q, $c) => $c === 'sin' ? $q->whereNull('category_id') : $q->whereIn('category_id', Category::subtreeIds([(int) $c])))
            ->when($tagIds, function ($q) use ($tagIds) {
                // Debe tener todas las etiquetas elegidas
                foreach ($tagIds as $id) {
                    $q->whereHas('tags', fn ($t) => $t->where('tags.id', $id));
                }
            })
            ->when($request->estado === 'activos', fn ($q) => $q->where('active', true))
            ->when($request->estado === 'inactivos', fn ($q) => $q->where('active', false))
            ->orderBy('category')->orderBy('sort')->orderBy('name')
            ->paginate(self::PER_PAGE)->withQueryString();
        $items->getCollection()->transform(fn ($i) => $this->row($i));

        return Inertia::render('Catalog/Index', [
            'items' => $items,
            'filters' => [
                'q' => $request->q, 'cat' => $request->cat, 'estado' => $request->estado,
                'tags' => $tagIds, 'vista' => $request->vista ?: 'items',
            ],
            // Árbol de categorías con cuántos ítems tiene cada rama
            'tree' => Category::tree(),
            'uncategorized' => CatalogItem::whereNull('category_id')->count(),
            'tags' => $this->tagList(),
            'totals' => ['items' => CatalogItem::count(), 'active' => CatalogItem::where('active', true)->count()],
            'generalFiles' => fn () => CatalogFile::with('tags')->whereNull('catalog_item_id')->orderBy('sort')->orderBy('id')->get()->map(fn ($f) => $this->file($f)),
            // Ítem abierto en el panel lateral (?editar=ID o ?editar=nuevo)
            'editing' => fn () => $this->editing($request->editar),
            'media' => ['accept' => '.' . str_replace(',', ',.', Media::EXTENSIONS), 'maxMb' => Media::maxMb()],
        ]);
    }

    public function store(Request $request)
    {
        $item = CatalogItem::create($this->validated($request));
        $item->syncTags($request->input('tags', []));

        // Queda abierto para adjuntarle archivos
        return redirect()->route('catalog.index', array_merge($request->query(), ['editar' => $item->id]))
            ->with('ok', 'Ítem creado. Ahora puedes adjuntarle fichas, fotos o itinerarios.');
    }

    public function update(Request $request, CatalogItem $item)
    {
        $item->update($this->validated($request));
        $item->syncTags($request->input('tags', []));

        return back()->with('ok', 'Ítem actualizado.');
    }

    public function destroy(CatalogItem $item)
    {
        $this->deleteItems(collect([$item]));

        return back()->with('ok', 'Ítem eliminado.');
    }

    /** Acciones sobre varios ítems a la vez. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:tag,untag,activate,deactivate,delete,category'],
            'tag' => ['required_if:action,tag', 'required_if:action,untag', 'nullable', 'string', 'max:40'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $items = CatalogItem::whereIn('id', $data['ids'])->get();
        $n = $items->count() === 1 ? '1 ítem' : $items->count() . ' ítems';
        $s = $items->count() === 1 ? '' : 's';

        switch ($data['action']) {
            case 'tag':
                $tagId = Tag::idsFor([$data['tag']])[0];
                $items->each(function ($i) use ($tagId) {
                    $i->tags()->syncWithoutDetaching([$tagId]);
                    $i->refreshSearchText();
                });
                $msg = "Etiqueta «{$data['tag']}» agregada a {$n}.";
                break;
            case 'untag':
                $tag = Tag::whereRaw('lower(name) = ?', [mb_strtolower($data['tag'])])->first();
                $items->each(function ($i) use ($tag) {
                    if ($tag) {
                        $i->tags()->detach($tag->id);
                        $i->refreshSearchText();
                    }
                });
                $msg = "Etiqueta «{$data['tag']}» quitada de {$n}.";
                break;
            case 'activate':
            case 'deactivate':
                CatalogItem::whereIn('id', $items->pluck('id'))->update(['active' => $data['action'] === 'activate']);
                $msg = $data['action'] === 'activate' ? "{$n} activado{$s}." : "{$n} desactivado{$s}: el bot ya no los ofrece.";
                break;
            case 'category':
                $items->each(fn ($i) => $i->update(['category_id' => $data['category_id'] ?? null]));
                $msg = "Categoría cambiada en {$n}.";
                break;
            default:
                $this->deleteItems($items);
                $msg = "{$n} eliminado{$s}.";
        }

        return back()->with('ok', $msg);
    }

    // ------------------------------------------------------------------ etiquetas

    public function storeTag(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'unique:tags,name'],
            'color' => ['nullable', 'in:' . implode(',', Tag::COLORS)],
        ], ['name.unique' => 'Ya existe una etiqueta con ese nombre.']);
        Tag::create(['name' => trim($data['name']), 'color' => $data['color'] ?? 'slate']);

        return back()->with('ok', 'Etiqueta creada.');
    }

    public function updateTag(Request $request, Tag $tag)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'unique:tags,name,' . $tag->id],
            'color' => ['required', 'in:' . implode(',', Tag::COLORS)],
        ], ['name.unique' => 'Ya existe una etiqueta con ese nombre.']);
        $renamed = $tag->name !== $data['name'];
        $tag->update($data);
        if ($renamed) {
            $tag->items()->get()->each->refreshSearchText();
        }

        return back()->with('ok', 'Etiqueta actualizada.');
    }

    public function destroyTag(Tag $tag)
    {
        $items = $tag->items()->get();
        $tag->delete();
        $items->each->refreshSearchText();

        return back()->with('ok', 'Etiqueta eliminada de todos los ítems y archivos.');
    }

    // ------------------------------------------------------------------ apoyo

    private function tagList()
    {
        return Tag::withCount(['items', 'files'])->orderBy('name')->get()
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'count' => $t->items_count, 'files' => $t->files_count]);
    }

    private function row(CatalogItem $i): array
    {
        return [
            'id' => $i->id,
            'name' => $i->name,
            'category' => $i->category,
            'description' => $i->description,
            'price' => $i->price !== null ? $i->currency . ' ' . number_format((float) $i->price, 2) : null,
            'priceUnit' => $i->price_unit,
            'availability' => $i->availability,
            'active' => $i->active,
            'files' => $i->files_count,
            'tags' => $i->tags->map->only('id', 'name', 'color')->values(),
        ];
    }

    private function editing(?string $id): ?array
    {
        if (! $id) {
            return null;
        }
        if ($id === 'nuevo') {
            return ['id' => null, 'name' => '', 'category_id' => request('cat') && request('cat') !== 'sin' ? (int) request('cat') : '', 'description' => '', 'price' => '', 'currency' => 'PEN', 'price_unit' => '',
                'availability' => '', 'active' => true, 'sort' => 0, 'specs' => [], 'tags' => [], 'files' => []];
        }
        $item = CatalogItem::with(['tags', 'files.tags'])->find($id);

        return $item ? [
            'id' => $item->id, 'name' => $item->name, 'category_id' => $item->category_id ?? '', 'description' => $item->description ?? '',
            'price' => $item->price ?? '', 'currency' => $item->currency, 'price_unit' => $item->price_unit ?? '',
            'availability' => $item->availability ?? '', 'active' => $item->active, 'sort' => $item->sort ?? 0,
            'specs' => collect((array) $item->specs)->map(fn ($v, $k) => ['k' => $k, 'v' => $v])->values(),
            'tags' => $item->tags->pluck('name'),
            'files' => $item->files->map(fn ($f) => $this->file($f)),
        ] : null;
    }

    public static function fileArray(CatalogFile $f): array
    {
        return [
            'id' => $f->id,
            'title' => $f->title,
            'name' => $f->original_name,
            'size' => Media::humanSize($f->size),
            'kind' => $f->kind(),
            'active' => $f->active,
            'url' => route('catalog.files.show', $f),
            'note' => Media::sendNote($f->mime, $f->size),
            'tags' => $f->tags->pluck('name'),
        ];
    }

    private function file(CatalogFile $f): array
    {
        return self::fileArray($f);
    }

    private function deleteItems($items): void
    {
        DB::transaction(function () use ($items) {
            foreach ($items as $item) {
                foreach ($item->files as $file) {
                    Storage::disk('local')->delete($file->path);
                }
                $item->delete();
            }
        });
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'price_unit' => ['nullable', 'string', 'max:100'],
            'availability' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'integer'],
            'active' => ['boolean'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:40'],
            'specs' => ['nullable', 'array'],
            'specs.*.k' => ['nullable', 'string', 'max:100'],
            'specs.*.v' => ['nullable', 'string', 'max:500'],
        ]);

        $specs = [];
        foreach ($data['specs'] ?? [] as $row) {
            $k = trim((string) ($row['k'] ?? ''));
            if ($k !== '') {
                $specs[$k] = trim((string) ($row['v'] ?? ''));
            }
        }

        unset($data['tags']);
        $data['category_id'] = $data['category_id'] ?? null;
        $data['specs'] = $specs;
        $data['active'] = $request->boolean('active');
        $data['sort'] = $data['sort'] ?? 0;

        return $data;
    }
}
