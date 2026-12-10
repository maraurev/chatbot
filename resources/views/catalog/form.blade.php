@extends('layouts.app')
@section('title', $item->exists ? 'Editar ítem' : 'Nuevo ítem')
@section('content')
@php
    $attrs = collect(old('attr_keys') ? array_combine(old('attr_keys'), old('attr_values', [])) : ($item->specs ?? []))
        ->map(fn ($v, $k) => ['k' => $k, 'v' => $v])->values();
@endphp
<form method="POST" action="{{ $item->exists ? route('catalog.update', $item) : route('catalog.store') }}"
      class="panel p-6 max-w-3xl space-y-4 text-sm"
      x-data="{ attrs: {{ Js::from($attrs->isEmpty() ? [['k' => '', 'v' => '']] : $attrs) }} }">
    @csrf
    @if ($item->exists) @method('PUT') @endif

    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label class="label">Nombre *</label>
            <input name="name" value="{{ old('name', $item->name) }}" required class="w-full border rounded-lg px-3 py-2" placeholder="Ej. Excavadora CAT 320 / Tour Machu Picchu">
        </div>
        <div>
            <label class="label">Categoría</label>
            <input name="category" value="{{ old('category', $item->category) }}" class="w-full border rounded-lg px-3 py-2" placeholder="Ej. Excavadoras / Tours / Laptops">
        </div>
    </div>
    <div>
        <label class="label">Etiquetas</label>
        <input name="tags" value="{{ old('tags', $item->exists ? $item->tags->pluck('name')->implode(', ') : '') }}" class="w-full border rounded-lg px-3 py-2" placeholder="Separadas por coma. Ej. 20 toneladas, con operador, oferta">
    </div>
    <div>
        <label class="label">Descripción</label>
        <textarea name="description" rows="3" class="w-full border rounded-lg px-3 py-2" placeholder="Lo que el bot debe saber para recomendarlo">{{ old('description', $item->description) }}</textarea>
    </div>
    <div class="grid md:grid-cols-4 gap-4">
        <div>
            <label class="label">Precio</label>
            <input name="price" type="number" step="0.01" min="0" value="{{ old('price', $item->price) }}" class="w-full border rounded-lg px-3 py-2" placeholder="Vacío = a consultar">
        </div>
        <div>
            <label class="label">Moneda</label>
            <select name="currency" class="w-full border rounded-lg px-3 py-2">
                @foreach (['PEN' => 'S/ (PEN)', 'USD' => 'US$ (USD)'] as $k => $label)
                    <option value="{{ $k }}" @selected(old('currency', $item->currency) === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">Unidad de precio</label>
            <input name="price_unit" list="units" value="{{ old('price_unit', $item->price_unit) }}" class="w-full border rounded-lg px-3 py-2" placeholder="por día">
            <datalist id="units"><option value="por día"><option value="por hora"><option value="por semana"><option value="por mes"><option value="por persona"><option value="por grupo"><option value="por unidad"></datalist>
        </div>
        <div>
            <label class="label">Disponibilidad</label>
            <input name="availability" list="avail" value="{{ old('availability', $item->availability) }}" class="w-full border rounded-lg px-3 py-2">
            <datalist id="avail"><option value="Disponible"><option value="A consultar"><option value="Agotado"><option value="Bajo pedido"></datalist>
        </div>
    </div>

    <div>
        <label class="label">Características</label>
        <p class="text-xs text-muted mb-2">Datos libres que el bot puede usar: capacidad, duración, qué incluye, garantía, etc.</p>
        <template x-for="(a, i) in attrs" :key="i">
            <div class="flex gap-2 mb-2">
                <input name="attr_keys[]" x-model="a.k" placeholder="Ej. Incluye operador" class="border rounded-lg px-3 py-2 w-1/3">
                <input name="attr_values[]" x-model="a.v" placeholder="Ej. Sí" class="border rounded-lg px-3 py-2 flex-1">
                <button type="button" @click="attrs.splice(i, 1)" class="text-danger px-2">✕</button>
            </div>
        </template>
        <button type="button" @click="attrs.push({k: '', v: ''})" class="text-brand text-sm">+ Agregar característica</button>
    </div>

    <div class="flex items-center gap-6">
        <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked(old('active', $item->active))> Activo (visible para el bot)</label>
        <label class="flex items-center gap-2">Orden <input type="number" name="sort" value="{{ old('sort', $item->sort ?? 0) }}" class="border rounded-lg px-2 py-1 w-20"></label>
    </div>

    <div class="flex gap-2 pt-2">
        <button class="btn-primary">Guardar</button>
        <a href="{{ route('catalog.index') }}" class="btn-quiet">Cancelar</a>
    </div>
</form>

@if ($item->exists)
    <div class="max-w-3xl mt-6">
        @include('catalog._files', [
            'files' => $item->files,
            'action' => route('catalog.files.store', $item),
            'title' => 'Archivos de este ítem',
            'hint' => 'Fichas técnicas, fotos, itinerarios o cotizaciones modelo. El bot los envía por WhatsApp cuando el cliente los pide.',
        ])
    </div>
@else
    <p class="max-w-3xl mt-4 text-xs text-muted">Después de guardar podrás adjuntar fichas técnicas, fotos o itinerarios a este ítem.</p>
@endif
@endsection
