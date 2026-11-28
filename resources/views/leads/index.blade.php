@extends('layouts.app')
@section('title', 'Leads')
@section('actions')
    <a href="{{ route('leads.export', request()->query()) }}" class="text-sm bg-white border rounded-lg px-3 py-2 hover:bg-slate-50">⬇️ Exportar CSV</a>
@endsection
@section('content')
<form class="bg-white rounded-xl shadow-sm p-4 mb-4 grid md:grid-cols-5 gap-3 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Buscar nombre, teléfono, interés..." class="border rounded-lg px-3 py-2 md:col-span-2">
    <select name="status" onchange="this.form.submit()" class="border rounded-lg px-3 py-2">
        <option value="">Todos los estados</option>
        @foreach (\App\Models\Lead::STATUSES as $k => $label)
            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>
        @endforeach
    </select>
    <div class="flex gap-2">
        <input type="date" name="desde" value="{{ request('desde') }}" class="border rounded-lg px-2 py-2 w-full" title="Desde">
        <input type="date" name="hasta" value="{{ request('hasta') }}" class="border rounded-lg px-2 py-2 w-full" title="Hasta">
    </div>
    <div class="flex gap-2">
        <button class="bg-slate-800 text-white rounded-lg px-4 py-2 flex-1">Filtrar</button>
        <a href="{{ route('leads.index') }}" class="border rounded-lg px-3 py-2">Limpiar</a>
    </div>
</form>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-500 text-xs uppercase">
            <tr>
                <th class="px-4 py-3">Cliente</th>
                <th class="px-4 py-3">Interés</th>
                @foreach ($fields->take(3) as $f)<th class="px-4 py-3">{{ $f->label }}</th>@endforeach
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3">Fecha</th>
            </tr>
        </thead>
        <tbody class="divide-y">
        @forelse ($leads as $l)
            <tr class="hover:bg-slate-50 cursor-pointer" onclick="location='{{ route('leads.show', $l) }}'">
                <td class="px-4 py-3">
                    <div class="font-medium">{{ $l->name ?: 'Sin nombre' }}</div>
                    <div class="text-xs text-slate-500">{{ $l->contact?->phone }} @if($l->contact?->channel === 'simulador')<span class="text-purple-600">(prueba)</span>@endif</div>
                </td>
                <td class="px-4 py-3 text-slate-600">{{ \Illuminate\Support\Str::limit($l->interest, 50) }}</td>
                @foreach ($fields->take(3) as $f)<td class="px-4 py-3 text-slate-600">{{ $l->data[$f->key] ?? '—' }}</td>@endforeach
                <td class="px-4 py-3" onclick="event.stopPropagation()">
                    <select x-data="leadStatus('{{ route('leads.status', $l) }}', '{{ $l->status }}')"
                            x-model="status" @change="save()"
                            :class="[colors[status], saving ? 'opacity-50' : '']"
                            class="text-xs font-medium rounded-full pl-2 pr-7 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-emerald-500">
                        @foreach (\App\Models\Lead::STATUSES as $k => $label)
                            <option value="{{ $k }}" class="bg-white text-slate-800">{{ $label }}</option>
                        @endforeach
                    </select>
                </td>
                <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">{{ $l->created_at->format('d/m/Y H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No hay leads con estos filtros.</td></tr>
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