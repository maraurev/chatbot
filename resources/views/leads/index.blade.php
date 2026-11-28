@extends('layouts.app')
@section('title', 'Leads')
@section('actions')
    <a href="{{ route('leads.export', request()->query()) }}" class="text-sm bg-white border rounded-lg px-3 py-2 hover:bg-slate-50">⬇️ Exportar CSV</a>
@endsection
@section('content')
@php
    $me = auth()->user();
    $tab = $profile ? $profile->id : 'todos';
    $vista = request('vista', 'todos');
    $keep = request()->except(['page', 'vista']);
@endphp

{{-- Pestañas: una por perfil + "Todos" --}}
<div class="flex flex-wrap gap-1 border-b border-slate-200 mb-4">
    @foreach ($profiles as $p)
        <a href="{{ route('leads.index', ['perfil' => $p->id]) }}"
           class="px-4 py-2 text-sm rounded-t-lg -mb-px border {{ $tab === $p->id ? 'bg-white border-slate-200 border-b-white font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            {{ $p->name }} <span class="text-xs text-slate-400">{{ $counts[$p->id] ?? 0 }}</span>
        </a>
    @endforeach
    <a href="{{ route('leads.index', ['perfil' => 'todos']) }}"
       class="px-4 py-2 text-sm rounded-t-lg -mb-px border {{ $tab === 'todos' ? 'bg-white border-slate-200 border-b-white font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
        Todos <span class="text-xs text-slate-400">{{ $totalCount }}</span>
    </a>
</div>

{{-- Vista: todos / mis leads / bolsa --}}
<div class="flex flex-wrap gap-2 mb-4 text-sm">
    @foreach (['todos' => 'Todos', 'mios' => '👤 Mis leads', 'bolsa' => '📥 Bolsa'] as $k => $label)
        <a href="{{ route('leads.index', $keep + ['vista' => $k]) }}"
           class="rounded-full px-3 py-1 {{ $vista === $k ? 'bg-slate-800 text-white' : 'bg-white border hover:bg-slate-50' }}">
            {{ $label }}@if ($k === 'bolsa' && $poolCount) <span class="ml-1 text-xs bg-blue-500 text-white rounded-full px-1.5">{{ $poolCount }}</span>@endif
        </a>
    @endforeach
</div>

<form class="bg-white rounded-xl shadow-sm p-4 mb-4 flex flex-wrap gap-3 text-sm">
    <input type="hidden" name="perfil" value="{{ $tab }}">
    <input type="hidden" name="vista" value="{{ $vista }}">
    <input name="q" value="{{ request('q') }}" placeholder="Buscar nombre, teléfono, interés..." class="border rounded-lg px-3 py-2 flex-1 min-w-[200px]">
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
    <select name="status" onchange="this.form.submit()" class="border rounded-lg px-3 py-2">
        <option value="">Todos los estados</option>
        @foreach (\App\Models\Lead::STATUSES as $k => $label)
            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="date" name="desde" value="{{ request('desde') }}" class="border rounded-lg px-2 py-2" title="Desde">
    <input type="date" name="hasta" value="{{ request('hasta') }}" class="border rounded-lg px-2 py-2" title="Hasta">
    <button class="bg-slate-800 text-white rounded-lg px-4 py-2">Filtrar</button>
    <a href="{{ route('leads.index', ['perfil' => $tab]) }}" class="border rounded-lg px-3 py-2">Limpiar</a>
</form>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-500 text-xs uppercase">
            <tr>
                <th class="px-4 py-3">Cliente</th>
                <th class="px-4 py-3">Línea</th>
                @if ($profile)
                    @foreach ($fields as $f)<th class="px-4 py-3">{{ $f->label }}</th>@endforeach
                @else
                    <th class="px-4 py-3">Perfil</th>
                @endif
                <th class="px-4 py-3">Interés</th>
                <th class="px-4 py-3">Asesor</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3">Fecha</th>
            </tr>
        </thead>
        <tbody class="divide-y">
        @forelse ($leads as $l)
            @php $mine = $me->isAdmin() || (int) $l->assigned_user_id === (int) $me->id; @endphp
            <tr class="hover:bg-slate-50 cursor-pointer {{ $l->isInPool() ? 'bg-blue-50/40' : '' }}" onclick="location='{{ route('leads.show', $l) }}'">
                <td class="px-4 py-3">
                    <div class="font-medium">{{ $l->name ?: 'Sin nombre' }}</div>
                    <div class="text-xs text-slate-500">{{ $l->contact?->phone }} @if($l->contact?->channel === 'simulador')<span class="text-purple-600">(prueba)</span>@endif</div>
                </td>
                <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">{{ $l->line?->name ?? '—' }}</td>
                @if ($profile)
                    @foreach ($fields as $f)<td class="px-4 py-3 text-slate-600">{{ $l->data[$f->key] ?? '—' }}</td>@endforeach
                @else
                    <td class="px-4 py-3 text-xs text-slate-600">{{ $l->profile?->name ?? '—' }}</td>
                @endif
                <td class="px-4 py-3 text-slate-600">{{ \Illuminate\Support\Str::limit($l->interest, 50) }}</td>
                <td class="px-4 py-3 whitespace-nowrap" onclick="event.stopPropagation()">
                    @if ($l->assignee)
                        <span class="text-xs">{{ $l->assignee->name }}</span>
                    @else
                        <form method="POST" action="{{ route('leads.take', $l) }}">
                            @csrf
                            <button class="text-xs bg-blue-600 hover:bg-blue-700 text-white rounded-full px-3 py-1">📥 Tomar</button>
                        </form>
                    @endif
                </td>
                <td class="px-4 py-3" onclick="event.stopPropagation()">
                    @if ($mine)
                        <select x-data="leadStatus('{{ route('leads.status', $l) }}', '{{ $l->status }}')"
                                x-model="status" @change="save()"
                                :class="[colors[status], saving ? 'opacity-50' : '']"
                                class="text-xs font-medium rounded-full pl-2 pr-7 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-emerald-500">
                            @foreach (\App\Models\Lead::STATUSES as $k => $label)
                                <option value="{{ $k }}" class="bg-white text-slate-800">{{ $label }}</option>
                            @endforeach
                        </select>
                    @else
                        <span class="text-xs rounded-full px-2 py-0.5 whitespace-nowrap {{ $l->statusColor() }}">{{ $l->statusLabel() }}</span>
                    @endif
                </td>
                <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">{{ $l->created_at->format('d/m/Y H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="12" class="px-4 py-10 text-center text-slate-500">No hay leads con estos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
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
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({ status: this.status }),
                });
                if (!res.ok) throw new Error(res.status);
                this.previous = this.status;
            } catch (e) {
                this.status = this.previous;
                alert('No se pudo guardar el estado. Intenta de nuevo.');
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
@endsection
