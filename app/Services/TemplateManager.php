<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\KnowledgeEntry;
use App\Models\LeadField;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Guarda la configuración actual del bot como plantilla y la vuelve a aplicar.
 * No incluye datos de la empresa ni credenciales (API keys, tokens de WhatsApp).
 */
class TemplateManager
{
    /** Ajustes del bot que viajan en una plantilla. */
    public const SETTING_KEYS = ['company_business', 'bot_tone', 'bot_welcome', 'bot_instructions', 'bot_fallback_message'];

    private const FIELD_KEYS = ['key', 'label', 'type', 'ai_hint', 'required', 'active', 'sort'];
    private const ITEM_KEYS = ['name', 'category', 'description', 'price', 'currency', 'price_unit', 'specs', 'availability', 'active', 'sort'];
    private const KNOWLEDGE_KEYS = ['title', 'content', 'active', 'sort'];

    /** Foto de la configuración actual. */
    public function snapshot(bool $withCatalog): array
    {
        $settings = [];
        foreach (self::SETTING_KEYS as $k) {
            $settings[$k] = Setting::get($k);
        }

        return [
            'version' => 1,
            'settings' => $settings,
            'fields' => LeadField::orderBy('sort')->get()->map(fn ($f) => $f->only(self::FIELD_KEYS))->values()->all(),
            'items' => $withCatalog
                ? CatalogItem::orderBy('sort')->orderBy('name')->get()->map(fn ($i) => $i->only(self::ITEM_KEYS))->values()->all()
                : [],
            'knowledge' => $withCatalog
                ? KnowledgeEntry::orderBy('sort')->get()->map(fn ($k) => $k->only(self::KNOWLEDGE_KEYS))->values()->all()
                : [],
        ];
    }

    /**
     * Aplica una plantilla.
     * $catalogMode: none = no tocar catálogo/info · add = agregar · replace = borrar los actuales y poner los de la plantilla
     */
    public function apply(array $data, string $catalogMode = 'none'): void
    {
        $data = $this->sanitize($data);

        DB::transaction(function () use ($data, $catalogMode) {
            foreach ($data['settings'] as $k => $v) {
                Setting::set($k, $v);
            }

            LeadField::query()->delete();
            foreach ($data['fields'] as $i => $f) {
                LeadField::create($f + ['sort' => $i, 'active' => true, 'required' => false, 'type' => 'string']);
            }

            if ($catalogMode === 'replace') {
                CatalogItem::query()->delete();
                KnowledgeEntry::query()->delete();
            }
            if (in_array($catalogMode, ['add', 'replace'], true)) {
                foreach ($data['items'] as $i => $item) {
                    CatalogItem::create($item + ['sort' => $i, 'active' => true, 'currency' => 'PEN']);
                }
                foreach ($data['knowledge'] as $i => $k) {
                    KnowledgeEntry::create($k + ['sort' => $i, 'active' => true]);
                }
            }
        });
    }

    /** Limpia y valida la estructura (sirve también para archivos importados). */
    public function sanitize(array $data): array
    {
        $pick = fn (array $row, array $keys) => array_intersect_key($row, array_flip($keys));

        $settings = array_intersect_key((array) ($data['settings'] ?? []), array_flip(self::SETTING_KEYS));
        $settings = array_map(fn ($v) => is_scalar($v) || $v === null ? $v : null, $settings);

        $fields = collect($data['fields'] ?? [])
            ->filter(fn ($f) => is_array($f) && ! empty($f['key']) && ! empty($f['label']))
            ->map(function ($f) use ($pick) {
                $f = $pick($f, self::FIELD_KEYS);
                $f['key'] = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $f['key'])) ?: 'campo';
                if (! array_key_exists($f['type'] ?? '', LeadField::TYPES)) {
                    $f['type'] = 'string';
                }
                return $f;
            })
            ->unique('key')->values()->all();

        $items = collect($data['items'] ?? [])
            ->filter(fn ($i) => is_array($i) && ! empty($i['name']))
            ->map(fn ($i) => $pick($i, self::ITEM_KEYS))->values()->all();

        $knowledge = collect($data['knowledge'] ?? [])
            ->filter(fn ($k) => is_array($k) && ! empty($k['title']) && ! empty($k['content']))
            ->map(fn ($k) => $pick($k, self::KNOWLEDGE_KEYS))->values()->all();

        return ['version' => 1, 'settings' => $settings, 'fields' => $fields, 'items' => $items, 'knowledge' => $knowledge];
    }
}
