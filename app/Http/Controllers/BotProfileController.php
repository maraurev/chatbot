<?php

namespace App\Http\Controllers;

use App\Models\BotProfile;
use App\Models\BusinessTemplate;
use App\Models\CatalogItem;
use App\Models\KnowledgeEntry;
use App\Models\ProfileField;
use App\Services\BusinessPresets;
use App\Services\TemplateManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Perfiles de bot: la configuración viva que usa cada línea. */
class BotProfileController extends Controller
{
    public function __construct(private TemplateManager $templates) {}

    public function index()
    {
        return view('profiles.index', [
            'profiles' => BotProfile::withCount(['lines', 'leads', 'fields'])->with('lines')->orderBy('name')->get(),
            'presets' => BusinessPresets::all(),
            'myTemplates' => BusinessTemplate::with('author')->latest()->get(),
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
            return back()->withInput()->with('error', 'Elige una plantilla válida.');
        }

        return redirect()->route('profiles.edit', $profile)->with('ok', "Perfil «{$profile->name}» creado. Revísalo y asígnalo a una línea.");
    }

    public function edit(BotProfile $profile)
    {
        return view('profiles.form', [
            'profile' => $profile->load('fields', 'lines'),
            'categories' => CatalogItem::whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
            'knowledge' => KnowledgeEntry::orderBy('sort')->orderBy('title')->get(),
            'myTemplates' => BusinessTemplate::latest()->get(),
            'presets' => BusinessPresets::all(),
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
            'catalog_categories.*' => ['string'],
            'knowledge_mode' => ['required', Rule::in(array_keys(BotProfile::KNOWLEDGE_MODES))],
            'knowledge_ids' => ['nullable', 'array'],
            'knowledge_ids.*' => ['integer'],
        ]);

        $data['catalog_categories'] = array_values($data['catalog_categories'] ?? []);
        $data['knowledge_ids'] = array_map('intval', $data['knowledge_ids'] ?? []);
        $profile->update($data);

        return back()->with('ok', 'Perfil guardado.');
    }

    public function destroy(BotProfile $profile)
    {
        if ($profile->lines()->exists()) {
            return back()->with('error', 'Este perfil está asignado a una o más líneas. Asígnales otro perfil antes de eliminarlo.');
        }

        $profile->delete();

        return redirect()->route('profiles.index')->with('ok', 'Perfil eliminado. Sus leads se conservan (aparecen en la pestaña "Todos").');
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
