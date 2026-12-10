<?php

namespace App\Http\Controllers;

use App\Models\CatalogFile;
use App\Models\CatalogItem;
use Illuminate\Http\Request;

class CatalogItemController extends Controller
{
    public function index(Request $request)
    {
        $items = CatalogItem::with('tags')->withCount('files')->when($request->q, fn ($q, $t) => $q->where('search_text', 'like', '%' . CatalogItem::normalize($t) . '%'))
            ->orderBy('category')->orderBy('sort')->orderBy('name')->paginate(30)->withQueryString();

        return view('catalog.index', [
            'items' => $items,
            'generalFiles' => CatalogFile::whereNull('catalog_item_id')->orderBy('sort')->orderBy('id')->get(),
        ]);
    }

    public function create()
    {
        return view('catalog.form', ['item' => new CatalogItem(['currency' => 'PEN', 'active' => true])]);
    }

    public function store(Request $request)
    {
        $item = CatalogItem::create($this->validated($request));
        $item->syncTags($request->input('tags'));
        return redirect()->route('catalog.edit', $item)->with('ok', 'Ítem creado. Si quieres, adjúntale una ficha técnica, fotos o un itinerario abajo.');
    }

    public function edit(CatalogItem $item)
    {
        return view('catalog.form', compact('item'));
    }

    public function update(Request $request, CatalogItem $item)
    {
        $item->update($this->validated($request));
        $item->syncTags($request->input('tags'));
        return redirect()->route('catalog.index')->with('ok', 'Ítem actualizado.');
    }

    public function destroy(CatalogItem $item)
    {
        $item->delete();
        return back()->with('ok', 'Ítem eliminado.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'price_unit' => ['nullable', 'string', 'max:100'],
            'availability' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'integer'],
            'tags' => ['nullable', 'string', 'max:500'],
            'attr_keys' => ['nullable', 'array'],
            'attr_values' => ['nullable', 'array'],
        ]);

        $attributes = [];
        foreach ($data['attr_keys'] ?? [] as $i => $k) {
            $k = trim((string) $k);
            if ($k !== '') {
                $attributes[$k] = trim((string) ($data['attr_values'][$i] ?? ''));
            }
        }

        unset($data['attr_keys'], $data['attr_values'], $data['tags']);
        $data['specs'] = $attributes;
        $data['active'] = $request->boolean('active');
        $data['sort'] = $data['sort'] ?? 0;

        return $data;
    }
}
