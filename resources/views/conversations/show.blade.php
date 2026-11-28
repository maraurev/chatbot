@extends('layouts.app')
@section('title', $conversation->contact->name ?: $conversation->contact->phone)
@section('actions')
    <form method="POST" action="{{ route('conversations.toggle', $conversation) }}">
        @csrf
        <button class="text-sm rounded-lg px-3 py-2 {{ $conversation->bot_active ? 'bg-sky-600 text-white' : 'bg-emerald-600 text-white' }}">
            {{ $conversation->bot_active ? '👤 Tomar conversación (pausar bot)' : '🤖 Reactivar bot' }}
        </button>
    </form>
@endsection
@section('content')
<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-5 space-y-4">
        <div class="text-sm text-slate-500">
            {{ $conversation->contact->phone }} ·
            @if ($conversation->bot_active) <span class="text-emerald-700">🤖 El bot está respondiendo</span>
            @else <span class="text-sky-700">👤 Atiende un humano (el bot no responde)</span> @endif
        </div>
        @include('conversations._messages', ['messages' => $conversation->messages])

        <form method="POST" action="{{ route('conversations.reply', $conversation) }}" class="flex gap-2">
            @csrf
            <textarea name="body" rows="2" required placeholder="Escribe una respuesta como asesor..." class="flex-1 border rounded-lg px-3 py-2 text-sm"></textarea>
            <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 text-sm">Enviar</button>
        </form>
        @if ($conversation->contact->channel === 'whatsapp' && ! $conversation->withinServiceWindow())
            <p class="text-xs text-amber-700">Pasaron más de 24 h desde el último mensaje del cliente: WhatsApp solo permite enviar plantillas aprobadas.</p>
        @endif
    </div>

    <div class="bg-white rounded-xl shadow-sm p-5 h-fit text-sm">
        <h2 class="font-semibold mb-3">Lead</h2>
        @if ($lead)
            <div class="space-y-2">
                <div><span class="text-xs rounded-full px-2 py-0.5 {{ $lead->statusColor() }}">{{ $lead->statusLabel() }}</span></div>
                <div><span class="text-slate-500">Nombre:</span> {{ $lead->name ?: '—' }}</div>
                <div><span class="text-slate-500">Interés:</span> {{ $lead->interest ?: '—' }}</div>
                @foreach ((array) $lead->data as $k => $v)
                    <div><span class="text-slate-500">{{ $k }}:</span> {{ $v }}</div>
                @endforeach
                @if ($lead->summary)<div class="pt-2 border-t text-slate-600">{{ $lead->summary }}</div>@endif
                <a href="{{ route('leads.show', $lead) }}" class="inline-block mt-2 text-emerald-700 hover:underline">Ver / editar lead →</a>
            </div>
        @else
            <p class="text-slate-500">El bot aún no registró un lead para este contacto.</p>
        @endif
    </div>
</div>
@endsection
