@extends('layouts.app')
@section('title', 'Líneas de WhatsApp')
@section('actions')
    <a href="{{ route('lines.create') }}" class="btn-primary btn-sm">+ Nueva línea</a>
@endsection
@section('content')
<p class="text-sm text-muted mb-4">
    Cada número de WhatsApp Business es una línea. Cada línea usa un <a href="{{ route('profiles.index') }}" class="text-brand underline">perfil de bot</a>
    (varias líneas pueden compartir el mismo) y tiene sus asesores, que ven y toman los leads de su bolsa.
    Todas las líneas usan la misma URL de webhook: <code class="bg-surface border rounded px-1 text-xs">{{ $webhookUrl }}</code>
</p>
<div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
    @forelse ($lines as $line)
        @php $u = $usage[$line->id] ?? null; @endphp
        <div class="panel p-5 text-sm flex flex-col {{ $line->active ? '' : 'opacity-60' }}">
            <div class="flex items-start gap-2">
                <div class="flex-1">
                    <div class="font-semibold">{{ $line->name }}</div>
                    <div class="text-xs text-muted">{{ $line->display_phone ?: 'Número no indicado' }}</div>
                </div>
                @if (! $line->active)
                    <span class="chip-quiet">Inactiva</span>
                @elseif ($line->isConnected())
                    <span class="chip-brand">Conectada</span>
                @else
                    <span class="chip-pool">Sin conectar</span>
                @endif
            </div>
            <div class="mt-3 space-y-1 text-xs text-muted">
                <div>Perfil: <strong>{{ $line->profile?->name ?? '— sin perfil —' }}</strong> · Bot {{ $line->bot_active ? 'encendido' : 'apagado' }}</div>
                <div>Asesores: {{ $line->users->pluck('name')->implode(', ') ?: 'ninguno' }}</div>
                <div>Leads: {{ $line->leads_count }}</div>
                <div>IA este mes: {{ number_format($u->requests ?? 0) }} respuestas · {{ number_format($u->tokens ?? 0) }} tokens @if (($u->requests ?? 0) > 0)· {{ number_format($u->tokens / $u->requests) }} por llamada @endif</div>
            </div>
            <div class="flex justify-between items-center text-xs mt-4 pt-3 border-t">
                <a href="{{ route('lines.edit', $line) }}" class="link">Editar</a>
                <form method="POST" action="{{ route('lines.destroy', $line) }}" onsubmit="return confirm('¿Eliminar la línea {{ addslashes($line->name) }}?')">
                    @csrf @method('DELETE')
                    <button class="btn-danger-link">Eliminar</button>
                </form>
            </div>
        </div>
    @empty
        <div class="panel p-8 text-sm text-muted md:col-span-2 xl:col-span-3 text-center">Aún no hay líneas. Crea la primera.</div>
    @endforelse
</div>
@endsection
