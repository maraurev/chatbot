<?php

namespace App\Http\Controllers;

use App\Models\ClientField;
use App\Models\ContactType;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pestañas de Contactos (solo administradores). Cada una es su propia tabla.
 * Clientes es la del sistema (la reconoce el bot): se puede renombrar, no eliminar.
 */
class ContactTypeController extends Controller
{
    public function store(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $name = $this->validName($request);
        $type = ContactType::create(['name' => $name, 'sort' => (int) ContactType::max('sort') + 1, 'charts' => ['kpis', 'ratings']]);

        return redirect()->route('clients.index', ['tipo' => $type->id])->with('ok', "Pestaña «{$name}» creada. Agrégale sus columnas con el botón Columnas.");
    }

    /** Renombrar y/o elegir los gráficos de la pestaña. */
    public function update(Request $request, ContactType $type)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = [];
        if ($request->has('name')) {
            $data['name'] = $this->validName($request, $type);
        }
        if ($request->has('charts')) {
            $valid = array_merge(array_keys(ContactType::CHARTS), ClientField::where('contact_type_id', $type->id)->pluck('id')->map(fn ($id) => "field:{$id}")->all());
            $data['charts'] = array_values(array_intersect((array) $request->input('charts'), $valid));
        }
        $type->update($data);

        return back()->with('ok', isset($data['charts']) ? 'Gráficos guardados.' : 'Pestaña renombrada.');
    }

    public function move(Request $request, ContactType $type)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $ordered = ContactType::ordered()->values();
        $i = $ordered->search(fn ($t) => $t->id === $type->id);
        $j = $request->input('dir') === 'left' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $ordered->count()) {
            $ordered->splice($j, 0, $ordered->splice($i, 1)->all());
        }
        $ordered->values()->each(fn ($t, $n) => $t->update(['sort' => $n + 1]));

        return back();
    }

    /**
     * Eliminar la pestaña: su tabla, sus columnas y los datos de sus fichas.
     * Los contactos solo salen de esta lista: sus conversaciones y leads se conservan.
     */
    public function destroy(Request $request, ContactType $type)
    {
        abort_unless($request->user()->isAdmin(), 403);
        if ($type->is_system) {
            return back()->with('error', 'La pestaña Clientes no se puede eliminar (es la que reconoce el bot). Puedes renombrarla.');
        }
        $name = $type->name;
        $type->memberships()->get()->each->delete(); // uno a uno, para mantener al día los demás datos
        $type->delete();                             // columnas: se borran en cascada

        return redirect()->route('clients.index')->with('ok', "Pestaña «{$name}» eliminada.");
    }

    private function validName(Request $request, ?ContactType $type = null): string
    {
        $name = trim((string) $request->validate([
            'name' => ['required', 'string', 'max:60'],
        ], ['name.required' => 'Ponle un nombre a la pestaña.'])['name']);

        $taken = ContactType::when($type, fn ($q) => $q->whereKeyNot($type->id))->get(['name'])
            ->contains(fn ($t) => mb_strtolower($t->name) === mb_strtolower($name));
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Ya existe una pestaña con ese nombre.']);
        }

        return $name;
    }
}
