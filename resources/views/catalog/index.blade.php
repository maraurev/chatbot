@extends('layouts.app')
@section('title', 'Catálogo')
@section('actions')
    <a href="{{ route('catalog.create') }}" class="text-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2">+ Nuevo ítem</a>
@endsection
@section('content')
<p class="text-sm text-slate-600 mb-4">Todo lo que el bot puede ofrecer: máquinas, paquetes turísticos, productos o servicios. El bot <strong>solo</strong> cotiza con los precios de aquí. Los ítems inactivos no se le muestran.</p>
<form class="mb-4 flex gap-2 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o categoría" class="border rounded-lg px-3 py-2 flex-1 bg-white">
    <button class="bg-slate-800 text-white rounded-lg px-4">Buscar</button>
</form>
<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
            <tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3">Categoría</th><th class="px-4 py-3">Precio</th><th class="px-4 py-3">Disponibilidad</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3">Archivos</th><th></th></tr>
        </thead>
        <tbody class="divide-y">
        @forelse ($items as $item)
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3"><div class="font-medium">{{ $item->name }}</div><div class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($item->description, 70) }}</div></td>
                <td class="px-4 py-3">{{ $item->category ?: '—' }}</td>
                <td class="px-4 py-3 whitespace-nowrap">
                    @if ($item->price !== null) {{ $item->currency }} {{ number_format((float) $item->price, 2) }} <span class="text-slate-500">{{ $item->price_unit }}</span>
                    @else <span class="text-slate-400">A consultar</span> @endif
                </td>
                <td class="px-4 py-3">{{ $item->availability ?: '—' }}</td>
                <td class="px-4 py-3">{!! $item->active ? '<span class="text-emerald-700">Activo</span>' : '<span class="text-slate-400">Inactivo</span>' !!}</td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ $item->files_count ? '📎 ' . $item->files_count : '—' }}</td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <a href="{{ route('catalog.edit', $item) }}" class="text-emerald-700 hover:underline">Editar</a>
                    <form method="POST" action="{{ route('catalog.destroy', $item) }}" class="inline" onsubmit="return confirm('¿Eliminar {{ addslashes($item->name) }}?')">
                        @csrf @method('DELETE')<button class="text-red-600 hover:underline ml-3">Eliminar</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">El catálogo está vacío.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $items->links() }}</div>

<div class="mt-8 max-w-4xl">
    @include('catalog._files', [
        'files' => $generalFiles,
        'action' => route('catalog.files.general'),
        'title' => '📁 Archivos generales de la empresa',
        'hint' => 'Brochure, lista de precios, catálogo en PDF, términos y condiciones... Disponibles para el bot en todas las líneas.',
    ])
</div>
@endsection
