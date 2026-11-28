@extends('layouts.app')
@section('title', 'Perfil: ' . $profile->name)
@section('actions')
    <a href="{{ route('profiles.index') }}" class="text-sm text-slate-600 hover:underline">← Perfiles</a>
@endsection
@section('content')
@php
    $in = 'w-full border rounded-lg px-3 py-2';
    $selCats = old('catalog_categories', $profile->catalog_categories ?? []);
    $selKnow = array_map('intval', old('knowledge_ids', $profile->knowledge_ids ?? []));
@endphp

<p class="text-sm text-slate-600 mb-4">
    Usado por: {{ $profile->lines->pluck('name')->implode(', ') ?: 'ninguna línea todavía' }}.
    @if ($profile->lines->isEmpty()) Asígnalo en <a href="{{ route('lines.index') }}" class="text-emerald-700 underline">Líneas WhatsApp</a>. @endif
    Prueba los cambios en el <a href="{{ route('simulator.index') }}" class="text-emerald-700 underline">Simulador</a> eligiendo una línea con este perfil.
</p>

<div class="grid xl:grid-cols-2 gap-6">
    {{-- Configuración del bot --}}
    <form method="POST" action="{{ route('profiles.update', $profile) }}" class="bg-white rounded-xl shadow-sm p-6 space-y-4 text-sm h-fit"
          x-data="{ catalog: '{{ old('catalog_mode', $profile->catalog_mode) }}', know: '{{ old('knowledge_mode', $profile->knowledge_mode) }}' }">
        @csrf @method('PUT')
        <div class="font-semibold">🤖 Cómo responde el bot</div>
        <div class="grid md:grid-cols-2 gap-3">
            <div><label class="block font-medium mb-1">Nombre *</label><input name="name" value="{{ old('name', $profile->name) }}" required class="{{ $in }}"></div>
            <div><label class="block font-medium mb-1">Descripción</label><input name="description" value="{{ old('description', $profile->description) }}" class="{{ $in }}"></div>
        </div>
        <div><label class="block font-medium mb-1">Tono</label><input name="tone" value="{{ old('tone', $profile->tone) }}" class="{{ $in }}" placeholder="amable, cercano y profesional"></div>
        <div><label class="block font-medium mb-1">Saludo de bienvenida</label><input name="welcome" value="{{ old('welcome', $profile->welcome) }}" class="{{ $in }}"></div>
        <div>
            <label class="block font-medium mb-1">Instrucciones</label>
            <p class="text-xs text-slate-500 mb-1">Qué hace esta línea, cómo recomendar, qué preguntar, qué no prometer, cuándo derivar a un asesor. Una por línea.</p>
            <textarea name="instructions" rows="9" class="{{ $in }} font-mono text-xs">{{ old('instructions', $profile->instructions) }}</textarea>
        </div>
        <div><label class="block font-medium mb-1">Mensaje si falla la IA</label><input name="fallback_message" value="{{ old('fallback_message', $profile->fallback_message) }}" class="{{ $in }}" placeholder="Disculpa, tuve un problema técnico. Un asesor te responderá en breve."></div>

        <div class="border-t pt-4">
            <label class="block font-medium mb-1">📦 Catálogo que usa</label>
            <select name="catalog_mode" x-model="catalog" class="{{ $in }}">
                @foreach (\App\Models\BotProfile::CATALOG_MODES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            <div x-show="catalog === 'categories'" x-cloak class="mt-2 grid md:grid-cols-2 gap-1">
                @forelse ($categories as $cat)
                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="catalog_categories[]" value="{{ $cat }}" @checked(in_array($cat, $selCats, true))> {{ $cat }}</label>
                @empty
                    <p class="text-xs text-slate-500">Tu catálogo aún no tiene categorías.</p>
                @endforelse
            </div>
            <p class="text-xs text-slate-500 mt-1">Ej.: una línea de Reclamos no necesita precios → "No usa catálogo".</p>
        </div>

        <div>
            <label class="block font-medium mb-1">📚 Información que usa</label>
            <select name="knowledge_mode" x-model="know" class="{{ $in }}">
                @foreach (\App\Models\BotProfile::KNOWLEDGE_MODES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            <div x-show="know === 'selected'" x-cloak class="mt-2 space-y-1">
                @forelse ($knowledge as $k)
                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="knowledge_ids[]" value="{{ $k->id }}" @checked(in_array($k->id, $selKnow, true))> {{ $k->title }}</label>
                @empty
                    <p class="text-xs text-slate-500">Aún no hay entradas en Información.</p>
                @endforelse
            </div>
        </div>

        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-5 py-2">Guardar perfil</button>
    </form>

    <div class="space-y-6">
        {{-- Campos del lead --}}
        <div class="bg-white rounded-xl shadow-sm p-6 text-sm">
            <div class="font-semibold mb-1">📝 Datos que el bot pide en esta línea</div>
            <p class="text-xs text-slate-500 mb-3">Son las columnas de la pestaña de este perfil en Leads. Además, el bot siempre captura <strong>nombre</strong>, <strong>interés/motivo</strong> y un <strong>resumen</strong>.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="text-left text-slate-500 uppercase">
                        <tr><th class="py-2 pr-2">Etiqueta</th><th class="py-2 pr-2">Tipo</th><th class="py-2 pr-2">Indicación para la IA</th><th class="py-2">Oblig.</th><th class="py-2">Activo</th><th class="py-2">Orden</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y">
                    @forelse ($profile->fields as $f)
                        @php $fid = 'fld-' . $f->id; @endphp
                        <tr>
                            <td class="py-2 pr-2"><input form="{{ $fid }}" name="label" value="{{ $f->label }}" class="border rounded px-2 py-1 w-full"><div class="text-[10px] text-slate-400">clave: {{ $f->key }}</div></td>
                            <td class="py-2 pr-2">
                                <select form="{{ $fid }}" name="type" class="border rounded px-1 py-1">
                                    @foreach (\App\Models\ProfileField::TYPES as $k => $label)<option value="{{ $k }}" @selected($f->type === $k)>{{ $label }}</option>@endforeach
                                </select>
                            </td>
                            <td class="py-2 pr-2"><input form="{{ $fid }}" name="ai_hint" value="{{ $f->ai_hint }}" class="border rounded px-2 py-1 w-full"></td>
                            <td class="py-2 text-center"><input form="{{ $fid }}" type="checkbox" name="required" value="1" @checked($f->required)></td>
                            <td class="py-2 text-center"><input form="{{ $fid }}" type="checkbox" name="active" value="1" @checked($f->active)></td>
                            <td class="py-2"><input form="{{ $fid }}" type="number" name="sort" value="{{ $f->sort }}" class="border rounded px-1 py-1 w-12"></td>
                            <td class="py-2 whitespace-nowrap">
                                <form id="{{ $fid }}" method="POST" action="{{ route('profiles.fields.update', [$profile, $f]) }}" class="inline">@csrf @method('PUT')<button class="text-emerald-700 hover:underline">Guardar</button></form>
                                <form method="POST" action="{{ route('profiles.fields.destroy', [$profile, $f]) }}" class="inline" onsubmit="return confirm('¿Eliminar campo?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline ml-1">✕</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-4 text-center text-slate-500">Sin campos. Agrega uno abajo.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('profiles.fields.store', $profile) }}" class="mt-4 grid md:grid-cols-6 gap-2 items-end border-t pt-4">
                @csrf
                <div class="md:col-span-2"><label class="block text-xs font-medium mb-1">Nuevo campo</label><input name="label" required placeholder="Ej. Número de pedido" class="{{ $in }}"></div>
                <div><label class="block text-xs font-medium mb-1">Tipo</label>
                    <select name="type" class="{{ $in }}">@foreach (\App\Models\ProfileField::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                </div>
                <div class="md:col-span-2"><label class="block text-xs font-medium mb-1">Indicación (opcional)</label><input name="ai_hint" class="{{ $in }}"></div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="required" value="1"> Oblig.</label>
                    <input type="hidden" name="active" value="1">
                    <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2">+</button>
                </div>
            </form>
        </div>

        {{-- Aplicar plantilla --}}
        <form method="POST" action="{{ route('profiles.apply', $profile) }}" class="bg-white rounded-xl shadow-sm p-6 text-sm space-y-3"
              onsubmit="return confirm('Se reemplazarán el tono, las instrucciones y los campos de este perfil. Sus líneas y leads se mantienen. ¿Continuar?')">
            @csrf
            <div class="font-semibold">🧩 Reemplazar con una plantilla</div>
            <div class="grid md:grid-cols-2 gap-3">
                <select name="source" required class="{{ $in }}">
                    <optgroup label="Plantillas base">
                        @foreach ($presets as $key => $preset)<option value="base:{{ $key }}">{{ $preset['label'] }}</option>@endforeach
                    </optgroup>
                    @if ($myTemplates->isNotEmpty())
                        <optgroup label="Mis plantillas">
                            @foreach ($myTemplates as $tpl)<option value="tpl:{{ $tpl->id }}">{{ $tpl->name }}</option>@endforeach
                        </optgroup>
                    @endif
                </select>
                <select name="catalog_mode" class="{{ $in }} text-xs">
                    <option value="none">No tocar mi catálogo e información</option>
                    <option value="add">Agregar los de la plantilla</option>
                    <option value="replace">Reemplazar los míos por los de la plantilla</option>
                </select>
            </div>
            <button class="border rounded-lg px-4 py-2 hover:bg-slate-50">Aplicar a este perfil</button>
        </form>
    </div>
</div>
@endsection
