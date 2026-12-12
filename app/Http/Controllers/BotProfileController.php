<?php

namespace App\Http\Controllers;

use App\Models\BotProfile;
use App\Models\BusinessTemplate;
use App\Models\CatalogItem;
use App\Models\KnowledgeEntry;
use App\Models\ProfileField;
use App\Services\BusinessPresets;
use App\Services\Reassignment;
use App\Services\TemplateManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Perfiles de bot: la configuración viva que usa cada línea. */
class BotProfileController extends Controller
{
    public function __construct(private TemplateManager $templates) {}

    public function index()
    {
        return Inertia::render('Profiles/Index', [
            'profiles' => BotProfile::withCount(['lines', 'leads', 'fields'])->with('lines')->orderBy('name')->get()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'description' => $p->description,
                'lines' => $p->lines->pluck('name'), 'linesCount' => $p->lines_count, 'leads' => $p->leads_count, 'fields' => $p->fields_count,
                'catalog' => BotProfile::CATALOG_MODES[$p->catalog_mode] ?? $p->catalog_mode,
            ]),
            'sources' => $this->sources(),
            'templates' => BusinessTemplate::with('author')->latest()->get()->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'description' => $t->description, 'fields' => $t->fieldLabels(),
                'hasCatalog' => $t->hasCatalog(), 'items' => $t->itemsCount(), 'knowledge' => $t->knowledgeCount(),
                'updated' => $t->updated_at->format('d/m/Y H:i'), 'author' => $t->author?->name,
            ]),
        ]);
    }

    /** Crear un perfil: en blanco, desde una plantilla base o desde una de mis plantillas. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'source' => ['required', 'string'],
            'catalog_mode' => ['nullable', Rule::in(['none', 'add', 'replace'])],
        ]);

        $catalogMode = $data['catalog_mode'] ?? 'none';
        $source = $data['source'];

        if ($source === 'blank') {
            $profile = BotProfile::create(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        } elseif (str_starts_with($source, 'base:') && ($tpl = BusinessPresets::data(substr($source, 5)))) {
            $profile = $this->templates->createProfile($tpl, $data['name'], $catalogMode, $data['description'] ?? null);
        } elseif (str_starts_with($source, 'tpl:') && ($tpl = BusinessTemplate::find((int) substr($source, 4)))) {
            $profile = $this->templates->createProfile($tpl->data, $data['name'], $catalogMode, $data['description'] ?? null);
        } else {
            return back()->with('error', 'Elige una plantilla válida.');
        }

        return redirect()->route('profiles.edit', $profile)->with('ok', "Perfil «{$profile->name}» creado. Revísalo y asígnalo a una línea.");
    }

    public function edit(BotProfile $profile)
    {
        $profile->load('fields', 'lines');

        return Inertia::render('Profiles/Edit', [
            'profile' => $profile->only('id', 'name', 'description', 'tone', 'welcome', 'instructions', 'fallback_message', 'catalog_mode', 'knowledge_mode', 'use_client_profile')
                + ['catalog_categories' => $profile->categoryIds(), 'knowledge_ids' => array_map('intval', (array) $profile->knowledge_ids),
                   'lines' => $profile->lines->pluck('name')],
            'fields' => $profile->fields->map->only('id', 'key', 'label', 'type', 'ai_hint', 'required', 'active', 'sort')->values(),
            'categoryTree' => \App\Models\Category::tree(CatalogItem::where('active', true)),
            'knowledge' => KnowledgeEntry::orderBy('sort')->orderBy('title')->get(['id', 'title']),
            'sources' => $this->sources(),
            'catalogModes' => BotProfile::CATALOG_MODES,
            'knowledgeModes' => BotProfile::KNOWLEDGE_MODES,
            'fieldTypes' => ProfileField::TYPES,
        ]);
    }

    public function update(Request $request, BotProfile $profile)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'tone' => ['nullable', 'string', 'max:255'],
            'welcome' => ['nullable', 'string', 'max:1000'],
            'instructions' => ['nullable', 'string'],
            'fallback_message' => ['nullable', 'string', 'max:500'],
            'catalog_mode' => ['required', Rule::in(array_keys(BotProfile::CATALOG_MODES))],
            'catalog_categories' => ['nullable', 'array'],
            'catalog_categories.*' => ['integer', 'exists:categories,id'],
            'knowledge_mode' => ['required', Rule::in(array_keys(BotProfile::KNOWLEDGE_MODES))],
            'knowledge_ids' => ['nullable', 'array'],
            'knowledge_ids.*' => ['integer'],
        ]);
        $data['use_client_profile'] = $request->boolean('use_client_profile');

        $data['catalog_categories'] = array_map('intval', array_values($data['catalog_categories'] ?? []));
        $data['knowledge_ids'] = array_map('intval', $data['knowledge_ids'] ?? []);
        $profile->update($data);

        return back()->with('ok', 'Perfil guardado.');
    }

    /** Elimina el perfil: sus líneas y leads pasan al perfil que elija el admin. */
    public function destroy(Request $request, BotProfile $profile, Reassignment $reassign)
    {
        if (BotProfile::count() <= 1) {
            return back()->with('error', 'Es el único perfil. Crea otro antes de eliminarlo.');
        }

        $data = $request->validate([
            'target_id' => ['required', 'integer', 'exists:bot_profiles,id', Rule::notIn([$profile->id])],
        ], [
            'target_id.required' => 'Elige a qué perfil pasan sus líneas y leads.',
            'target_id.not_in' => 'Elige otro perfil como destino.',
        ]);
        $target = BotProfile::findOrFail($data['target_id']);
        $moved = $reassign->deleteProfile($profile, $target);

        return redirect()->route('profiles.index')
            ->with('ok', "Perfil «{$profile->name}» eliminado. {$moved['lines']} líneas y {$moved['leads']} leads pasaron a «{$target->name}».");
    }

    /** Plantillas base y mías, para los selects. */
    private function sources(): array
    {
        return [
            'base' => collect(BusinessPresets::all())->map(fn ($p, $k) => ['value' => "base:{$k}", 'label' => $p['label']])->values(),
            'mine' => BusinessTemplate::latest()->get()->map(fn ($t) => ['value' => "tpl:{$t->id}", 'label' => $t->name])->values(),
        ];
    }

    public function duplicate(BotProfile $profile)
    {
        $copy = $this->templates->createProfile($this->templates->snapshot($profile, false), 'Copia de ' . $profile->name, 'none', $profile->description);
        $copy->update(['catalog_categories' => $profile->catalog_categories, 'knowledge_ids' => $profile->knowledge_ids, 'knowledge_mode' => $profile->knowledge_mode]);

        return redirect()->route('profiles.edit', $copy)->with('ok', 'Perfil duplicado.');
    }

    /** Sobrescribe este perfil con una plantilla (mantiene sus líneas y leads). */
    public function applyTemplate(Request $request, BotProfile $profile)
    {
        $data = $request->validate([
            'source' => ['required', 'string'],
            'catalog_mode' => ['required', Rule::in(['none', 'add', 'replace'])],
        ]);

        $source = $data['source'];
        $tpl = match (true) {
            str_starts_with($source, 'base:') => BusinessPresets::data(substr($source, 5)),
            str_starts_with($source, 'tpl:') => BusinessTemplate::find((int) substr($source, 4))?->data,
            default => null,
        };
        if (! $tpl) {
            return back()->with('error', 'Elige una plantilla válida.');
        }

        $this->templates->applyToProfile($profile, $tpl, $data['catalog_mode']);

        return back()->with('ok', 'Plantilla aplicada a este perfil.');
    }

    // ---------------------------------------------------------------- campos del lead del perfil

    public function storeField(Request $request, BotProfile $profile)
    {
        $data = $this->validatedField($request);
        $base = Str::slug($data['label'], '_') ?: 'campo';
        $key = $base;
        $i = 2;
        while ($profile->fields()->where('key', $key)->exists() || in_array($key, ProfileField::RESERVED, true)) {
            $key = $base . '_' . $i++;
        }
        $profile->fields()->create($data + ['key' => $key]);

        return back()->with('ok', 'Campo agregado.');
    }

    public function updateField(Request $request, BotProfile $profile, ProfileField $field)
    {
        abort_unless((int) $field->bot_profile_id === (int) $profile->id, 404);
        $field->update($this->validatedField($request));

        return back()->with('ok', 'Campo actualizado.');
    }

    public function destroyField(BotProfile $profile, ProfileField $field)
    {
        abort_unless((int) $field->bot_profile_id === (int) $profile->id, 404);
        $field->delete();

        return back()->with('ok', 'Campo eliminado. Los datos ya guardados en los leads se conservan.');
    }

    private function validatedField(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(ProfileField::TYPES))],
            'ai_hint' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'integer'],
        ]);
        $data['required'] = $request->boolean('required');
        $data['active'] = $request->boolean('active');
        $data['sort'] = $data['sort'] ?? 0;

        return $data;
    }
}
