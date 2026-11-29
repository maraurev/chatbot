@extends('layouts.app')
@section('title', 'Información para el bot')
@section('actions')
    <a href="{{ route('knowledge.create') }}" class="btn-primary btn-sm">+ Agregar</a>
@endsection
@section('content')
<p class="text-sm text-muted mb-4">Preguntas frecuentes, políticas, formas de pago, garantías, requisitos... todo lo que el bot debe saber además del catálogo.</p>
<div class="space-y-3">
    @forelse ($entries as $e)
        <div class="panel p-5 {{ $e->active ? '' : 'opacity-60' }}">
            <div class="flex items-start gap-4">
                <div class="flex-1">
                    <div class="font-semibold">{{ $e->title }} @unless($e->active)<span class="text-xs text-muted">(inactivo)</span>@endunless</div>
                    <div class="text-sm text-muted whitespace-pre-line mt-1">{{ $e->content }}</div>
                </div>
                <div class="text-sm whitespace-nowrap">
                    <a href="{{ route('knowledge.edit', $e) }}" class="link">Editar</a>
                    <form method="POST" action="{{ route('knowledge.destroy', $e) }}" class="inline" onsubmit="return confirm('¿Eliminar?')">
                        @csrf @method('DELETE')<button class="btn-danger-link ml-3">Eliminar</button>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="panel p-10 text-center text-muted text-sm">Aún no hay información cargada.</div>
    @endforelse
</div>
@endsection
