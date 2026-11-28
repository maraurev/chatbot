@extends('layouts.app')
@section('title', 'Simulador del bot')
@section('actions')
    @if ($line)
        <form method="POST" action="{{ route('simulator.reset') }}">
            @csrf
            <input type="hidden" name="linea" value="{{ $line->id }}">
            <button class="text-sm border rounded-lg px-3 py-2 bg-white hover:bg-slate-50">🔄 Reiniciar conversación</button>
        </form>
    @endif
@endsection
@section('content')
@if (! $line)
    <div class="bg-white rounded-xl shadow-sm p-8 text-center text-sm text-slate-600">
        No tienes ninguna línea activa asignada. @if (auth()->user()->isAdmin())Crea una en <a href="{{ route('lines.index') }}" class="text-emerald-700 underline">Líneas WhatsApp</a>.@else Pide al administrador que te asigne una línea.@endif
    </div>
@else
<div class="flex flex-wrap items-center gap-3 mb-4 text-sm">
    <span class="text-slate-600">Probar como si el cliente escribiera a:</span>
    <form>
        <select name="linea" onchange="this.form.submit()" class="border rounded-lg px-3 py-2 bg-white">
            @foreach ($lines as $l)
                <option value="{{ $l->id }}" @selected($l->id === $line->id)>📱 {{ $l->name }} — perfil {{ $l->profile?->name ?? '(sin perfil)' }}</option>
            @endforeach
        </select>
    </form>
    @unless ($line->bot_active)<span class="text-xs text-amber-700">⚠ El bot está apagado en esta línea: no responderá.</span>@endunless
</div>
<p class="text-sm text-slate-600 mb-4">Habla con el bot como si fueras un cliente. Usa la misma IA, perfil, catálogo y reglas que en WhatsApp. Los leads de prueba se guardan marcados como <span class="text-purple-600">(prueba)</span> y asignados a ti.</p>
<div class="grid lg:grid-cols-3 gap-6"
     x-data="simulator({{ Js::from($conversation->messages->map(fn ($m) => ['dir' => $m->direction, 'body' => $m->body, 'sender' => $m->sender])) }}, {{ Js::from($lead ? ['name' => $lead->name, 'interest' => $lead->interest, 'status' => $lead->statusLabel(), 'data' => $lead->data, 'summary' => $lead->summary] : null) }}, {{ $conversation->bot_active ? 'true' : 'false' }})">
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm overflow-hidden flex flex-col h-[70vh]">
        <div class="bg-emerald-700 text-white px-4 py-3 text-sm font-medium">🤖 {{ \App\Models\Setting::get('company_name') }} · {{ $line->name }}</div>
        <div x-ref="box" class="flex-1 overflow-y-auto bg-[#efeae2] p-4 space-y-2">
            <template x-for="(m, i) in messages" :key="i">
                <div class="flex" :class="m.dir === 'in' ? 'justify-end' : 'justify-start'">
                    <div class="max-w-[80%] rounded-lg px-3 py-2 text-sm shadow-sm whitespace-pre-line"
                         :class="m.dir === 'in' ? 'bg-[#d9fdd3]' : 'bg-white'" x-html="format(m.body)"></div>
                </div>
            </template>
            <div x-show="loading" class="flex justify-start"><div class="bg-white rounded-lg px-3 py-2 text-sm text-slate-500 shadow-sm">escribiendo…</div></div>
            <div x-show="!botActive" class="text-center text-xs text-sky-700 bg-sky-50 rounded-lg py-2">El bot derivó la conversación a un humano y ya no responderá. Reinicia para seguir probando.</div>
        </div>
        <form @submit.prevent="send" class="p-3 border-t flex gap-2">
            <input x-model="text" :disabled="loading" placeholder="Escribe como cliente..." class="flex-1 border rounded-full px-4 py-2 text-sm" autofocus>
            <button :disabled="loading || !text.trim()" class="bg-emerald-600 disabled:opacity-50 text-white rounded-full px-5 text-sm">Enviar</button>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-5 text-sm h-fit">
        <h2 class="font-semibold mb-3">Lead capturado (en vivo)</h2>
        <template x-if="!lead"><p class="text-slate-500">Todavía no hay datos. Cuando muestres interés el bot empezará a registrarlos.</p></template>
        <template x-if="lead">
            <div class="space-y-1.5">
                <div><span class="text-slate-500">Estado:</span> <span x-text="lead.status"></span></div>
                <div><span class="text-slate-500">Nombre:</span> <span x-text="lead.name || '—'"></span></div>
                <div><span class="text-slate-500">Interés:</span> <span x-text="lead.interest || '—'"></span></div>
                <template x-for="(v, k) in (lead.data || {})" :key="k">
                    <div><span class="text-slate-500" x-text="k + ':'"></span> <span x-text="v"></span></div>
                </template>
                <div x-show="lead.summary" class="pt-2 border-t text-slate-600" x-text="lead.summary"></div>
            </div>
        </template>
        <p x-show="error" x-text="error" class="mt-3 text-red-600 text-xs"></p>
    </div>
</div>

<script>
function simulator(initial, lead, botActive) {
    return {
        messages: initial, lead, botActive, text: '', loading: false, error: '',
        init() { this.$nextTick(() => this.scroll()); },
        scroll() { this.$refs.box.scrollTop = this.$refs.box.scrollHeight; },
        format(t) {
            const esc = (t || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            return esc.replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>').replace(/_([^_\n]+)_/g, '<em>$1</em>');
        },
        async send() {
            const body = this.text.trim();
            if (!body) return;
            this.messages.push({ dir: 'in', body });
            this.text = ''; this.loading = true; this.error = '';
            this.$nextTick(() => this.scroll());
            try {
                const res = await fetch('{{ route('simulator.send') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ message: body, linea: {{ $line->id }} }),
                });
                if (!res.ok) throw new Error('Error ' + res.status);
                const data = await res.json();
                if (data.reply) this.messages.push({ dir: 'out', body: data.reply });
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
