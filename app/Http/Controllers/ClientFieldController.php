<?php

namespace App\Http\Controllers;

use App\Models\ClientField;
use App\Models\ContactMembership;
use App\Models\ContactType;
use App\Services\ClientProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Columnas de cada pestaña (Contactos › Columnas). Solo administradores. */
class ClientFieldController extends Controller
{
    public function store(Request $request, ClientProfile $profile)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $type = $request->filled('type_id') ? ContactType::findOrFail($request->input('type_id')) : ContactType::clients();
        $data = $this->validated($request, null, $type->id);

        $base = Str::slug($data['label'], '_') ?: 'campo';
        $key = $base;
        for ($i = 2; ClientField::where('contact_type_id', $type->id)->where('key', $key)->exists(); $i++) {
            $key = "{$base}_{$i}";
        }
        ClientField::create($data + ['key' => $key, 'contact_type_id' => $type->id, 'sort' => (int) ClientField::where('contact_type_id', $type->id)->max('sort') + 1]);

        // Buscar el dato nuevo en los contactos de esta pestaña (sin IA)
        $found = 0;
        ContactMembership::where('contact_type_id', $type->id)->with('contact')->chunkById(100, function ($members) use ($profile, &$found) {
            foreach ($members as $m) {
                $found += $profile->autofill($m);
            }
        });

        return back()->with('ok', "Columna «{$data['label']}» creada en {$type->name}." . ($found ? " Se encontró el dato en {$found} " . ($found === 1 ? 'contacto' : 'contactos') . '.' : ''));
    }

    public function update(Request $request, ClientField $field)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $field->update($this->validated($request, $field));

        return back()->with('ok', 'Columna actualizada.');
    }

    /** Subir o bajar una columna. */
    public function move(Request $request, ClientField $field)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $ordered = ClientField::ordered($field->contact_type_id)->values();
        $i = $ordered->search(fn ($f) => $f->id === $field->id);
        $j = $request->input('dir') === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $ordered->count()) {
            $ordered->splice($j, 0, $ordered->splice($i, 1)->all());
        }
        $ordered->values()->each(fn ($f, $n) => $f->update(['sort' => $n + 1]));

        return back();
    }

    public function destroy(Request $request, ClientField $field)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $key = $field->key;
        $field->delete();
        // Borra también ese dato de las fichas de esa pestaña (si se crea otra columna igual, empieza vacía)
        ContactMembership::where('contact_type_id', $field->contact_type_id)->whereNotNull('data')->chunkById(200, function ($members) use ($key) {
            foreach ($members as $m) {
                $data = (array) $m->data;
                if (array_key_exists($key, $data)) {
                    unset($data[$key]);
                    $m->update(['data' => $data ?: null]);
                }
            }
        });

        return back()->with('ok', "Columna «{$field->label}» eliminada.");
    }

    private function validated(Request $request, ?ClientField $field = null, ?int $typeId = null): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(array_keys(ClientField::TYPES))],
            'options' => ['nullable', 'array', 'required_if:type,select'],
            'options.*' => ['string', 'max:80'],
            'visible_to_bot' => ['boolean'],
        ], [
            'label.required' => 'Ponle un nombre a la columna.',
            'options.required_if' => 'Escribe al menos una opción.',
        ]);
        $taken = ClientField::where('contact_type_id', $typeId)->when($field, fn ($q) => $q->whereKeyNot($field->id))->get(['label'])
            ->contains(fn ($f) => mb_strtolower(trim($f->label)) === mb_strtolower(trim($data['label'])));
        if ($taken) {
            throw \Illuminate\Validation\ValidationException::withMessages(['label' => 'Ya existe una columna con ese nombre en esta pestaña.']);
        }
        $data['options'] = $data['type'] === 'select' ? array_values(array_unique(array_filter(array_map('trim', $data['options'] ?? [])))) : null;
        $data['visible_to_bot'] = $request->boolean('visible_to_bot', true);

        return $data;
    }
}
