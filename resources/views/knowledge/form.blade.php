@extends('layouts.app')
@section('title', $entry->exists ? 'Editar información' : 'Nueva información')
@section('content')
<form method="POST" action="{{ $entry->exists ? route('knowledge.update', $entry) : route('knowledge.store') }}" class="bg-white rounded-xl shadow-sm p-6 max-w-3xl space-y-4 text-sm">
    @csrf
    @if ($entry->exists) @method('PUT') @endif
    <div>
        <label class="block font-medium mb-1">Título *</label>
        <input name="title" value="{{ old('title', $entry->title) }}" required class="w-full border rounded-lg px-3 py-2" placeholder="Ej. Formas de pago">
    </div>
    <div>
        <label class="block font-medium mb-1">Contenido *</label>
        <textarea name="content" rows="8" required class="w-full border rounded-lg px-3 py-2" placeholder="Ej. Aceptamos transferencia BCP, Yape y Plin. Se requiere 50% de adelanto.">{{ old('content', $entry->content) }}</textarea>
    </div>
    <div class="flex items-center gap-6">
        <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked(old('active', $entry->active))> Activo</label>
        <label class="flex items-center gap-2">Orden <input type="number" name="sort" value="{{ old('sort', $entry->sort ?? 0) }}" class="border rounded-lg px-2 py-1 w-20"></label>
    </div>
    <div class="flex gap-2">
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-5 py-2">Guardar</button>
        <a href="{{ route('knowledge.index') }}" class="border rounded-lg px-4 py-2">Cancelar</a>
    </div>
</form>
@endsection
