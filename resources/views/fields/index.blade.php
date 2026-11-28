@extends('layouts.app')
@section('title', 'Campos del lead')
@section('content')
<p class="text-sm text-slate-600 mb-4">Define qué datos debe conseguir el bot de cada cliente. Además de estos, siempre captura <strong>nombre</strong>, <strong>interés</strong> y un <strong>resumen</strong>. Los marcados como obligatorios los pedirá con más insistencia.</p>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto mb-6">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
            <tr><th class="px-3 py-3">Etiqueta</th><th class="px-3 py-3">Tipo</th><th class="px-3 py-3">Indicación para la IA</th><th class="px-3 py-3">Oblig.</th><th class="px-3 py-3">Activo</th><th class="px-3 py-3">Orden</th><th></th></tr>
        </thead>
        <tbody class="divide-y">
        @forelse ($fields as $f)
            @php $fid = 'upd-' . $f->id; @endphp
            <tr>
                <td class="px-3 py-2"><input form="{{ $fid }}" name="label" value="{{ $f->label }}" class="border rounded px-2 py-1 w-full"><div class="text-[10px] text-slate-400 mt-0.5">clave: {{ $f->key }}</div></td>
                <td class="px-3 py-2">
                    <select form="{{ $fid }}" name="type" class="border rounded px-2 py-1">
                        @foreach (\App\Models\LeadField::TYPES as $k => $label)<option value="{{ $k }}" @selected($f->type === $k)>{{ $label }}</option>@endforeach
                    </select>
                </td>
                <td class="px-3 py-2"><input form="{{ $fid }}" name="ai_hint" value="{{ $f->ai_hint }}" class="border rounded px-2 py-1 w-full"></td>
                <td class="px-3 py-2 text-center"><input form="{{ $fid }}" type="checkbox" name="required" value="1" @checked($f->required)></td>
                <td class="px-3 py-2 text-center"><input form="{{ $fid }}" type="checkbox" name="active" value="1" @checked($f->active)></td>
                <td class="px-3 py-2"><input form="{{ $fid }}" type="number" name="sort" value="{{ $f->sort }}" class="border rounded px-2 py-1 w-16"></td>
                <td class="px-3 py-2 whitespace-nowrap">
                    <form id="{{ $fid }}" method="POST" action="{{ route('fields.update', $f) }}" class="inline">@csrf @method('PUT')<button class="text-emerald-700 hover:underline">Guardar</button></form>
                    <form method="POST" action="{{ route('fields.destroy', $f) }}" class="inline" onsubmit="return confirm('¿Eliminar campo?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline ml-2">Eliminar</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No hay campos. Agrega uno abajo o aplica una plantilla en Configuración.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<form method="POST" action="{{ route('fields.store') }}" class="bg-white rounded-xl shadow-sm p-5 text-sm grid md:grid-cols-6 gap-3 items-end">
    @csrf
    <div class="md:col-span-2">
        <label class="block font-medium mb-1">Nuevo campo</label>
        <input name="label" required placeholder="Ej. Número de pasajeros" class="w-full border rounded-lg px-3 py-2">
    </div>
    <div>
        <label class="block font-medium mb-1">Tipo</label>
        <select name="type" class="w-full border rounded-lg px-3 py-2">@foreach (\App\Models\LeadField::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
    </div>
    <div class="md:col-span-2">
        <label class="block font-medium mb-1">Indicación para la IA (opcional)</label>
        <input name="ai_hint" placeholder="Ej. Contar adultos y niños" class="w-full border rounded-lg px-3 py-2">
    </div>
    <div class="flex items-center gap-3">
        <label class="flex items-center gap-1"><input type="checkbox" name="required" value="1"> Oblig.</label>
        <input type="hidden" name="active" value="1">
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 py-2">Agregar</button>
    </div>
</form>
@endsection
