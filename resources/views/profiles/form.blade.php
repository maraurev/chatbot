@extends('layouts.app')
@section('title', 'Perfil: ' . $profile->name)
@section('actions')
    <a href="{{ route('profiles.index') }}" class="text-sm text-muted hover:underline">← Perfiles</a>
@endsection
@section('content')
@php
    $in = 'w-full border rounded-lg px-3 py-2';
    $selCats = old('catalog_categories', $profile->catalog_categories ?? []);
    $selKnow = array_map('intval', old('knowledge_ids', $profile->knowledge_ids ?? []));
@endphp

<p class="text-sm text-muted mb-4">
    Usado por: {{ $profile->lines->pluck('name')->implode(', ') ?: 'ninguna línea todavía' }}.
    @if ($profile->lines->isEmpty()) Asígnalo en <a href="{{ route('lines.index') }}" class="text-brand underline">Líneas WhatsApp</a>. @endif
    Prueba los cambios en el <a href="{{ route('simulator.index') }}" class="text-brand underline">Simulador</a> eligiendo una línea con este perfil.
</p>

<div class="grid 2xl:grid-cols-2 gap-6 max-w-4xl 2xl:max-w-none">
    {{-- Configuración del bot --}}
    <form method="POST" action="{{ route('profiles.update', $profile) }}" class="panel p-6 space-y-4 text-sm h-fit"
          x-data="{ catalog: '{{ old('catalog_mode', $profile->catalog_mode) }}', know: '{{ old('knowledge_mode', $profile->knowledge_mode) }}' }">
        @csrf @method('PUT')
        <div class="font-semibold">Cómo responde el bot</div>
        <div class="grid md:grid-cols-2 gap-3">
            <div><label class="label">Nombre *</label><input name="name" value="{{ old('name', $profile->name) }}" required class="{{ $in }}"></div>
            <div><label class="label">Descripción</label><input name="description" value="{{ old('description', $profile->description) }}" class="{{ $in }}"></div>
        </div>
        <div><label class="label">Tono</label><input name="tone" value="{{ old('tone', $profile->tone) }}" class="{{ $in }}" placeholder="amable, cercano y profesional"></div>
        <div><label class="label">Saludo de bienvenida</label><input name="welcome" value="{{ old('welcome', $profile->welcome) }}" class="{{ $in }}"></div>
        <div>
            <label class="label">Instrucciones</label>
            <p class="text-xs text-muted mb-1">Qué hace esta línea, cómo recomendar, qué preguntar, qué no prometer, cuándo derivar a un asesor. Una por línea.</p>
            <textarea name="instructions" rows="9" class="{{ $in }} font-mono text-xs">{{ old('instructions', $profile->instructions) }}</textarea>
        </div>
        <div><label class="label">Mensaje si falla la IA</label><input name="fallback_message" value="{{ old('fallback_message', $profile->fallback_message) }}" class="{{ $in }}" placeholder="Disculpa, tuve un problema técnico. Un asesor te responderá en breve."></div>

        <div class="border-t pt-4">
            <label class="label">Catálogo que usa</label>
            <select name="catalog_mode" x-model="catalog" class="{{ $in }}">
                @foreach (\App\Models\BotProfile::CATALOG_MODES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            <div x-show="catalog === 'categories'" x-cloak class="mt-2 grid md:grid-cols-2 gap-1">
                @forelse ($categories as $cat)
                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="catalog_categories[]" value="{{ $cat }}" @checked(in_array($cat, $selCats, true))> {{ $cat }}</label>
                @empty
                    <p class="text-xs text-muted">Tu catálogo aún no tiene categorías.</p>
                @endforelse
            </div>
            <p class="hint">Ej.: una línea de Reclamos no necesita precios → "No usa catálogo".</p>
        </div>

        <div>
            <label class="label">Información que usa</label>
            <select name="knowledge_mode" x-model="know" class="{{ $in }}">
                @foreach (\App\Models\BotProfile::KNOWLEDGE_MODES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            <div x-show="know === 'selected'" x-cloak class="mt-2 space-y-1">
                @forelse ($knowledge as $k)
                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="knowledge_ids[]" value="{{ $k->id }}" @checked(in_array($k->id, $selKnow, true))> {{ $k->title }}</label>
                @empty
                    <p class="text-xs text-muted">Aún no hay entradas en Información.</p>
                @endforelse
            </div>
        </div>

        <button class="btn-primary">Guardar perfil</button>
    </form>

    <div class="space-y-6">
        {{-- Campos del lead --}}
        <div class="panel p-6 text-sm">
            <div class="font-semibold mb-1">Datos que el bot pide en esta línea</div>
            <p class="text-xs text-muted mb-3">Son las columnas de la pestaña de este perfil en Leads. Además, el bot siempre captura <strong>nombre</strong>, <strong>interés/motivo</strong> y un <strong>resumen</strong>.</p>
            <div class="space-y-3">
                @forelse ($profile->fields as $f)
                    @php $fid = 'fld-' . $f->id; @endphp
                    <div class="rounded-control border border-line p-3 {{ $f->active ? '' : 'opacity-60' }}">
                        <div class="grid sm:grid-cols-[1.4fr_0.8fr] gap-2">
                            <div>
                                <label class="label !text-xs" for="{{ $fid }}-l">Etiqueta <span class="font-normal text-muted">({{ $f->key }})</span></label>
                                <input id="{{ $fid }}-l" form="{{ $fid }}" name="label" value="{{ $f->label }}" class="w-full px-3 py-2">
                            </div>
                            <div>
                                <label class="label !text-xs" for="{{ $fid }}-t">Tipo</label>
                                <select id="{{ $fid }}-t" form="{{ $fid }}" name="type" class="w-full px-3 py-2">
                                    @foreach (\App\Models\ProfileField::TYPES as $k => $label)<option value="{{ $k }}" @selected($f->type === $k)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <label class="label !text-xs mt-2" for="{{ $fid }}-h">Indicación para la IA</label>
                        <input id="{{ $fid }}-h" form="{{ $fid }}" name="ai_hint" value="{{ $f->ai_hint }}" placeholder="Opcional. Ej.: contar adultos y niños" class="w-full px-3 py-2">
                        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                            <label class="flex items-center gap-2"><input form="{{ $fid }}" type="checkbox" name="required" value="1" @checked($f->required)> Obligatorio</label>
                            <label class="flex items-center gap-2"><input form="{{ $fid }}" type="checkbox" name="active" value="1" @checked($f->active)> Activo</label>
                            <label class="flex items-center gap-2">Orden <input form="{{ $fid }}" type="number" name="sort" value="{{ $f->sort }}" class="w-16 px-2 py-1"></label>
                            <span class="flex-1"></span>
                            <form method="POST" action="{{ route('profiles.fields.destroy', [$profile, $f]) }}" onsubmit="return confirm('¿Eliminar el campo «{{ addslashes($f->label) }}»?')">@csrf @method('DELETE')<button class="btn-danger-link">Eliminar</button></form>
                            <form id="{{ $fid }}" method="POST" action="{{ route('profiles.fields.update', [$profile, $f]) }}">@csrf @method('PUT')<button class="btn-quiet btn-sm">Guardar campo</button></form>
                        </div>
                    </div>
                @empty
                    <p class="text-muted py-4 text-center">Este perfil todavía no pide datos adicionales. Agrega el primero abajo.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('profiles.fields.store', $profile) }}" class="mt-4 grid sm:grid-cols-2 md:grid-cols-[1.4fr_0.8fr_1.4fr_auto] gap-2 items-end border-t border-line pt-4">
                @csrf
                <div><label class="label !text-xs">Nuevo campo</label><input name="label" required placeholder="Ej. Número de pedido" class="{{ $in }}"></div>
                <div><label class="label !text-xs">Tipo</label>
                    <select name="type" class="{{ $in }}">@foreach (\App\Models\ProfileField::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                </div>
                <div><label class="label !text-xs">Indicación (opcional)</label><input name="ai_hint" class="{{ $in }}"></div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="required" value="1"> Oblig.</label>
                    <input type="hidden" name="active" value="1">
                    <button class="btn-primary"><x-icon name="plus" class="w-4 h-4"/> Agregar</button>
                </div>
            </form>
        </div>

        {{-- Aplicar plantilla --}}
        <form method="POST" action="{{ route('profiles.apply', $profile) }}" class="panel p-6 text-sm space-y-3"
              onsubmit="return confirm('Se reemplazarán el tono, las instrucciones y los campos de este perfil. Sus líneas y leads se mantienen. ¿Continuar?')">
            @csrf
            <div class="font-semibold">Reemplazar con una plantilla</div>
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
            <button class="btn-quiet">Aplicar a este perfil</button>
        </form>
    </div>
</div>
@endsection
