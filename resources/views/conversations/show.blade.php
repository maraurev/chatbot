@extends('layouts.app')
@section('title', $conversation->contact->name ?: $conversation->contact->phone)
@section('actions')
    @php $me = auth()->user(); $canManage = $me->isAdmin() || (int) $conversation->assigned_user_id === (int) $me->id; @endphp
    <div class="flex flex-wrap gap-2">
        @if ($conversation->isInPool())
            <form method="POST" action="{{ route('conversations.take', $conversation) }}">
                @csrf
                <button class="text-sm rounded-lg px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white">📥 Tomar conversación</button>
            </form>
        @endif
        @if ($canManage)
            <form method="POST" action="{{ route('conversations.toggle', $conversation) }}">
                @csrf
                <button class="text-sm rounded-lg px-3 py-2 {{ $conversation->bot_active ? 'bg-sky-600 text-white' : 'bg-emerald-600 text-white' }}">
                    {{ $conversation->bot_active ? '👤 Pausar bot (atiendo yo)' : '🤖 Reactivar bot' }}
                </button>
            </form>
        @endif
    </div>
@endsection
@section('content')
@php $me = auth()->user(); @endphp
<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-5 space-y-4">
        <div class="text-sm text-slate-500 flex flex-wrap gap-x-4 gap-y-1">
            <span>{{ $conversation->contact->phone }}</span>
            <span>📱 {{ $conversation->line?->label() ?? 'Sin línea' }}</span>
            <span>
                @if ($conversation->assignee) 👤 {{ $conversation->assignee->name }}
                @else <span class="text-blue-700">📥 En la bolsa</span> @endif
            </span>
            @if ($conversation->bot_active) <span class="text-emerald-700">🤖 El bot está respondiendo</span>
            @else <span class="text-sky-700">👤 Atiende un humano (el bot no responde)</span> @endif
        </div>
        @include('conversations._messages', ['messages' => $conversation->messages])

        <form method="POST" action="{{ route('conversations.reply', $conversation) }}" enctype="multipart/form-data" class="space-y-2" x-data="{ fileName: '' }">
            @csrf
            <div class="flex gap-2">
                <textarea name="body" rows="2" placeholder="Escribe una respuesta como asesor..." class="flex-1 border rounded-lg px-3 py-2 text-sm">{{ old('body') }}</textarea>
                <div class="flex flex-col gap-2">
                    <label class="border rounded-lg px-3 py-2 text-sm cursor-pointer hover:bg-slate-50 text-center" title="Adjuntar archivo">
                        📎
                        <input type="file" name="file" class="hidden" accept=".{{ str_replace(',', ',.', \App\Support\Media::EXTENSIONS) }}" @change="fileName = $event.target.files[0]?.name || ''">
                    </label>
                    <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 py-2 text-sm">Enviar</button>
                </div>
            </div>
            <div x-show="fileName" x-cloak class="text-xs text-slate-600">📎 <span x-text="fileName"></span> <span class="text-slate-400">(el texto irá como pie del archivo)</span></div>
        </form>
        <p class="text-xs text-slate-500">
            El mensaje sale por la línea <strong>{{ $conversation->line?->name }}</strong>, que es el número al que escribió el cliente.
            @if ($conversation->isInPool() && ! $me->isAdmin()) Al responder, la conversación pasa a ser tuya. @endif
        </p>
        @if ($conversation->contact->channel === 'whatsapp' && ! $conversation->withinServiceWindow())
            <p class="text-xs text-amber-700">Pasaron más de 24 h desde el último mensaje del cliente: WhatsApp solo permite enviar plantillas aprobadas.</p>
        @endif
    </div>

    <div class="space-y-4">
        @if ($me->isAdmin())
            <form method="POST" action="{{ route('conversations.assign', $conversation) }}" class="bg-white rounded-xl shadow-sm p-5 text-sm space-y-2">
                @csrf
                <h2 class="font-semibold">Asignar asesor</h2>
                <select name="user_id" class="w-full border rounded-lg px-2 py-2">
                    <option value="">📥 Devolver a la bolsa</option>
                    @foreach ($sellers as $s)
                        <option value="{{ $s->id }}" @selected((int) $conversation->assigned_user_id === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
                <button class="w-full border rounded-lg px-3 py-2 hover:bg-slate-50">Asignar</button>
                <p class="text-xs text-slate-500">Solo aparecen los asesores de esta línea y los administradores.</p>
            </form>
        @endif

        <div class="bg-white rounded-xl shadow-sm p-5 text-sm">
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
                    @if ($me->canAccess('leads'))
                        <a href="{{ route('leads.show', $lead) }}" class="inline-block mt-2 text-emerald-700 hover:underline">Ver / editar lead →</a>
                    @endif
                </div>
            @else
                <p class="text-slate-500">El bot aún no registró un lead para este contacto en esta línea.</p>
            @endif
        </div>
    </div>
</div>
@endsection
