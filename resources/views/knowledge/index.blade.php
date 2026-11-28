@extends('layouts.app')
@section('title', 'Información para el bot')
@section('actions')
    <a href="{{ route('knowledge.create') }}" class="text-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2">+ Agregar</a>
@endsection
@section('content')
<p class="text-sm text-slate-600 mb-4">Preguntas frecuentes, políticas, formas de pago, garantías, requisitos... todo lo que el bot debe saber además del catálogo.</p>
<div class="space-y-3">
    @forelse ($entries as $e)
        <div class="bg-white rounded-xl shadow-sm p-5 {{ $e->active ? '' : 'opacity-60' }}">
            <div class="flex items-start gap-4">
                <div class="flex-1">
                    <div class="font-semibold">{{ $e->title }} @unless($e->active)<span class="text-xs text-slate-400">(inactivo)</span>@endunless</div>
                    <div class="text-sm text-slate-600 whitespace-pre-line mt-1">{{ $e->content }}</div>
                </div>
                <div class="text-sm whitespace-nowrap">
                    <a href="{{ route('knowledge.edit', $e) }}" class="text-emerald-700 hover:underline">Editar</a>
                    <form method="POST" action="{{ route('knowledge.destroy', $e) }}" class="inline" onsubmit="return confirm('¿Eliminar?')">
                        @csrf @method('DELETE')<button class="text-red-600 hover:underline ml-3">Eliminar</button>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="bg-white rounded-xl p-10 text-center text-slate-500 text-sm">Aún no hay información cargada.</div>
    @endforelse
</div>
@endsection
