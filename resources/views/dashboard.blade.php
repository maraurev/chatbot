@extends('layouts.app')
@section('title', 'Inicio')
@section('content')
@php $me = auth()->user(); @endphp
@if ((! $aiOk || ! $waOk) && $me->isAdmin())
    <div class="mb-6 rounded-xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900">
        <div class="font-semibold mb-1">Configuración pendiente</div>
        <ul class="list-disc pl-5 space-y-1">
            @unless ($aiOk)<li>Falta la API key / modelo de IA. <a class="underline" href="{{ route('settings.index', ['tab' => 'ia']) }}">Configurar IA</a></li>@endunless
            @unless ($waOk)<li>Ninguna línea de WhatsApp está conectada. <a class="underline" href="{{ route('lines.index') }}">Configurar líneas</a> · Mientras tanto puedes probar el bot en el <a class="underline" href="{{ route('simulator.index') }}">Simulador</a>.</li>@endunless
        </ul>
    </div>
@endif

<div class="grid grid-cols-2 lg:grid-cols-6 gap-4 mb-8">
    @foreach ([
        ['Leads ' . ($me->isAdmin() ? 'totales' : 'visibles'), $stats['leads_total'], null],
        ['Leads hoy', $stats['leads_hoy'], null],
        ['📥 En la bolsa', $stats['bolsa'], $stats['bolsa'] ? 'text-blue-700' : null],
        ['Requieren atención', $stats['atencion'], $stats['atencion'] ? 'text-red-700' : null],
        ['Ganados', $stats['ganados'], null],
        ['Conversaciones', $stats['conversaciones'], null],
    ] as [$label, $value, $color])
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="text-xs text-slate-500">{{ $label }}</div>
            <div class="text-2xl font-semibold mt-1 {{ $color }}">{{ $value }}</div>
        </div>
    @endforeach
</div>

@if ($usage)
    <div class="bg-white rounded-xl shadow-sm p-4 mb-8 text-sm flex flex-wrap gap-6 items-center">
        <div class="font-semibold">🧠 Consumo de IA este mes</div>
        <div><span class="text-slate-500">Respuestas de la IA:</span> {{ number_format($usage->requests) }}</div>
        <div><span class="text-slate-500">Tokens:</span> {{ number_format($usage->tokens) }}</div>
        <div><span class="text-slate-500">Mensajes hoy:</span> {{ number_format($mensajesHoy) }}</div>
        <a href="{{ route('lines.index') }}" class="text-emerald-700 hover:underline ml-auto">Ver por línea →</a>
    </div>
@endif

@if ($me->canAccess('leads'))
<div class="grid lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl shadow-sm p-5">
        <h2 class="font-semibold mb-4">Leads por estado</h2>
        @php $max = max(1, $porEstado->max() ?? 1); @endphp
        <div class="space-y-3">
            @foreach (\App\Models\Lead::STATUSES as $key => $label)
                <div>
                    <div class="flex justify-between text-sm mb-1"><span>{{ $label }}</span><span class="font-medium">{{ $porEstado[$key] ?? 0 }}</span></div>
                    <div class="h-2 bg-slate-100 rounded"><div class="h-2 rounded bg-emerald-500" style="width: {{ (($porEstado[$key] ?? 0) / $max) * 100 }}%"></div></div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-5 lg:col-span-2">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-semibold">Últimos leads</h2>
            <a href="{{ route('leads.index') }}" class="text-sm text-emerald-700 hover:underline">Ver todos →</a>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y">
            @forelse ($recientes as $l)
                <tr class="hover:bg-slate-50">
                    <td class="py-2"><a href="{{ route('leads.show', $l) }}" class="font-medium hover:underline">{{ $l->name ?: 'Sin nombre' }}</a><div class="text-xs text-slate-500">{{ $l->contact?->phone }}</div></td>
                    <td class="py-2 text-xs text-slate-600">{{ $l->line?->name }}</td>
                    <td class="py-2 text-xs">{!! $l->assignee ? e($l->assignee->name) : '<span class="text-blue-700">📥 Bolsa</span>' !!}</td>
                    <td class="py-2"><span class="text-xs rounded-full px-2 py-0.5 {{ $l->statusColor() }}">{{ $l->statusLabel() }}</span></td>
                    <td class="py-2 text-right text-xs text-slate-500">{{ $l->created_at->diffForHumans() }}</td>
                </tr>
            @empty
                <tr><td class="py-6 text-center text-slate-500">Aún no hay leads.@if ($me->canAccess('simulator')) Prueba el bot en el <a class="underline" href="{{ route('simulator.index') }}">Simulador</a>.@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
