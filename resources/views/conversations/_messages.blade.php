{{-- Hilo de mensajes. Parámetros opcionales: $liveId (id de la región en vivo), $height --}}
@php $liveId = $liveId ?? 'chat-messages'; $height = $height ?? 'h-[60vh]'; @endphp
<div id="{{ $liveId }}" data-live="3000" data-live-keyed
     class="{{ $height }} overflow-y-auto scroll-thin bg-chat px-3 sm:px-5 py-4 space-y-1.5" x-init="$el.scrollTop = $el.scrollHeight">
    @forelse ($messages as $m)
        @php
            $out = $m->direction === 'out';
            $bubble = ! $out ? 'bg-chat-in rounded-tl-sm' : ($m->sender === 'agente' ? 'bg-chat-agent rounded-tr-sm' : 'bg-chat-out rounded-tr-sm');
        @endphp
        <div data-key="m{{ $m->id }}" class="flex {{ $out ? 'justify-end' : 'justify-start' }}">
            <div class="max-w-[85%] sm:max-w-[75%] rounded-2xl px-3.5 py-2 text-[15px] leading-snug shadow-sm {{ $bubble }}">
                @if ($m->isMedia())
                    @include('conversations._media', ['m' => $m])
                @endif
                @if (trim((string) $m->body) !== '')
                    <div class="whitespace-pre-line break-words">{{ $m->body }}</div>
                @endif
                <div class="text-[11px] text-muted mt-1 flex justify-end gap-1.5">
                    @if ($m->sender === 'agente')<span>{{ $m->user?->name ?? 'Asesor' }}</span>@elseif ($m->sender === 'bot')<span>Bot</span>@endif
                    <span class="tabular-nums">{{ $m->created_at->format('d/m H:i') }}</span>
                    @if ($m->status === 'error')<span class="text-danger font-semibold" title="{{ $m->error }}">no enviado</span>@endif
                </div>
            </div>
        </div>
    @empty
        <div class="h-full grid place-items-center text-sm text-muted">Aún no hay mensajes.</div>
    @endforelse
</div>
