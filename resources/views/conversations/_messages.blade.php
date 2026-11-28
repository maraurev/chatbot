<div class="space-y-2 max-h-[60vh] overflow-y-auto bg-[#efeae2] rounded-lg p-3" x-init="$el.scrollTop = $el.scrollHeight">
    @forelse ($messages as $m)
        <div class="flex {{ $m->direction === 'in' ? 'justify-start' : 'justify-end' }}">
            <div class="max-w-[80%] rounded-lg px-3 py-2 text-sm shadow-sm {{ $m->direction === 'in' ? 'bg-white' : ($m->sender === 'agente' ? 'bg-sky-100' : 'bg-[#d9fdd3]') }}">
                @if ($m->isMedia())
                    @include('conversations._media', ['m' => $m])
                @endif
                @if (trim((string) $m->body) !== '')
                    <div class="whitespace-pre-line">{{ $m->body }}</div>
                @endif
                <div class="text-[10px] text-slate-500 mt-1 text-right">
                    {{ $m->sender === 'agente' ? '👤 ' . ($m->user?->name ?? 'Asesor') : ($m->sender === 'bot' ? '🤖 Bot' : '') }}
                    {{ $m->created_at->format('d/m H:i') }}
                    @if ($m->status === 'error')<span class="text-red-600" title="{{ $m->error }}">⚠ no enviado</span>@endif
                </div>
            </div>
        </div>
    @empty
        <div class="text-center text-sm text-slate-500 py-6">Sin mensajes.</div>
    @endforelse
</div>
