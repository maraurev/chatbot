@extends('layouts.app')
@section('title', 'Leads')
@section('actions')
    <a href="{{ route('leads.export', request()->query()) }}" class="btn-quiet btn-sm" data-no-live><x-icon name="download" class="w-4 h-4"/><span class="hidden sm:inline">Exportar CSV</span></a>
@endsection
@section('content')
@php
    $me = auth()->user();
    $tab = $profile ? $profile->id : 'todos';
    $vista = request('vista', 'todos');
    $keep = request()->except(['page', 'vista']);
    $filtersOn = collect(request()->only(['q', 'linea', 'vendedor', 'status', 'desde', 'hasta']))->filter()->isNotEmpty();
@endphp

{{-- Perfiles (cada uno con sus columnas) --}}
<div id="lead-tabs" data-live="15000" class="flex gap-1 overflow-x-auto scroll-thin -mx-1 px-1 pb-1 mb-4" role="tablist">
    @foreach ($profiles as $p)
        <a href="{{ route('leads.index', ['perfil' => $p->id]) }}" role="tab" @if ($tab === $p->id) aria-selected="true" @endif class="tab {{ $tab === $p->id ? 'tab-on' : '' }}">
            {{ $p->name }} <span class="text-xs text-muted tabular-nums">{{ $counts[$p->id] ?? 0 }}</span>
        </a>
    @endforeach
    <a href="{{ route('leads.index', ['perfil' => 'todos']) }}" role="tab" @if ($tab === 'todos') aria-selected="true" @endif class="tab {{ $tab === 'todos' ? 'tab-on' : '' }}">
        Todos <span class="text-xs text-muted tabular-nums">{{ $totalCount }}</span>
    </a>
</div>

<div class="flex flex-wrap items-center gap-2 mb-4" x-data="{ open: {{ $filtersOn ? 'true' : 'false' }} }">
    <div class="inline-flex p-1 rounded-control bg-raised border border-line text-sm">
        @foreach (['todos' => 'Todos', 'mios' => 'Míos', 'bolsa' => 'Bolsa'] as $k => $label)
            <a href="{{ route('leads.index', $keep + ['vista' => $k]) }}"
               class="px-3 py-1 rounded-[7px] {{ $vista === $k ? 'bg-surface text-ink font-semibold shadow-sm' : 'text-muted hover:text-ink' }}">
                {{ $label }}@if ($k === 'bolsa' && $poolCount) <span class="chip-pool !px-1.5 !py-0 ml-1 tabular-nums">{{ $poolCount }}</span>@endif
            </a>
        @endforeach
    </div>
    <button type="button" @click="open = !open" class="btn-quiet btn-sm" :aria-expanded="open">
        <x-icon name="search" class="w-4 h-4"/> Filtros @if ($filtersOn)<span class="w-1.5 h-1.5 rounded-full bg-brand"></span>@endif
    </button>

    <form x-show="open" x-cloak class="w-full panel p-3 grid sm:grid-cols-2 lg:grid-cols-[2fr_repeat(3,1fr)_auto_auto] gap-2 text-sm">
        <input type="hidden" name="perfil" value="{{ $tab }}">
        <input type="hidden" name="vista" value="{{ $vista }}">
        <input name="q" value="{{ request('q') }}" placeholder="Nombre, teléfono o interés" class="px-3 py-2" aria-label="Buscar">
        @if ($lines->count() > 1)
            <select name="linea" class="px-3 py-2" aria-label="Línea">
                <option value="">Todas las líneas</option>
                @foreach ($lines as $line)<option value="{{ $line->id }}" @selected((int) request('linea') === $line->id)>{{ $line->name }}</option>@endforeach
            </select>
        @endif
        @if ($me->isAdmin())
            <select name="vendedor" class="px-3 py-2" aria-label="Asesor">
                <option value="">Todos los asesores</option>
                @foreach ($sellers as $s)<option value="{{ $s->id }}" @selected((int) request('vendedor') === $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        @endif
        <select name="status" class="px-3 py-2" aria-label="Estado">
            <option value="">Todos los estados</option>
            @foreach (\App\Models\Lead::STATUSES as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach
        </select>
        <div class="flex gap-2 sm:col-span-2 lg:col-span-1">
            <input type="date" name="desde" value="{{ request('desde') }}" class="px-2 py-2 flex-1" aria-label="Desde">
            <input type="date" name="hasta" value="{{ request('hasta') }}" class="px-2 py-2 flex-1" aria-label="Hasta">
        </div>
        <div class="flex gap-2">
            <button class="btn-dark flex-1">Aplicar</button>
            <a href="{{ route('leads.index', ['perfil' => $tab]) }}" class="btn-quiet">Limpiar</a>
        </div>
    </form>
</div>

@php
    $statusCell = function ($l) use ($me) {
        return $me->isAdmin() || (int) $l->assigned_user_id === (int) $me->id;
    };
@endphp

{{-- Escritorio: tabla --}}
<div class="panel overflow-hidden hidden md:block">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="table-head">
                <tr>
                    <th>Cliente</th>
                    <th>Línea</th>
                    @if ($profile)
                        @foreach ($fields as $f)<th>{{ $f->label }}</th>@endforeach
                    @else
                        <th>Perfil</th>
                    @endif
                    <th>Interés</th>
                    <th>Asesor</th>
                    <th>Estado</th>
                    <th class="text-right">Fecha</th>
                </tr>
            </thead>
            <tbody id="leads-rows" data-live="8000" data-live-keyed>
            @forelse ($leads as $l)
                <tr data-key="l{{ $l->id }}" class="table-row hover:bg-raised cursor-pointer {{ $l->isInPool() ? 'is-pool' : '' }}" onclick="Live.visit('{{ route('leads.show', $l) }}')">
                    <td>
                        <div class="font-semibold">{{ $l->name ?: 'Sin nombre' }}</div>
                        <div class="text-xs text-muted">{{ $l->contact?->phone }}@if ($l->contact?->channel === 'simulador') <span class="text-violet-600 dark:text-violet-300">prueba</span>@endif</div>
                    </td>
                    <td class="text-muted whitespace-nowrap">{{ $l->line?->name ?? '—' }}</td>
                    @if ($profile)
                        @foreach ($fields as $f)<td class="text-muted">{{ $l->data[$f->key] ?? '—' }}</td>@endforeach
                    @else
                        <td class="text-muted">{{ $l->profile?->name ?? '—' }}</td>
                    @endif
                    <td class="text-muted max-w-[220px] truncate">{{ $l->interest }}</td>
                    <td class="whitespace-nowrap" onclick="event.stopPropagation()">
                        @if ($l->assignee)
                            {{ $l->assignee->name }}
                        @else
                            <form method="POST" action="{{ route('leads.take', $l) }}">@csrf<button class="btn-pool btn-sm">Tomar</button></form>
                        @endif
                    </td>
                    <td onclick="event.stopPropagation()">
                        @if ($statusCell($l))
                            <select x-data="leadStatus('{{ route('leads.status', $l) }}', '{{ $l->status }}')" x-model="status" @change="save()"
                                    :class="[colors[status], saving ? 'opacity-50' : '']"
                                    class="chip {{ $l->statusColor() }} !border-0 !pr-7 py-1 cursor-pointer" aria-label="Estado del lead">
                                @foreach (\App\Models\Lead::STATUSES as $k => $label)<option value="{{ $k }}" @selected($l->status === $k)>{{ $label }}</option>@endforeach
                            </select>
                        @else
                            <span class="chip {{ $l->statusColor() }}">{{ $l->statusLabel() }}</span>
                        @endif
                    </td>
                    <td class="text-xs text-muted whitespace-nowrap text-right">{{ $l->created_at->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="px-4 py-14 text-center text-muted">No hay leads con estos filtros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Móvil: tarjetas --}}
<div id="leads-cards" data-live="8000" data-live-keyed class="md:hidden space-y-2">
    @forelse ($leads as $l)
        <div data-key="c{{ $l->id }}" class="panel p-4 {{ $l->isInPool() ? 'is-pool' : '' }}">
            <a href="{{ route('leads.show', $l) }}" class="block">
                <div class="flex items-start gap-2">
                    <div class="flex-1 min-w-0">
                        <div class="font-semibold truncate">{{ $l->name ?: 'Sin nombre' }}</div>
                        <div class="text-xs text-muted">{{ $l->line?->name }} · {{ $l->created_at->diffForHumans() }}</div>
                    </div>
                    <span class="chip {{ $l->statusColor() }}">{{ $l->statusLabel() }}</span>
                </div>
                @if ($l->interest)<p class="text-sm text-muted mt-2 line-clamp-2">{{ $l->interest }}</p>@endif
                @if ($profile && $fields->isNotEmpty())
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs mt-2">
                        @foreach ($fields->take(4) as $f)
                            <dt class="text-muted">{{ $f->label }}</dt><dd class="truncate">{{ $l->data[$f->key] ?? '—' }}</dd>
                        @endforeach
                    </dl>
                @endif
            </a>
            <div class="mt-3 flex items-center justify-between">
                <span class="text-xs {{ $l->assignee ? 'text-muted' : 'text-pool font-semibold' }}">{{ $l->assignee?->name ?? 'En la bolsa' }}</span>
                @if ($l->isInPool())
                    <form method="POST" action="{{ route('leads.take', $l) }}">@csrf<button class="btn-pool btn-sm">Tomar</button></form>
                @endif
            </div>
        </div>
    @empty
        <div class="panel p-10 text-center text-sm text-muted">No hay leads con estos filtros.</div>
    @endforelse
</div>

<div class="mt-4">{{ $leads->links() }}</div>

<script>
function leadStatus(url, initial) {
    return {
        status: initial,
        previous: initial,
        saving: false,
        colors: @json(\App\Models\Lead::STATUS_COLORS),
        async save() {
            this.saving = true;
            try {
                const res = await fetch(url, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ status: this.status }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.error || 'No se pudo guardar el estado.');
                this.previous = this.status;
                Live.toast('Estado: ' + data.label);
            } catch (e) {
                this.status = this.previous;
                Live.toast(e.message, 'error');
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
@endsection
