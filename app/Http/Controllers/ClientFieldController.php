<?php

namespace App\Http\Controllers;

use App\Models\ClientField;
use App\Models\Contact;
use App\Services\ClientProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Columnas de la ficha del cliente (Clientes › Columnas). Solo administradores. */
class ClientFieldController extends Controller
{
    public function store(Request $request, ClientProfile $profile)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $this->validated($request);

        $base = Str::slug($data['label'], '_') ?: 'campo';
        $key = $base;
        for ($i = 2; ClientField::where('key', $key)->exists(); $i++) {
            $key = "{$base}_{$i}";
        }
        ClientField::create($data + ['key' => $key, 'sort' => (int) ClientField::max('sort') + 1]);

        // Buscar el dato nuevo en los clientes que ya existen (sin IA)
        $found = 0;
        Contact::clients()->chunkById(100, function ($contacts) use ($profile, &$found) {
            foreach ($contacts as $c) {
                $found += $profile->autofill($c);
            }
        });

        return back()->with('ok', "Columna «{$data['label']}» creada." . ($found ? " Se encontró el dato en {$found} " . ($found === 1 ? 'cliente' : 'clientes') . '.' : ''));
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
        $ordered = ClientField::ordered()->values();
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
        // Borra también ese dato de las fichas (si se crea otra columna igual, empieza vacía)
        Contact::whereNotNull('client_data')->chunkById(200, function ($contacts) use ($key) {
            foreach ($contacts as $c) {
                $data = (array) $c->client_data;
                if (array_key_exists($key, $data)) {
                    unset($data[$key]);
                    $c->update(['client_data' => $data ?: null]);
                }
            }
        });

        return back()->with('ok', "Columna «{$field->label}» eliminada.");
    }

    private function validated(Request $request, ?ClientField $field = null): array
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
        $taken = ClientField::when($field, fn ($q) => $q->whereKeyNot($field->id))->get(['label'])
            ->contains(fn ($f) => mb_strtolower(trim($f->label)) === mb_strtolower(trim($data['label'])));
        if ($taken) {
            throw \Illuminate\Validation\ValidationException::withMessages(['label' => 'Ya existe una columna con ese nombre.']);
        }
        $data['options'] = $data['type'] === 'select' ? array_values(array_unique(array_filter(array_map('trim', $data['options'] ?? [])))) : null;
        $data['visible_to_bot'] = $request->boolean('visible_to_bot', true);

        return $data;
    }
}
