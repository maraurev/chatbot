{{-- Mis plantillas: se incluye dentro de la pestaña "Plantillas de rubro" de Configuración --}}
@php
    $myTemplates = \App\Models\BusinessTemplate::with('author')->latest()->get();
    $current = [
        'fields' => \App\Models\LeadField::count(),
        'items' => \App\Models\CatalogItem::count(),
        'knowledge' => \App\Models\KnowledgeEntry::count(),
    ];
    $tplInput = 'w-full border rounded-lg px-3 py-2';
@endphp

<div class="grid lg:grid-cols-3 gap-4 mb-8">
    {{-- Guardar configuración actual --}}
    <form method="POST" action="{{ route('templates.store') }}" class="lg:col-span-2 bg-white rounded-xl shadow-sm p-5 text-sm space-y-3 border-2 border-emerald-100">
        @csrf
        <div class="font-semibold">💾 Guardar la configuración actual como plantilla</div>
        <p class="text-xs text-slate-500">
            Guarda el rubro, tono, saludo, instrucciones del bot y los <strong>{{ $current['fields'] }} campos del lead</strong> que tienes ahora.
            No guarda los datos de la empresa ni las API keys.
        </p>
        <div class="grid md:grid-cols-2 gap-3">
            <input name="name" required maxlength="120" placeholder="Nombre. Ej: Alquiler de grúas Cusco" class="{{ $tplInput }}">
            <input name="description" maxlength="500" placeholder="Descripción (opcional)" class="{{ $tplInput }}">
        </div>
        <label class="flex items-center gap-2 text-xs">
            <input type="checkbox" name="include_catalog" value="1">
            Incluir también el catálogo ({{ $current['items'] }} ítems) y la información ({{ $current['knowledge'] }} entradas)
        </label>
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 py-2">Guardar como plantilla</button>
    </form>

    {{-- Importar --}}
    <form method="POST" action="{{ route('templates.import') }}" enctype="multipart/form-data" class="bg-white rounded-xl shadow-sm p-5 text-sm space-y-3 flex flex-col">
        @csrf
        <div class="font-semibold">📥 Importar plantilla</div>
        <p class="text-xs text-slate-500">Sube un archivo <code>.json</code> exportado desde este sistema (por ejemplo, desde otra instalación).</p>
        <input type="file" name="file" accept=".json,application/json" required class="text-xs">
        <button class="mt-auto border rounded-lg px-4 py-2 hover:bg-slate-50">Importar</button>
    </form>
</div>

<h3 class="font-semibold text-slate-700 mb-3">Mis plantillas</h3>
@if ($myTemplates->isEmpty())
    <div class="bg-white rounded-xl shadow-sm p-6 text-sm text-slate-500 mb-8">
        Aún no has guardado plantillas. Configura el bot a tu gusto (campos del lead, instrucciones, catálogo) y guárdalo aquí arriba.
    </div>
@else
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mb-8">
        @foreach ($myTemplates as $tpl)
            <div class="bg-white rounded-xl shadow-sm p-5 text-sm flex flex-col" x-data="{ edit: false }">
                {{-- Vista normal --}}
                <div x-show="!edit">
                    <div class="flex items-start gap-2">
                        <div class="font-semibold flex-1">{{ $tpl->name }}</div>
                        <button type="button" @click="edit = true" class="text-xs text-slate-500 hover:text-slate-800" title="Editar">✏️</button>
                    </div>
                    @if ($tpl->description)<div class="text-xs text-slate-600 mt-1">{{ $tpl->description }}</div>@endif
                    <div class="text-xs text-slate-500 mt-2">Campos: {{ $tpl->fieldLabels() ?: '—' }}</div>
                    <div class="text-xs text-slate-500">
                        @if ($tpl->hasCatalog())
                            Incluye {{ $tpl->itemsCount() }} ítems y {{ $tpl->knowledgeCount() }} entradas de información
                        @else
                            Sin catálogo
                        @endif
                    </div>
                    <div class="text-[11px] text-slate-400 mt-1">
                        {{ $tpl->updated_at->format('d/m/Y H:i') }}@if ($tpl->author) · {{ $tpl->author->name }}@endif
                    </div>
                </div>

                {{-- Edición --}}
                <form x-show="edit" x-cloak method="POST" action="{{ route('templates.update', $tpl) }}" class="space-y-2">
                    @csrf @method('PUT')
                    <input name="name" value="{{ $tpl->name }}" required maxlength="120" class="{{ $tplInput }}">
                    <textarea name="description" rows="2" maxlength="500" class="{{ $tplInput }}" placeholder="Descripción">{{ $tpl->description }}</textarea>
                    <div class="flex gap-2">
                        <button class="bg-slate-800 text-white rounded-lg px-3 py-1.5 text-xs">Guardar</button>
                        <button type="button" @click="edit = false" class="border rounded-lg px-3 py-1.5 text-xs">Cancelar</button>
                    </div>
                    <div class="border-t pt-2 mt-2">
                        <div class="text-xs text-slate-500 mb-1">¿Reemplazar su contenido con la configuración actual?</div>
                        <label class="flex items-center gap-2 text-xs mb-2"><input type="checkbox" name="include_catalog" value="1" @checked($tpl->hasCatalog())> Incluir catálogo e información</label>
                        <button name="refresh" value="1" onclick="return confirm('Se sobrescribirá el contenido de esta plantilla con la configuración actual. ¿Continuar?')"
                                class="border border-amber-300 text-amber-800 bg-amber-50 rounded-lg px-3 py-1.5 text-xs">🔄 Actualizar con la configuración actual</button>
                    </div>
                </form>

                {{-- Aplicar --}}
                <form method="POST" action="{{ route('templates.apply', $tpl) }}" class="space-y-2 border-t pt-3 mt-auto"
                      onsubmit="return confirm(this.catalog_mode.value === 'replace'
                          ? 'Se reemplazarán los campos del lead y las instrucciones del bot, y se BORRARÁN tu catálogo e información actuales. ¿Continuar?'
                          : 'Se reemplazarán los campos del lead y las instrucciones del bot. ¿Continuar?')">
                    @csrf
                    @if ($tpl->hasCatalog())
                        <select name="catalog_mode" class="w-full border rounded-lg px-2 py-1.5 text-xs">
                            <option value="none">No tocar mi catálogo e información</option>
                            <option value="add">Agregar su catálogo e información a los míos</option>
                            <option value="replace">Reemplazar mi catálogo e información por los suyos</option>
                        </select>
                    @else
                        <input type="hidden" name="catalog_mode" value="none">
                    @endif
                    <button class="w-full bg-slate-800 text-white rounded-lg py-2">Aplicar</button>
                </form>

                <div class="flex justify-between text-xs mt-3">
                    <a href="{{ route('templates.export', $tpl) }}" class="text-emerald-700 hover:underline">⬇️ Exportar</a>
                    <form method="POST" action="{{ route('templates.destroy', $tpl) }}" onsubmit="return confirm('¿Eliminar la plantilla «{{ addslashes($tpl->name) }}»?')">
                        @csrf @method('DELETE')
                        <button class="text-red-600 hover:underline">Eliminar</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>
@endif

<h3 class="font-semibold text-slate-700 mb-3">Plantillas base</h3>
