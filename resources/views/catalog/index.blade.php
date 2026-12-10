@extends('layouts.app')
@section('title', 'Catálogo')
@section('actions')
    <a href="{{ route('catalog.create') }}" class="btn-primary btn-sm">+ Nuevo ítem</a>
@endsection
@section('content')
<p class="text-sm text-muted mb-4">Todo lo que el bot puede ofrecer: máquinas, paquetes turísticos, productos o servicios. El bot <strong>solo</strong> cotiza con los precios de aquí. Los ítems inactivos no se le muestran.</p>
<form class="mb-4 flex gap-2 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o categoría" class="border rounded-lg px-3 py-2 flex-1 bg-surface">
    <button class="btn-dark">Buscar</button>
</form>
<div class="panel overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="table-head">
            <tr><th>Nombre</th><th>Categoría</th><th>Precio</th><th>Disponibilidad</th><th>Estado</th><th>Archivos</th><th></th></tr>
        </thead>
        <tbody class="divide-y">
        @forelse ($items as $item)
            <tr class="hover:bg-raised">
                <td class="px-4 py-3"><div class="font-medium">{{ $item->name }}</div><div class="text-xs text-muted">{{ \Illuminate\Support\Str::limit($item->description, 70) }}</div>@if ($item->tags->isNotEmpty())<div class="mt-1 flex flex-wrap gap-1">@foreach ($item->tags as $tag)<span class="chip-quiet text-[11px]">{{ $tag->name }}</span>@endforeach</div>@endif</td>
                <td class="px-4 py-3">{{ $item->category ?: '—' }}</td>
                <td class="px-4 py-3 whitespace-nowrap">
                    @if ($item->price !== null) {{ $item->currency }} {{ number_format((float) $item->price, 2) }} <span class="text-muted">{{ $item->price_unit }}</span>
                    @else <span class="text-muted">A consultar</span> @endif
                </td>
                <td class="px-4 py-3">{{ $item->availability ?: '—' }}</td>
                <td class="px-4 py-3">{!! $item->active ? '<span class="text-brand">Activo</span>' : '<span class="text-muted">Inactivo</span>' !!}</td>
                <td class="px-4 py-3 text-xs text-muted">{{ $item->files_count ? '' . $item->files_count : '—' }}</td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <a href="{{ route('catalog.edit', $item) }}" class="link">Editar</a>
                    <form method="POST" action="{{ route('catalog.destroy', $item) }}" class="inline" onsubmit="return confirm('¿Eliminar {{ addslashes($item->name) }}?')">
                        @csrf @method('DELETE')<button class="btn-danger-link ml-3">Eliminar</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-10 text-center text-muted">El catálogo está vacío.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $items->links() }}</div>

<div class="mt-8 max-w-4xl">
    @include('catalog._files', [
        'files' => $generalFiles,
        'action' => route('catalog.files.general'),
        'title' => 'Archivos generales de la empresa',
        'hint' => 'Brochure, lista de precios, catálogo en PDF, términos y condiciones... Disponibles para el bot en todas las líneas.',
    ])
</div>
@endsection
