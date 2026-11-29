@extends('layouts.app')
@section('title', 'Inicio')
@section('content')
@php $me = auth()->user(); @endphp

@if ((! $aiOk || ! $waOk) && $me->isAdmin())
    <div class="alert-warn mb-6 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-6">
        <span class="font-semibold">Falta configurar:</span>
        @unless ($aiOk)<a class="link" href="{{ route('settings.index', ['tab' => 'ia']) }}">la inteligencia artificial</a>@endunless
        @unless ($waOk)<a class="link" href="{{ route('lines.index') }}">una línea de WhatsApp conectada</a>@endunless
        @unless ($waOk)<span class="text-muted text-sm sm:ml-auto">Mientras tanto, prueba el bot en el <a class="link" href="{{ route('simulator.index') }}">simulador</a>.</span>@endunless
    </div>
@endif

@if ($me->canAccess('leads'))
    {{-- Lo primero: quién está esperando --}}
    <section id="dash-pool" data-live="8000" class="panel is-pool mb-6 overflow-hidden">
        <div class="px-4 sm:px-6 pt-5 pb-3 flex items-baseline gap-3">
            <h2 class="text-lg font-bold">
                @if ($pool->isEmpty()) Nadie espera en la bolsa
                @else {{ $stats['bolsa'] }} {{ $stats['bolsa'] === 1 ? 'cliente espera que alguien lo tome' : 'clientes esperan que alguien los tome' }}
                @endif
            </h2>
            @if ($stats['bolsa'] > $pool->count())
                <a href="{{ route('leads.index', ['perfil' => 'todos', 'vista' => 'bolsa']) }}" class="link text-sm ml-auto">Ver toda la bolsa</a>
            @endif
        </div>
        @if ($pool->isEmpty())
            <p class="px-4 sm:px-6 pb-5 text-sm text-muted">Cuando el bot registre un cliente nuevo en tus líneas aparecerá aquí para que lo tomes.</p>
        @else
            <ul class="divide-y divide-line border-t border-line">
                @foreach ($pool as $l)
                    <li class="px-4 sm:px-6 py-3 flex flex-wrap items-center gap-x-4 gap-y-1">
                        <a href="{{ route('leads.show', $l) }}" class="min-w-0 flex-1 basis-56">
                            <span class="font-semibold">{{ $l->name ?: 'Sin nombre' }}</span>
                            <span class="text-muted text-sm">{{ $l->interest ? ' — ' . \Illuminate\Support\Str::limit($l->interest, 60) : '' }}</span>
                        </a>
                        <span class="text-xs text-muted">{{ $l->line?->name }}</span>
                        <span class="text-xs tabular-nums {{ $l->created_at->lt(now()->subMinutes(30)) ? 'text-danger font-semibold' : 'text-muted' }}" title="Tiempo esperando">espera {{ $l->created_at->diffForHumans(null, true) }}</span>
                        <form method="POST" action="{{ route('leads.take', $l) }}">
                            @csrf
                            <button class="btn-pool btn-sm">Tomar</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif

{{-- Números del día --}}
<section id="dash-stats" data-live="15000" class="panel grid grid-cols-2 md:grid-cols-4 {{ $usage ? 'xl:grid-cols-5' : '' }} divide-line mb-6
         [&>div]:p-4 sm:[&>div]:p-5 [&>div:nth-child(odd)]:border-r md:[&>div]:border-r md:[&>div:last-child]:border-r-0 [&>div:nth-child(-n+2)]:border-b md:[&>div]:border-b-0">
    <div>
        <div class="text-sm text-muted">Leads hoy</div>
        <div class="text-3xl font-extrabold tabular-nums mt-1">{{ $stats['leads_hoy'] }}</div>
        <div class="text-xs text-muted mt-1">{{ $stats['leads_total'] }} en total</div>
    </div>
    <div>
        <div class="text-sm text-muted">Requieren atención</div>
        <div class="text-3xl font-extrabold tabular-nums mt-1 {{ $stats['atencion'] ? 'text-danger' : '' }}">{{ $stats['atencion'] }}</div>
        <div class="text-xs text-muted mt-1">el bot los derivó</div>
    </div>
    <div>
        <div class="text-sm text-muted">Ganados</div>
        <div class="text-3xl font-extrabold tabular-nums mt-1 text-brand">{{ $stats['ganados'] }}</div>
        <div class="text-xs text-muted mt-1">ventas o reservas cerradas</div>
    </div>
    <div>
        <div class="text-sm text-muted">Conversaciones</div>
        <div class="text-3xl font-extrabold tabular-nums mt-1">{{ $stats['conversaciones'] }}</div>
        @if (! is_null($mensajesHoy))<div class="text-xs text-muted mt-1">{{ $mensajesHoy }} mensajes hoy</div>@endif
    </div>
    @if ($usage)
        <div class="col-span-2 md:col-span-4 xl:col-span-1 !border-r-0 border-t xl:border-t-0">
            <div class="text-sm text-muted">IA este mes</div>
            <div class="text-3xl font-extrabold tabular-nums mt-1">{{ number_format($usage->requests) }}</div>
            <div class="text-xs text-muted mt-1">respuestas, {{ number_format($usage->tokens) }} tokens. <a href="{{ route('lines.index') }}" class="link">Ver por línea</a></div>
        </div>
    @endif
</section>

@if ($me->canAccess('leads'))
<div id="dash-recent" data-live="15000" class="grid lg:grid-cols-3 gap-6">
    <section class="panel panel-pad">
        <h2 class="font-bold mb-4">Leads por estado</h2>
        @php $total = max(1, $porEstado->sum()); @endphp
        <div class="flex h-2.5 rounded-full overflow-hidden bg-raised mb-4" role="img" aria-label="Distribución de leads por estado">
            @foreach (\App\Models\Lead::STATUSES as $key => $label)
                @if (($porEstado[$key] ?? 0) > 0)
                    <div class="{{ \App\Models\Lead::STATUS_COLORS[$key] }} !bg-current" style="width: {{ ($porEstado[$key] / $total) * 100 }}%"></div>
                @endif
            @endforeach
        </div>
        <ul class="space-y-2 text-sm">
            @foreach (\App\Models\Lead::STATUSES as $key => $label)
                <li class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full {{ \App\Models\Lead::STATUS_COLORS[$key] }} !bg-current"></span>
                    <a href="{{ route('leads.index', ['perfil' => 'todos', 'status' => $key]) }}" class="flex-1 hover:underline">{{ $label }}</a>
                    <span class="tabular-nums font-semibold">{{ $porEstado[$key] ?? 0 }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="panel lg:col-span-2 overflow-hidden">
        <div class="px-4 sm:px-6 pt-5 pb-3 flex items-baseline">
            <h2 class="font-bold flex-1">Últimos leads</h2>
            <a href="{{ route('leads.index') }}" class="link text-sm">Ver todos</a>
        </div>
        <ul class="divide-y divide-line border-t border-line">
            @forelse ($recientes as $l)
                <li class="{{ $l->isInPool() ? 'is-pool' : '' }}">
                    <a href="{{ route('leads.show', $l) }}" class="px-4 sm:px-6 py-3 flex flex-wrap items-center gap-x-4 gap-y-1 hover:bg-raised">
                        <span class="min-w-0 flex-1 basis-48">
                            <span class="font-medium block truncate">{{ $l->name ?: 'Sin nombre' }}</span>
                            <span class="text-xs text-muted">{{ $l->contact?->phone }} · {{ $l->line?->name }}</span>
                        </span>
                        <span class="text-xs {{ $l->assignee ? 'text-muted' : 'text-pool font-semibold' }}">{{ $l->assignee?->name ?? 'En la bolsa' }}</span>
                        <span class="chip {{ $l->statusColor() }}">{{ $l->statusLabel() }}</span>
                        <span class="text-xs text-muted w-24 text-right">{{ $l->created_at->diffForHumans() }}</span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-10 text-center text-sm text-muted">Aún no hay leads.@if ($me->canAccess('simulator')) Prueba el bot en el <a class="link" href="{{ route('simulator.index') }}">simulador</a>.@endif</li>
            @endforelse
        </ul>
    </section>
</div>
@endif
@endsection
