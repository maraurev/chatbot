<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use RuntimeException;

/** Crear, renombrar, mover y eliminar categorías del árbol del catálogo. */
class CategoryController extends Controller
{
    public function store(Request $request)
    {
        $data = $this->validated($request);
        Category::create($data);

        return back()->with('ok', 'Categoría creada.');
    }

    public function update(Request $request, Category $category)
    {
        $data = $this->validated($request);
        $newParent = $data['parent_id'] ? Category::find($data['parent_id']) : null;

        if ((int) $category->parent_id !== (int) ($newParent?->id)) {
            try {
                $category->moveTo($newParent);
            } catch (RuntimeException $e) {
                return back()->withErrors(['parent_id' => $e->getMessage()]);
            }
        }
        $category->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'sort' => $data['sort'] ?? $category->sort]);

        return back()->with('ok', 'Categoría actualizada.');
    }

    public function destroy(Category $category)
    {
        $name = $category->name;
        $category->deleteKeepingContent();

        return back()->with('ok', "Categoría «{$name}» eliminada. Sus subcategorías e ítems subieron un nivel.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:300'],
            'sort' => ['nullable', 'integer'],
        ]) + ['parent_id' => null];
    }
}
