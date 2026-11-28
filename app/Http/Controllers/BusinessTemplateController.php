<?php

namespace App\Http\Controllers;

use App\Models\BotProfile;
use App\Models\BusinessTemplate;
use App\Services\TemplateManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Mis plantillas: copias guardadas de perfiles, para crear perfiles nuevos o llevarlas a otra instalación. */
class BusinessTemplateController extends Controller
{
    public function __construct(private TemplateManager $manager) {}

    private function done(string $message, string $type = 'ok')
    {
        return redirect()->route('profiles.index')->with($type, $message);
    }

    /** Guarda un perfil como plantilla. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'bot_profile_id' => ['required', 'exists:bot_profiles,id'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $profile = BotProfile::findOrFail($data['bot_profile_id']);
        BusinessTemplate::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'data' => $this->manager->snapshot($profile, $request->boolean('include_catalog')),
            'created_by' => $request->user()->id,
        ]);

        return $this->done("Plantilla «{$data['name']}» guardada.");
    }

    /** Renombrar o actualizar su contenido con un perfil. */
    public function update(Request $request, BusinessTemplate $template)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'bot_profile_id' => ['nullable', 'exists:bot_profiles,id'],
        ]);

        $refresh = $request->boolean('refresh') && ! empty($data['bot_profile_id']);
        if ($refresh) {
            $data['data'] = $this->manager->snapshot(BotProfile::findOrFail($data['bot_profile_id']), $request->boolean('include_catalog'));
        }
        unset($data['bot_profile_id']);
        $template->update($data);

        return $this->done($refresh ? "Plantilla «{$template->name}» actualizada." : 'Plantilla actualizada.');
    }

    public function destroy(BusinessTemplate $template)
    {
        $template->delete();

        return $this->done('Plantilla eliminada.');
    }

    /** Descarga la plantilla como .json (respaldo o para llevarla a otra instalación). */
    public function export(BusinessTemplate $template)
    {
        $payload = [
            'name' => $template->name,
            'description' => $template->description,
            'exported_at' => now()->toIso8601String(),
        ] + $this->manager->sanitize($template->data);

        return response()->streamDownload(
            fn () => print(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'plantilla-' . Str::slug($template->name) . '.json',
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:2048']]);

        $json = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);
        if (! is_array($json) || empty($json['fields'])) {
            return $this->done('El archivo no es una plantilla válida (debe ser un .json exportado desde este sistema).', 'error');
        }

        $name = trim((string) ($json['name'] ?? '')) ?: 'Plantilla importada';
        BusinessTemplate::create([
            'name' => mb_substr($name, 0, 120),
            'description' => mb_substr((string) ($json['description'] ?? ''), 0, 500) ?: null,
            'data' => $this->manager->sanitize($json),
            'created_by' => $request->user()->id,
        ]);

        return $this->done("Plantilla «{$name}» importada.");
    }
}
