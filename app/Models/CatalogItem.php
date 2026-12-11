<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CatalogItem extends Model
{
    protected $fillable = [
        'name', 'category', 'category_id', 'description', 'price', 'currency', 'price_unit',
        'specs', 'availability', 'active', 'sort',
    ];

    protected $casts = [
        'specs' => 'array',
        'active' => 'boolean',
        'price' => 'decimal:2',
    ];

    public function files(): HasMany
    {
        return $this->hasMany(CatalogFile::class)->orderBy('sort')->orderBy('id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    /** Pasa un texto a minúsculas y sin tildes, para comparar ("Excavadóra" = "excavadora"). */
    public static function normalize(?string $text): string
    {
        return Str::of(Str::ascii((string) $text))->lower()->squish()->toString();
    }

    /** Asigna etiquetas por nombre y actualiza el texto de búsqueda. */
    public function syncTags(array|string|null $names): void
    {
        $this->tags()->sync(Tag::idsFor($names));
        $this->unsetRelation('tags');
        $this->refreshSearchText();
    }

    public function refreshSearchText(): void
    {
        $specs = (array) $this->specs;
        $text = implode(' ', [
            $this->name, $this->category, $this->tags()->pluck('name')->implode(' '),
            implode(' ', array_keys($specs)), implode(' ', $specs), $this->description,
        ]);
        $this->forceFill(['search_text' => static::normalize($text)])->saveQuietly();
    }

    public function categoryNode(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    protected static function booted(): void
    {
        // category_id manda; "category" guarda la ruta en texto. Si solo llega el texto
        // (plantillas, importaciones, datos de ejemplo), se busca o crea la categoría en el árbol.
        static::saving(function (CatalogItem $item) {
            if ($item->isDirty('category_id')) {
                $item->category = $item->category_id ? Category::find($item->category_id)?->fullName() : null;
            } elseif ($item->isDirty('category')) {
                $node = trim((string) $item->category) !== '' ? Category::findOrCreatePath($item->category) : null;
                $item->category_id = $node?->id;
                $item->category = $node?->fullName();
            }
        });
        static::saved(function (CatalogItem $item) {
            if ($item->wasChanged(['name', 'category', 'description', 'specs']) || $item->wasRecentlyCreated) {
                $item->refreshSearchText();
            }
        });
    }

    /** Línea corta para resultados de búsqueda: sin descripción ni características (ahorra tokens). */
    public function toPromptShort(): string
    {
        $line = "- [ID {$this->id}] {$this->name}";
        if ($this->category) {
            $line .= " ({$this->category})";
        }
        $line .= ' | ' . $this->priceText();
        if ($this->availability) {
            $line .= " | {$this->availability}";
        }
        if ($this->description) {
            $line .= ' | ' . Str::limit(Str::squish($this->description), 90);
        }
        return $line;
    }

    public function priceText(): string
    {
        if ($this->price === null) {
            return 'Precio: a consultar';
        }
        return "Precio: {$this->currency} " . number_format((float) $this->price, 2) . ($this->price_unit ? " {$this->price_unit}" : '');
    }

    /** Texto compacto que se entrega a la IA. */
    public function toPromptLine(): string
    {
        $line = "- [ID {$this->id}] {$this->name}";
        if ($this->category) {
            $line .= " ({$this->category})";
        }
        $line .= ' | ' . $this->priceText();
        if ($this->availability) {
            $line .= " | Disponibilidad: {$this->availability}";
        }
        if ($this->description) {
            $line .= "\n  {$this->description}";
        }
        foreach ((array) $this->specs as $k => $v) {
            if ($v !== null && $v !== '') {
                $line .= "\n  · {$k}: {$v}";
            }
        }
        return $line;
    }
}
