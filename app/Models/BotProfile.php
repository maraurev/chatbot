<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Configuración viva del bot que se asigna a una o varias líneas. */
class BotProfile extends Model
{
    protected $fillable = [
        'name', 'description', 'tone', 'welcome', 'instructions', 'fallback_message',
        'catalog_mode', 'catalog_categories', 'knowledge_mode', 'knowledge_ids', 'use_client_profile',
    ];

    protected $casts = [
        'catalog_categories' => 'array',
        'knowledge_ids' => 'array',
        'use_client_profile' => 'boolean',
    ];

    public const CATALOG_MODES = [
        'all' => 'Todo el catálogo',
        'categories' => 'Solo algunas categorías',
        'none' => 'No usa catálogo',
    ];

    public const KNOWLEDGE_MODES = [
        'all' => 'Toda la información',
        'selected' => 'Solo entradas seleccionadas',
        'none' => 'No usa información',
    ];

    public function fields(): HasMany
    {
        return $this->hasMany(ProfileField::class)->orderBy('sort')->orderBy('id');
    }

    public function activeFields()
    {
        return $this->fields()->where('active', true);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(WhatsAppLine::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** Ítems del catálogo que este perfil puede ofrecer. */
    public function catalogQuery()
    {
        $q = CatalogItem::query()->where('active', true);

        return match ($this->catalog_mode) {
            'none' => $q->whereRaw('1 = 0'),
            'categories' => $q->whereIn('category_id', Category::subtreeIds($this->categoryIds())),
            default => $q,
        };
    }

    /** Categorías elegidas (IDs); acepta nombres de versiones anteriores. */
    public function categoryIds(): array
    {
        return collect((array) $this->catalog_categories)
            ->map(fn ($c) => is_numeric($c) ? (int) $c : Category::findOrCreatePath((string) $c)?->id)
            ->filter()->values()->all();
    }

    public function knowledgeQuery()
    {
        $q = KnowledgeEntry::query()->where('active', true);

        return match ($this->knowledge_mode) {
            'none' => $q->whereRaw('1 = 0'),
            'selected' => $q->whereIn('id', (array) $this->knowledge_ids),
            default => $q,
        };
    }

    /**
     * Archivos que el bot de este perfil puede enviar: los generales de la empresa
     * y los de los ítems del catálogo que el perfil usa.
     */
    public function filesQuery()
    {
        $itemIds = $this->catalogQuery()->pluck('id');

        return CatalogFile::query()->with('item')->where('active', true)
            ->where(fn ($q) => $q->whereNull('catalog_item_id')->orWhereIn('catalog_item_id', $itemIds))
            ->orderBy('sort')->orderBy('id');
    }

    /** Perfil por defecto si una línea no tiene uno asignado. */
    public static function fallback(): ?self
    {
        return static::orderBy('id')->first();
    }
}
