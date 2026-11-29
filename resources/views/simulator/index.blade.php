@extends('layouts.app')
@section('title', 'Simulador del bot')
@section('actions')
    @if ($line)
        <form method="POST" action="{{ route('simulator.reset') }}">
            @csrf
            <input type="hidden" name="linea" value="{{ $line->id }}">
            <button class="btn-quiet btn-sm">Reiniciar conversación</button>
        </form>
    @endif
@endsection
@section('content')
@if (! $line)
    <div class="panel p-8 text-center text-sm text-muted">
        No tienes ninguna línea activa asignada. @if (auth()->user()->isAdmin())Crea una en <a href="{{ route('lines.index') }}" class="text-brand underline">Líneas WhatsApp</a>.@else Pide al administrador que te asigne una línea.@endif
    </div>
@else
<div class="flex flex-wrap items-center gap-3 mb-4 text-sm">
    <span class="text-muted">Probar como si el cliente escribiera a:</span>
    <form>
        <select name="linea" onchange="this.form.submit()" class="border rounded-lg px-3 py-2 bg-surface">
            @foreach ($lines as $l)
                <option value="{{ $l->id }}" @selected($l->id === $line->id)>{{ $l->name }} — perfil {{ $l->profile?->name ?? '(sin perfil)' }}</option>
            @endforeach
        </select>
    </form>
    @unless ($line->bot_active)<span class="text-xs text-pool">⚠ El bot está apagado en esta línea: no responderá.</span>@endunless
</div>
<p class="text-sm text-muted mb-4">Habla con el bot como si fueras un cliente. Usa la misma IA, perfil, catálogo y reglas que en WhatsApp. Los leads de prueba se guardan marcados como <span class="text-violet-600 dark:text-violet-300">(prueba)</span> y asignados a ti.</p>
<div class="grid lg:grid-cols-3 gap-6"
     x-data="simulator({{ Js::from($history) }}, {{ Js::from($lead ? ['name' => $lead->name, 'interest' => $lead->interest, 'status' => $lead->statusLabel(), 'data' => $lead->data, 'summary' => $lead->summary] : null) }}, {{ $conversation->bot_active ? 'true' : 'false' }})">
    <div class="lg:col-span-2 panel overflow-hidden flex flex-col h-[70vh]">
        <div class="px-4 py-3 border-b border-line flex items-center gap-3">
            <span class="w-9 h-9 rounded-full bg-brand text-brand-ink grid place-items-center"><x-icon name="bot" class="w-5 h-5"/></span>
            <span class="min-w-0">
                <span class="block font-semibold truncate">{{ \App\Models\Setting::get('company_name') }}</span>
                <span class="block text-xs text-muted">Escribe como si fueras el cliente de {{ $line->name }}</span>
            </span>
        </div>
        <div x-ref="box" class="flex-1 overflow-y-auto scroll-thin bg-chat px-3 sm:px-5 py-4 space-y-1.5">
            <template x-for="(m, i) in messages" :key="i">
                <div class="flex" :class="m.dir === 'in' ? 'justify-end' : 'justify-start'">
                    <div class="max-w-[85%] sm:max-w-[75%] rounded-2xl px-3.5 py-2 text-[15px] leading-snug shadow-sm"
                         :class="m.dir === 'in' ? 'bg-chat-out rounded-tr-sm' : 'bg-chat-in rounded-tl-sm'">
                        <template x-if="m.type && m.type !== 'text'">
                            <div class="mb-1">
                                <template x-if="!m.url"><div class="text-xs italic text-muted">enviando archivo…</div></template>
                                <template x-if="m.url && (m.type === 'image' || m.type === 'sticker')"><a :href="m.url" target="_blank"><img :src="m.url" class="rounded max-h-56 max-w-full"></a></template>
                                <template x-if="m.url && m.type === 'audio'"><audio controls preload="none" :src="m.url" class="max-w-full"></audio></template>
                                <template x-if="m.url && m.type === 'video'"><video controls preload="none" :src="m.url" class="rounded max-h-56 max-w-full"></video></template>
                                <template x-if="m.url && m.type === 'document'"><a :href="m.url" target="_blank" class="flex items-center gap-2 bg-surface/70 border rounded px-2 py-1.5 hover:bg-surface">📄 <span class="truncate" x-text="m.name"></span></a></template>
                                <div x-show="m.transcript" class="mt-1 text-xs text-muted italic border-l-2 border-line pl-2"
                                     x-text="(m.type === 'audio' ? 'Transcripción: ' : '👁 La IA vio: ') + m.transcript"></div>
                                <div x-show="m.error" class="mt-1 text-[10px] text-pool" :title="m.error">⚠ La IA no pudo procesar este archivo</div>
                            </div>
                        </template>
                        <div class="whitespace-pre-line" x-show="m.body" x-html="format(m.body)"></div>
                    </div>
                </div>
            </template>
            <div x-show="loading" x-cloak class="flex justify-start"><div class="bg-chat-in rounded-2xl rounded-tl-sm px-3.5 py-2 text-sm text-muted">escribiendo…</div></div>
            <div x-show="!botActive" x-cloak class="text-center text-xs text-ink bg-chat-agent rounded-lg py-2">El bot derivó la conversación a un humano y ya no responderá. Reinicia para seguir probando.</div>
        </div>
        <form @submit.prevent="send" class="p-3 border-t border-line space-y-2">
            <div x-show="file" x-cloak class="text-xs text-muted flex items-center gap-2">
                <span x-text="file?.name"></span>
                <button type="button" @click="clearFile()" class="text-danger">✕</button>
                <span class="text-muted">(puedes escribir un texto para acompañarlo)</span>
            </div>
            <div class="flex gap-2">
                <label class="btn-quiet !px-3 cursor-pointer" title="Enviar nota de voz, imagen o documento como cliente">
                    <x-icon name="clip" class="w-5 h-5"/><span class="sr-only">Adjuntar archivo</span>
                    <input type="file" x-ref="file" class="hidden" accept=".{{ str_replace(',', ',.', \App\Support\Media::EXTENSIONS) }}" @change="file = $event.target.files[0] || null">
                </label>
                <input x-model="text" :disabled="loading" placeholder="Escribe como cliente" aria-label="Mensaje" class="flex-1 px-3 py-2.5" autofocus>
                <button :disabled="loading || (!text.trim() && !file)" class="btn-primary !px-3.5" aria-label="Enviar"><x-icon name="send" class="w-5 h-5"/></button>
            </div>
        </form>
    </div>

    <div class="panel p-5 text-sm h-fit">
        <h2 class="font-semibold mb-3">Lead capturado (en vivo)</h2>
        <template x-if="!lead"><p class="text-muted">Todavía no hay datos. Cuando muestres interés el bot empezará a registrarlos.</p></template>
        <template x-if="lead">
            <div class="space-y-1.5">
                <div><span class="text-muted">Estado:</span> <span x-text="lead.status"></span></div>
                <div><span class="text-muted">Nombre:</span> <span x-text="lead.name || '—'"></span></div>
                <div><span class="text-muted">Interés:</span> <span x-text="lead.interest || '—'"></span></div>
                <template x-for="(v, k) in (lead.data || {})" :key="k">
                    <div><span class="text-muted" x-text="k + ':'"></span> <span x-text="v"></span></div>
                </template>
                <div x-show="lead.summary" class="pt-2 border-t text-muted" x-text="lead.summary"></div>
            </div>
        </template>
        <p x-show="error" x-text="error" class="mt-3 text-danger text-xs"></p>
    </div>
</div>

<script>
function simulator(initial, lead, botActive) {
    return {
        messages: initial, lead, botActive, text: '', file: null, loading: false, error: '',
        init() { this.$nextTick(() => this.scroll()); },
        scroll() { this.$refs.box.scrollTop = this.$refs.box.scrollHeight; },
        clearFile() { this.file = null; this.$refs.file.value = ''; },
        format(t) {
            const esc = (t || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            return esc.replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>').replace(/_([^_\n]+)_/g, '<em>$1</em>');
        },
        async send() {
            const body = this.text.trim();
            if (!body && !this.file) return;

            const form = new FormData();
            form.append('linea', {{ $line->id }});
            if (body) form.append('message', body);
            if (this.file) form.append('file', this.file);

            const pending = { dir: 'in', type: this.file ? 'document' : 'text', body, name: this.file?.name, url: null };
            if (this.file) pending.body = (body ? body + '\n' : '') + '' + this.file.name;
            this.messages.push(pending);
            this.text = ''; this.clearFile(); this.loading = true; this.error = '';
            this.$nextTick(() => this.scroll());
            try {
                const res = await fetch('{{ route('simulator.send') }}', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: form,
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || ('Error ' + res.status));
                if (data.incoming) this.messages.splice(this.messages.indexOf(pending), 1, data.incoming);
                (data.replies || []).forEach(m => this.messages.push(m));
                this.lead = data.lead; this.botActive = data.bot_active;
            } catch (e) {
                this.error = 'No se pudo obtener respuesta: ' + e.message + '. Revisa storage/logs/laravel.log';
            } finally {
                this.loading = false;
                this.$nextTick(() => this.scroll());
            }
        },
    };
}
</script>
@endif
@endsection
