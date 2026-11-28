<?php

namespace App\Services;

use App\Models\BotProfile;
use App\Models\CatalogItem;
use App\Models\KnowledgeEntry;
use App\Models\ProfileField;
use Illuminate\Support\Facades\DB;

/**
 * Plantillas = "fotos" de un perfil de bot que sirven como punto de partida.
 * - snapshot(): guarda un perfil como plantilla.
 * - createProfile() / applyToProfile(): crea un perfil nuevo o sobrescribe uno existente desde una plantilla.
 * No incluye datos de la empresa ni credenciales.
 */
class TemplateManager
{
    private const PROFILE_KEYS = ['tone', 'welcome', 'instructions', 'fallback_message', 'catalog_mode', 'catalog_categories', 'knowledge_mode'];
    private const FIELD_KEYS = ['key', 'label', 'type', 'ai_hint', 'required', 'active', 'sort'];
    private const ITEM_KEYS = ['name', 'category', 'description', 'price', 'currency', 'price_unit', 'specs', 'availability', 'active', 'sort'];
    private const KNOWLEDGE_KEYS = ['title', 'content', 'active', 'sort'];

    /** Plantillas guardadas antes de los perfiles (v1) usaban estas claves. */
    private const V1_SETTINGS_MAP = [
        'bot_tone' => 'tone',
        'bot_welcome' => 'welcome',
        'bot_instructions' => 'instructions',
        'bot_fallback_message' => 'fallback_message',
    ];

    public function snapshot(BotProfile $profile, bool $withCatalog): array
    {
        return [
            'version' => 2,
            'profile' => collect($profile->only(self::PROFILE_KEYS))->all(),
            'fields' => $profile->fields()->get()->map(fn ($f) => $f->only(self::FIELD_KEYS))->values()->all(),
            'items' => $withCatalog
                ? $profile->catalogQuery()->orderBy('sort')->orderBy('name')->get()->map(fn ($i) => $i->only(self::ITEM_KEYS))->values()->all()
                : [],
            'knowledge' => $withCatalog
                ? $profile->knowledgeQuery()->orderBy('sort')->get()->map(fn ($k) => $k->only(self::KNOWLEDGE_KEYS))->values()->all()
                : [],
        ];
    }

    /**
     * Crea un perfil nuevo desde una plantilla.
     * $catalogMode: none = no tocar catálogo/info · add = agregar los de la plantilla · replace = borrar los actuales y poner los de la plantilla
     */
    public function createProfile(array $data, string $name, string $catalogMode = 'none', ?string $description = null): BotProfile
    {
        return DB::transaction(function () use ($data, $name, $catalogMode, $description) {
            $profile = BotProfile::create(['name' => $name, 'description' => $description]);
            $this->fill($profile, $data, $catalogMode);
            return $profile;
        });
    }

    /** Sobrescribe la configuración y los campos de un perfil existente (sus líneas y leads se mantienen). */
    public function applyToProfile(BotProfile $profile, array $data, string $catalogMode = 'none'): void
    {
        DB::transaction(fn () => $this->fill($profile, $data, $catalogMode));
    }

    private function fill(BotProfile $profile, array $data, string $catalogMode): void
    {
        $data = $this->sanitize($data);

        $profile->fill($data['profile']);
        $profile->save();

        $profile->fields()->delete();
        foreach ($data['fields'] as $i => $f) {
            $profile->fields()->create($f + ['sort' => $i, 'active' => true, 'required' => false, 'type' => 'string']);
        }

        if ($catalogMode === 'replace') {
            CatalogItem::query()->delete();
            KnowledgeEntry::query()->delete();
        }

        $newKnowledgeIds = [];
        if (in_array($catalogMode, ['add', 'replace'], true)) {
            foreach ($data['items'] as $i => $item) {
                CatalogItem::create($item + ['sort' => $i, 'active' => true, 'currency' => 'PEN']);
            }
            foreach ($data['knowledge'] as $i => $k) {
                $newKnowledgeIds[] = KnowledgeEntry::create($k + ['sort' => $i, 'active' => true])->id;
            }
        }

        // Las entradas "seleccionadas" no se pueden llevar entre instalaciones por ID:
        // si se importó la información, se seleccionan esas; si no, el perfil usa toda la información.
        if ($profile->knowledge_mode === 'selected') {
            $profile->knowledge_ids = $newKnowledgeIds;
            if (! $newKnowledgeIds) {
                $profile->knowledge_mode = 'all';
            }
            $profile->save();
        }
    }

    /** Limpia y valida la estructura (sirve también para archivos importados y plantillas v1). */
    public function sanitize(array $data): array
    {
        $pick = fn (array $row, array $keys) => array_intersect_key($row, array_flip($keys));

        $profile = array_intersect_key((array) ($data['profile'] ?? []), array_flip(self::PROFILE_KEYS));
        foreach (self::V1_SETTINGS_MAP as $old => $new) {
            if (! array_key_exists($new, $profile) && isset($data['settings'][$old])) {
                $profile[$new] = $data['settings'][$old];
            }
        }
        foreach (['tone', 'welcome', 'instructions', 'fallback_message'] as $k) {
            if (isset($profile[$k]) && ! is_scalar($profile[$k])) {
                $profile[$k] = null;
            }
        }
        if (! array_key_exists($profile['catalog_mode'] ?? '', BotProfile::CATALOG_MODES)) {
            $profile['catalog_mode'] = 'all';
        }
        if (! array_key_exists($profile['knowledge_mode'] ?? '', BotProfile::KNOWLEDGE_MODES)) {
            $profile['knowledge_mode'] = 'all';
        }
        $profile['catalog_categories'] = array_values(array_filter((array) ($profile['catalog_categories'] ?? []), 'is_string'));

        $fields = collect($data['fields'] ?? [])
            ->filter(fn ($f) => is_array($f) && ! empty($f['key']) && ! empty($f['label']))
            ->map(function ($f) use ($pick) {
                $f = $pick($f, self::FIELD_KEYS);
                $f['key'] = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $f['key'])) ?: 'campo';
                if (in_array($f['key'], ProfileField::RESERVED, true)) {
                    $f['key'] .= '_dato';
                }
                if (! array_key_exists($f['type'] ?? '', ProfileField::TYPES)) {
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

        return ['version' => 2, 'profile' => $profile, 'fields' => $fields, 'items' => $items, 'knowledge' => $knowledge];
    }
}
