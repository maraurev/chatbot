@extends('layouts.app')
@section('title', 'Perfiles de bot')
@section('content')
@php $in = 'w-full border rounded-lg px-3 py-2'; @endphp
<p class="text-sm text-muted mb-4 max-w-4xl">
    Un perfil define cómo responde el bot: tono, saludo, instrucciones, <strong>qué datos del lead pide</strong> y qué parte del catálogo usa.
    Cada línea de WhatsApp usa un perfil y varias líneas pueden compartir el mismo (por ejemplo, Ventas 1 y Ventas 2).
    En <a href="{{ route('leads.index') }}" class="text-brand underline">Leads</a> hay una pestaña por perfil, con sus propias columnas.
</p>

{{-- Perfiles --}}
<div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
    @foreach ($profiles as $p)
        <div class="panel p-5 text-sm flex flex-col">
            <div class="font-semibold">{{ $p->name }}</div>
            @if ($p->description)<div class="text-xs text-muted mt-1">{{ $p->description }}</div>@endif
            <div class="mt-3 space-y-1 text-xs text-muted">
                <div>Líneas: {{ $p->lines->pluck('name')->implode(', ') ?: 'ninguna' }}</div>
                <div>{{ $p->fields_count }} campos del lead · {{ $p->leads_count }} leads</div>
                <div>{{ \App\Models\BotProfile::CATALOG_MODES[$p->catalog_mode] ?? $p->catalog_mode }}</div>
            </div>
            <div class="flex flex-wrap gap-3 items-center text-xs mt-4 pt-3 border-t">
                <a href="{{ route('profiles.edit', $p) }}" class="link font-medium">Configurar</a>
                <form method="POST" action="{{ route('profiles.duplicate', $p) }}">@csrf<button class="text-muted hover:underline">Duplicar</button></form>
                <form method="POST" action="{{ route('profiles.destroy', $p) }}" class="ml-auto" onsubmit="return confirm('¿Eliminar el perfil {{ addslashes($p->name) }}?')">
                    @csrf @method('DELETE')<button class="btn-danger-link">Eliminar</button>
                </form>
            </div>
        </div>
    @endforeach

    {{-- Nuevo perfil --}}
    <form method="POST" action="{{ route('profiles.store') }}" class="panel p-5 text-sm space-y-3 border-2 border-dashed border-brand/30"
          x-data="{ source: 'blank' }">
        @csrf
        <div class="font-semibold">+ Nuevo perfil</div>
        <input name="name" required maxlength="100" placeholder="Nombre. Ej: Ventas, Soporte, Reclamos" class="{{ $in }}">
        <input name="description" maxlength="500" placeholder="Descripción (opcional)" class="{{ $in }}">
        <select name="source" x-model="source" class="{{ $in }}">
            <option value="blank">Empezar en blanco</option>
            <optgroup label="Plantillas base">
                @foreach ($presets as $key => $preset)
                    <option value="base:{{ $key }}">{{ $preset['label'] }}</option>
                @endforeach
            </optgroup>
            @if ($myTemplates->isNotEmpty())
                <optgroup label="Mis plantillas">
                    @foreach ($myTemplates as $tpl)
                        <option value="tpl:{{ $tpl->id }}">{{ $tpl->name }}</option>
                    @endforeach
                </optgroup>
            @endif
        </select>
        <select name="catalog_mode" x-show="source !== 'blank'" x-cloak class="{{ $in }} text-xs">
            <option value="none">No tocar mi catálogo e información</option>
            <option value="add">Agregar el catálogo e información de la plantilla</option>
            <option value="replace">Reemplazar mi catálogo e información por los de la plantilla</option>
        </select>
        <button class="w-full btn-primary">Crear perfil</button>
    </form>
</div>

{{-- Plantillas --}}
<h2 class="font-semibold text-ink mb-1 mt-10">Mis plantillas</h2>
<p class="text-sm text-muted mb-4">Copias guardadas de perfiles. Sirven para crear perfiles nuevos o para llevarlos a otra instalación (exportar / importar).</p>

<div class="grid lg:grid-cols-3 gap-4 mb-6">
    <form method="POST" action="{{ route('templates.store') }}" class="lg:col-span-2 panel p-5 text-sm space-y-3">
        @csrf
        <div class="font-semibold">Guardar un perfil como plantilla</div>
        <div class="grid md:grid-cols-3 gap-3">
            <select name="bot_profile_id" required class="{{ $in }}">
                @foreach ($profiles as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
            </select>
            <input name="name" required maxlength="120" placeholder="Nombre de la plantilla" class="{{ $in }}">
            <input name="description" maxlength="500" placeholder="Descripción (opcional)" class="{{ $in }}">
        </div>
        <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="include_catalog" value="1"> Incluir el catálogo y la información que usa ese perfil</label>
        <button class="btn-primary">Guardar plantilla</button>
    </form>

    <form method="POST" action="{{ route('templates.import') }}" enctype="multipart/form-data" class="panel p-5 text-sm space-y-3 flex flex-col">
        @csrf
        <div class="font-semibold">Importar plantilla</div>
        <p class="text-xs text-muted">Archivo <code>.json</code> exportado desde este sistema.</p>
        <input type="file" name="file" accept=".json,application/json" required class="text-xs">
        <button class="mt-auto btn-quiet">Importar</button>
    </form>
</div>

@if ($myTemplates->isEmpty())
    <div class="panel p-6 text-sm text-muted">Aún no has guardado plantillas.</div>
@else
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($myTemplates as $tpl)
            <div class="panel p-5 text-sm flex flex-col" x-data="{ edit: false }">
                <div x-show="!edit">
                    <div class="flex items-start gap-2">
                        <div class="font-semibold flex-1">{{ $tpl->name }}</div>
                        <button type="button" @click="edit = true" class="text-xs text-muted hover:text-ink" title="Editar"></button>
                    </div>
                    @if ($tpl->description)<div class="text-xs text-muted mt-1">{{ $tpl->description }}</div>@endif
                    <div class="text-xs text-muted mt-2">Campos: {{ $tpl->fieldLabels() ?: '—' }}</div>
                    <div class="text-xs text-muted">
                        @if ($tpl->hasCatalog()) Incluye {{ $tpl->itemsCount() }} ítems y {{ $tpl->knowledgeCount() }} entradas de información @else Sin catálogo @endif
                    </div>
                    <div class="text-[11px] text-muted mt-1">{{ $tpl->updated_at->format('d/m/Y H:i') }}@if ($tpl->author) · {{ $tpl->author->name }}@endif</div>
                </div>

                <form x-show="edit" x-cloak method="POST" action="{{ route('templates.update', $tpl) }}" class="space-y-2">
                    @csrf @method('PUT')
                    <input name="name" value="{{ $tpl->name }}" required maxlength="120" class="{{ $in }}">
                    <textarea name="description" rows="2" maxlength="500" class="{{ $in }}" placeholder="Descripción">{{ $tpl->description }}</textarea>
                    <div class="flex gap-2">
                        <button class="btn-dark btn-sm">Guardar</button>
                        <button type="button" @click="edit = false" class="btn-quiet btn-sm">Cancelar</button>
                    </div>
                    <div class="border-t pt-2 mt-2 space-y-2">
                        <div class="text-xs text-muted">¿Reemplazar su contenido con un perfil actual?</div>
                        <select name="bot_profile_id" class="{{ $in }} text-xs">
                            @foreach ($profiles as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="include_catalog" value="1" @checked($tpl->hasCatalog())> Incluir catálogo e información</label>
                        <button name="refresh" value="1" onclick="return confirm('Se sobrescribirá el contenido de esta plantilla. ¿Continuar?')"
                                class="btn-sm btn bg-pool-soft text-ink border border-pool/40">Actualizar con ese perfil</button>
                    </div>
                </form>

                <div class="flex justify-between text-xs mt-auto pt-3 border-t">
                    <a href="{{ route('templates.export', $tpl) }}" class="link">Exportar</a>
                    <form method="POST" action="{{ route('templates.destroy', $tpl) }}" onsubmit="return confirm('¿Eliminar la plantilla {{ addslashes($tpl->name) }}?')">
                        @csrf @method('DELETE')
                        <button class="btn-danger-link">Eliminar</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
