@extends('layouts.app')
@section('title', $conversation->contact->name ?: $conversation->contact->phone)
@section('actions')
    <a href="{{ route('conversations.index') }}" class="btn-quiet btn-sm lg:hidden"><x-icon name="back" class="w-4 h-4"/> Chats</a>
@endsection
@section('content')
@php
    $me = auth()->user();
    $canManage = $me->isAdmin() || (int) $conversation->assigned_user_id === (int) $me->id;
    $windowClosed = $conversation->contact->channel === 'whatsapp' && ! $conversation->withinServiceWindow();
@endphp
<div class="grid lg:grid-cols-[340px_1fr] xl:grid-cols-[340px_1fr_300px] gap-6 items-start">
    <section class="panel overflow-hidden hidden lg:block lg:sticky lg:top-24 max-h-[calc(100dvh-8rem)] overflow-y-auto scroll-thin">
        @include('conversations._list', ['items' => $list, 'activeId' => $conversation->id])
    </section>

    <section class="panel overflow-hidden flex flex-col">
        <div id="conv-head" data-live="5000" class="px-4 sm:px-5 py-3 border-b border-line flex flex-wrap items-center gap-2">
            <div class="flex-1 min-w-0">
                <div class="font-semibold truncate">{{ $conversation->contact->phone }}</div>
                <div class="flex flex-wrap gap-1 mt-1">
                    <span class="chip-quiet !py-0">{{ $conversation->line?->label() ?? 'Sin línea' }}</span>
                    @if ($conversation->assignee)<span class="chip-brand !py-0">{{ $conversation->assignee->name }}</span>@else<span class="chip-pool !py-0">En la bolsa</span>@endif
                    <span class="chip !py-0 {{ $conversation->bot_active ? 'bg-brand-soft text-brand' : 'bg-chat-agent text-ink' }}">{{ $conversation->bot_active ? 'Responde el bot' : 'Atiende una persona' }}</span>
                </div>
            </div>
            @if ($conversation->isInPool())
                <form method="POST" action="{{ route('conversations.take', $conversation) }}">@csrf<button class="btn-pool btn-sm">Tomar</button></form>
            @endif
            @if ($canManage)
                <form method="POST" action="{{ route('conversations.toggle', $conversation) }}">
                    @csrf
                    <button class="btn-quiet btn-sm" title="{{ $conversation->bot_active ? 'El bot deja de responder y atiendes tú' : 'El bot vuelve a responder' }}">
                        <x-icon :name="$conversation->bot_active ? 'pause' : 'play'" class="w-4 h-4"/>{{ $conversation->bot_active ? 'Pausar bot' : 'Reactivar bot' }}
                    </button>
                </form>
            @endif
        </div>

        @include('conversations._messages', ['messages' => $conversation->messages, 'height' => 'h-[calc(100dvh-20rem)] min-h-[320px]'])

        <form method="POST" action="{{ route('conversations.reply', $conversation) }}" enctype="multipart/form-data"
              class="border-t border-line p-3 space-y-2" x-data="{ fileName: '', text: @js(old('body', '')) }" @live-load.document="fileName = ''">
            @csrf
            @if ($windowClosed)
                <p class="alert-warn !py-2 text-sm">Pasaron más de 24 horas desde el último mensaje del cliente: WhatsApp solo permite enviarle plantillas aprobadas.</p>
            @endif
            <div x-show="fileName" x-cloak class="flex items-center gap-2 text-sm">
                <span class="chip-quiet"><x-icon name="clip" class="w-3.5 h-3.5"/><span x-text="fileName"></span></span>
                <button type="button" class="text-muted hover:text-danger text-xs" @click="fileName = ''; $refs.file.value = ''">Quitar</button>
                <span class="text-xs text-muted">El texto irá como pie del archivo.</span>
            </div>
            <div class="flex items-end gap-2">
                <label class="btn-quiet !px-3 cursor-pointer" title="Adjuntar archivo">
                    <x-icon name="clip" class="w-5 h-5"/><span class="sr-only">Adjuntar archivo</span>
                    <input x-ref="file" type="file" name="file" class="hidden" accept=".{{ str_replace(',', ',.', \App\Support\Media::EXTENSIONS) }}" @change="fileName = $event.target.files[0]?.name || ''">
                </label>
                <textarea name="body" rows="1" x-model="text" placeholder="Escribe un mensaje" aria-label="Mensaje"
                          class="flex-1 px-3 py-2.5 resize-none max-h-40" x-init="$watch('text', () => { $el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px' })"
                          @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit(); }">{{ old('body') }}</textarea>
                <button class="btn-primary !px-3.5" :disabled="!text.trim() && !fileName" aria-label="Enviar"><x-icon name="send" class="w-5 h-5"/></button>
            </div>
            <p class="text-[11px] text-muted">
                Sale por {{ $conversation->line?->name }}, el número al que escribió el cliente. Enter envía, Shift+Enter hace un salto de línea.
                @if ($conversation->isInPool() && ! $me->isAdmin()) Al responder, la conversación pasa a ser tuya. @endif
            </p>
        </form>
    </section>

    <aside class="space-y-6 xl:sticky xl:top-24">
        @if ($me->isAdmin())
            <form method="POST" action="{{ route('conversations.assign', $conversation) }}" class="panel panel-pad space-y-2">
                @csrf
                <h2 class="font-bold">Asesor</h2>
                <select name="user_id" class="w-full px-3 py-2" aria-label="Asignar a">
                    <option value="">Devolver a la bolsa</option>
                    @foreach ($sellers as $s)<option value="{{ $s->id }}" @selected((int) $conversation->assigned_user_id === $s->id)>{{ $s->name }}</option>@endforeach
                </select>
                <button class="btn-quiet w-full">Asignar</button>
                <p class="hint">Asesores de esta línea y administradores.</p>
            </form>
        @endif

        <section id="conv-lead" data-live="6000" class="panel panel-pad text-sm">
            <h2 class="font-bold mb-3">Lead</h2>
            @if ($lead)
                <div class="space-y-2">
                    <span class="chip {{ $lead->statusColor() }}">{{ $lead->statusLabel() }}</span>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 mt-2">
                        <dt class="text-muted">Nombre</dt><dd>{{ $lead->name ?: '—' }}</dd>
                        <dt class="text-muted">Interés</dt><dd>{{ $lead->interest ?: '—' }}</dd>
                        @foreach ((array) $lead->data as $k => $v)
                            <dt class="text-muted">{{ str_replace('_', ' ', $k) }}</dt><dd>{{ $v }}</dd>
                        @endforeach
                    </dl>
                    @if ($lead->summary)<p class="pt-3 mt-2 border-t border-line text-muted">{{ $lead->summary }}</p>@endif
                    @if ($me->canAccess('leads'))<a href="{{ route('leads.show', $lead) }}" class="link inline-block mt-2">Ver y editar el lead</a>@endif
                </div>
            @else
                <p class="text-muted">El bot aún no registró un lead para este cliente en esta línea.</p>
            @endif
        </section>
    </aside>
</div>
@endsection
