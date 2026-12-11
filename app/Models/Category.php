<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Categoría del catálogo, dentro de un árbol sin límite de niveles. */
class Category extends Model
{
    public const SEPARATOR = ' > ';

    protected $fillable = ['parent_id', 'name', 'description', 'sort'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort')->orderBy('name');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CatalogItem::class);
    }

    /** IDs de la ruta, de la raíz hasta esta categoría. */
    public function pathIds(): array
    {
        return array_map('intval', array_values(array_filter(explode('/', (string) $this->path))));
    }

    /** "Maquinaria > Excavadoras > De orugas" */
    public function fullName(): string
    {
        $ids = $this->pathIds();
        if (count($ids) <= 1) {
            return $this->name;
        }
        $names = static::whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)->map(fn ($id) => $names[$id] ?? '?')->implode(self::SEPARATOR);
    }

    /** Esta categoría y todas las que cuelgan de ella. */
    public function scopeSubtreeOf(Builder $q, Category|int $category): Builder
    {
        $path = $category instanceof Category ? $category->path : static::whereKey($category)->value('path');

        return $q->where('path', 'like', ($path ?? '/-1/') . '%');
    }

    public static function subtreeIds(array $ids): array
    {
        $ids = array_filter(array_map('intval', $ids));
        if (! $ids) {
            return [];
        }
        $paths = static::whereIn('id', $ids)->pluck('path');

        return static::where(function ($q) use ($paths) {
            foreach ($paths as $p) {
                $q->orWhere('path', 'like', $p . '%');
            }
        })->pluck('id')->all();
    }

    /** Busca (o crea) la categoría de una ruta en texto: "Maquinaria > Excavadoras". */
    public static function findOrCreatePath(?string $label): ?Category
    {
        $parent = null;
        foreach (array_filter(array_map('trim', explode('>', (string) $label))) as $name) {
            $parent = static::where('parent_id', $parent?->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
                ?? static::create(['parent_id' => $parent?->id, 'name' => $name]);
        }

        return $parent;
    }

    /** Mueve la categoría (y su rama) debajo de otra, o a la raíz. */
    public function moveTo(?Category $parent): void
    {
        if ($parent && ($parent->is($this) || str_starts_with($parent->path, $this->path))) {
            throw new RuntimeException('No puedes mover una categoría dentro de sí misma o de una de sus subcategorías.');
        }
        DB::transaction(function () use ($parent) {
            $oldPath = $this->path;
            $newPath = ($parent?->path ?? '/') . $this->id . '/';
            $delta = ($parent ? $parent->depth + 1 : 0) - $this->depth;
            $this->forceFill(['parent_id' => $parent?->id, 'path' => $newPath, 'depth' => $this->depth + $delta])->saveQuietly();
            static::where('path', 'like', $oldPath . '%')->where('id', '!=', $this->id)->get()->each(function (Category $c) use ($oldPath, $newPath, $delta) {
                $c->forceFill(['path' => $newPath . substr($c->path, strlen($oldPath)), 'depth' => $c->depth + $delta])->saveQuietly();
            });
            static::refreshItemLabels([$this->id]);
        });
    }

    /** Elimina la categoría: sus subcategorías e ítems suben a la categoría de arriba. */
    public function deleteKeepingContent(): void
    {
        DB::transaction(function () {
            $parent = $this->parent;
            foreach ($this->children()->get() as $child) {
                $child->moveTo($parent);
            }
            CatalogItem::where('category_id', $this->id)->get()->each(fn ($i) => $i->update(['category_id' => $parent?->id]));
            $this->delete();
        });
    }

    /** Vuelve a escribir la ruta en texto de los ítems de estas ramas (tras renombrar o mover). */
    public static function refreshItemLabels(array $rootIds): void
    {
        $ids = static::subtreeIds($rootIds);
        $labels = static::whereIn('id', $ids)->get()->mapWithKeys(fn ($c) => [$c->id => $c->fullName()]);
        CatalogItem::whereIn('category_id', $ids)->get()->each(function (CatalogItem $i) use ($labels) {
            $i->forceFill(['category' => $labels[$i->category_id] ?? null])->saveQuietly();
            $i->refreshSearchText();
        });
    }

    /**
     * Árbol completo con conteos: [{id, name, path, depth, count (en toda la rama), direct, children: [...]}].
     * $itemQuery limita qué ítems cuentan (ej. solo activos, o los de un perfil).
     */
    public static function tree(?Builder $itemQuery = null): array
    {
        $all = static::orderBy('depth')->orderBy('sort')->orderBy('name')->get();
        $direct = ($itemQuery ?? CatalogItem::query())->whereNotNull('category_id')
            ->selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');

        $nodes = $all->mapWithKeys(fn ($c) => [$c->id => [
            'id' => $c->id, 'name' => $c->name, 'description' => $c->description, 'parent_id' => $c->parent_id,
            'depth' => $c->depth, 'direct' => (int) ($direct[$c->id] ?? 0), 'count' => 0, 'children' => [],
        ]])->all();

        // Conteo de toda la rama: se suma de las hojas hacia la raíz
        foreach ($all->sortByDesc('depth') as $c) {
            $nodes[$c->id]['count'] += $nodes[$c->id]['direct'];
            if ($c->parent_id && isset($nodes[$c->parent_id])) {
                $nodes[$c->parent_id]['count'] += $nodes[$c->id]['count'];
            }
        }
        $build = function ($parentId) use (&$build, $nodes): array {
            return collect($nodes)->where('parent_id', $parentId)->values()
                ->map(fn ($n) => array_merge($n, ['children' => $build($n['id'])]))->all();
        };

        return $build(null);
    }

    protected static function booted(): void
    {
        static::created(function (Category $c) {
            $parent = $c->parent_id ? static::find($c->parent_id) : null;
            $c->forceFill(['path' => ($parent?->path ?? '/') . $c->id . '/', 'depth' => $parent ? $parent->depth + 1 : 0])->saveQuietly();
        });
        static::updated(function (Category $c) {
            if ($c->wasChanged('name')) {
                static::refreshItemLabels([$c->id]);
            }
        });
    }
}
