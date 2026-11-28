<?php

namespace App\Http\Controllers;

use App\Models\BusinessTemplate;
use App\Services\TemplateManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BusinessTemplateController extends Controller
{
    public function __construct(private TemplateManager $manager) {}

    private function back(string $message, string $type = 'ok')
    {
        return redirect()->route('settings.index', ['tab' => 'plantillas'])->with($type, $message);
    }

    /** Guarda la configuración actual como una plantilla nueva. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        BusinessTemplate::create($data + [
            'data' => $this->manager->snapshot($request->boolean('include_catalog')),
            'created_by' => $request->user()->id,
        ]);

        return $this->back("Plantilla «{$data['name']}» guardada.");
    }

    /** Renombrar / cambiar descripción y, opcionalmente, actualizar con la configuración actual. */
    public function update(Request $request, BusinessTemplate $template)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->boolean('refresh')) {
            $data['data'] = $this->manager->snapshot($request->boolean('include_catalog'));
        }
        $template->update($data);

        return $this->back($request->boolean('refresh')
            ? "Plantilla «{$template->name}» actualizada con la configuración actual."
            : 'Plantilla actualizada.');
    }

    public function destroy(BusinessTemplate $template)
    {
        $template->delete();

        return $this->back('Plantilla eliminada.');
    }

    public function apply(Request $request, BusinessTemplate $template)
    {
        $data = $request->validate([
            'catalog_mode' => ['required', Rule::in(['none', 'add', 'replace'])],
        ]);

        $this->manager->apply($template->data, $data['catalog_mode']);

        return $this->back("Plantilla «{$template->name}» aplicada. Revisa los campos del lead y las instrucciones del bot.");
    }

    /** Descarga la plantilla como .json (para respaldo o para llevarla a otra instalación). */
    public function export(BusinessTemplate $template)
    {
        $payload = [
            'name' => $template->name,
            'description' => $template->description,
            'exported_at' => now()->toIso8601String(),
        ] + $template->data;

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
            return $this->back('El archivo no es una plantilla válida (debe ser un .json exportado desde este sistema).', 'error');
        }

        $name = trim((string) ($json['name'] ?? '')) ?: 'Plantilla importada';
        BusinessTemplate::create([
            'name' => mb_substr($name, 0, 120),
            'description' => mb_substr((string) ($json['description'] ?? ''), 0, 500) ?: null,
            'data' => $this->manager->sanitize($json),
            'created_by' => $request->user()->id,
        ]);

        return $this->back("Plantilla «{$name}» importada.");
    }
}
