<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/** Etiqueta para filtrar el catálogo y sus archivos (también la usa el bot al buscar). */
class Tag extends Model
{
    public const COLORS = ['slate', 'green', 'blue', 'amber', 'red', 'violet', 'pink', 'teal'];

    protected $fillable = ['name', 'color'];

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(CatalogItem::class);
    }

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(CatalogFile::class);
    }

    /** Devuelve los IDs de las etiquetas con esos nombres, creando las que no existan. */
    public static function idsFor(array|string|null $names): array
    {
        if (is_string($names)) {
            $names = explode(',', $names);
        }

        return collect($names ?? [])
            ->map(fn ($n) => Str::of((string) $n)->squish()->limit(40, '')->toString())
            ->filter()
            ->unique(fn ($n) => mb_strtolower($n))
            ->map(fn ($n) => (static::whereRaw('lower(name) = ?', [mb_strtolower($n)])->first() ?? static::create(['name' => $n]))->id)
            ->values()->all();
    }
}
