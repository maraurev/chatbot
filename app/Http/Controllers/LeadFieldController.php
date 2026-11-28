<?php

namespace App\Http\Controllers;

use App\Models\LeadField;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LeadFieldController extends Controller
{
    public function index()
    {
        return view('fields.index', ['fields' => LeadField::orderBy('sort')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $base = Str::slug($data['label'], '_') ?: 'campo';
        $key = $base;
        $i = 2;
        while (LeadField::where('key', $key)->exists() || in_array($key, ['nombre', 'interes', 'resumen'], true)) {
            $key = $base . '_' . $i++;
        }
        LeadField::create($data + ['key' => $key]);

        return back()->with('ok', 'Campo agregado.');
    }

    public function update(Request $request, LeadField $field)
    {
        $field->update($this->validated($request));
        return back()->with('ok', 'Campo actualizado.');
    }

    public function destroy(LeadField $field)
    {
        $field->delete();
        return back()->with('ok', 'Campo eliminado. Los datos ya guardados en los leads se conservan.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(LeadField::TYPES))],
            'ai_hint' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'integer'],
        ]);
        $data['required'] = $request->boolean('required');
        $data['active'] = $request->boolean('active');
        $data['sort'] = $data['sort'] ?? 0;
        return $data;
    }
}
