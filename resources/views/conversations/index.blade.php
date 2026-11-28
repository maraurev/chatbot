@extends('layouts.app')
@section('title', 'Conversaciones')
@section('content')
@php $me = auth()->user(); @endphp
<form class="bg-white rounded-xl shadow-sm p-4 mb-4 flex flex-wrap gap-3 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o teléfono" class="border rounded-lg px-3 py-2 flex-1 min-w-[200px]">
    <select name="filtro" onchange="this.form.submit()" class="border rounded-lg px-3 py-2">
        <option value="">Todas</option>
        <option value="mios" @selected(request('filtro') === 'mios')>👤 Mis conversaciones</option>
        <option value="bolsa" @selected(request('filtro') === 'bolsa')>📥 En la bolsa (sin asesor)</option>
        <option value="humano" @selected(request('filtro') === 'humano')>Bot pausado (atiende un humano)</option>
    </select>
    @if ($lines->count() > 1)
        <select name="linea" onchange="this.form.submit()" class="border rounded-lg px-3 py-2">
            <option value="">Todas las líneas</option>
            @foreach ($lines as $line)
                <option value="{{ $line->id }}" @selected((int) request('linea') === $line->id)>{{ $line->name }}</option>
            @endforeach
        </select>
    @endif
    @if ($me->isAdmin())
        <select name="vendedor" onchange="this.form.submit()" class="border rounded-lg px-3 py-2">
            <option value="">Todos los asesores</option>
            @foreach ($sellers as $s)
                <option value="{{ $s->id }}" @selected((int) request('vendedor') === $s->id)>{{ $s->name }}</option>
            @endforeach
        </select>
    @endif
    <button class="bg-slate-800 text-white rounded-lg px-4 py-2">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-sm divide-y">
    @forelse ($conversations as $c)
        @php $last = $c->messages->first(); @endphp
        <a href="{{ route('conversations.show', $c) }}" class="flex items-center gap-4 px-5 py-4 hover:bg-slate-50 {{ $c->isInPool() ? 'bg-blue-50/40' : '' }}">
            <div class="w-10 h-10 rounded-full bg-emerald-100 flex items-center justify-center font-semibold text-emerald-800 shrink-0">
                {{ mb_strtoupper(mb_substr($c->contact->name ?: '#', 0, 1)) }}
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ $c->contact->name ?: $c->contact->phone }}</span>
                    <span class="text-xs text-slate-500">{{ $c->contact->phone }}</span>
                    @if ($c->contact->channel === 'simulador')<span class="text-xs text-purple-600">prueba</span>@endif
                    @if ($c->line)<span class="text-xs bg-slate-100 text-slate-700 rounded-full px-2">📱 {{ $c->line->name }}</span>@endif
                    @if ($c->assignee)
                        <span class="text-xs bg-emerald-50 text-emerald-800 rounded-full px-2">👤 {{ $c->assignee->name }}</span>
                    @else
                        <span class="text-xs bg-blue-100 text-blue-800 rounded-full px-2">📥 bolsa</span>
                    @endif
                    @unless ($c->bot_active)<span class="text-xs bg-sky-100 text-sky-800 rounded-full px-2">bot pausado</span>@endunless
                </div>
                <div class="text-sm text-slate-500 truncate">{{ $last ? ($last->direction === 'out' ? '↩ ' : '') . $last->preview() : '' }}</div>
            </div>
            <div class="text-xs text-slate-400 whitespace-nowrap">{{ $c->last_message_at?->diffForHumans() }}</div>
        </a>
    @empty
        <div class="p-10 text-center text-slate-500 text-sm">No hay conversaciones con estos filtros.</div>
    @endforelse
</div>
<div class="mt-4">{{ $conversations->links() }}</div>
@endsection
