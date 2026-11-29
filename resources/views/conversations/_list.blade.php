{{-- Lista de conversaciones. Parámetros: $items, $activeId (opcional) --}}
<ul id="conv-list" data-live="6000" data-live-keyed class="divide-y divide-line">
    @forelse ($items as $c)
        @php $last = $c->messages->first(); $on = isset($activeId) && $activeId === $c->id; @endphp
        <li data-key="c{{ $c->id }}" class="{{ $c->isInPool() ? 'is-pool' : '' }}">
            <a href="{{ route('conversations.show', $c) }}" @if ($on) aria-current="true" @endif
               class="flex items-start gap-3 px-4 py-3 {{ $on ? 'bg-brand-soft' : 'hover:bg-raised' }}">
                <span class="w-10 h-10 rounded-full bg-raised border border-line grid place-items-center font-bold shrink-0">{{ mb_strtoupper(mb_substr($c->contact->name ?: '#', 0, 1)) }}</span>
                <span class="min-w-0 flex-1">
                    <span class="flex items-baseline gap-2">
                        <span class="font-semibold truncate flex-1">{{ $c->contact->name ?: $c->contact->phone }}</span>
                        <span class="text-[11px] text-muted whitespace-nowrap">{{ $c->last_message_at?->diffForHumans(null, true, true) }}</span>
                    </span>
                    <span class="block text-sm text-muted truncate">{{ $last ? ($last->direction === 'out' ? 'Tú: ' : '') . $last->preview() : '' }}</span>
                    <span class="mt-1 flex flex-wrap gap-1">
                        @if ($c->line)<span class="chip-quiet !py-0">{{ $c->line->name }}</span>@endif
                        @if ($c->assignee)<span class="chip-brand !py-0">{{ $c->assignee->name }}</span>@else<span class="chip-pool !py-0">Bolsa</span>@endif
                        @unless ($c->bot_active)<span class="chip !py-0 bg-chat-agent text-ink">Bot pausado</span>@endunless
                        @if ($c->contact->channel === 'simulador')<span class="chip !py-0 bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300">Prueba</span>@endif
                    </span>
                </span>
            </a>
        </li>
    @empty
        <li class="px-6 py-14 text-center text-sm text-muted">No hay conversaciones con estos filtros.</li>
    @endforelse
</ul>
