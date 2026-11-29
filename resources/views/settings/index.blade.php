@extends('layouts.app')
@section('title', 'Configuración')
@section('content')
@php
    $tabs = ['empresa' => 'Empresa', 'bot' => 'Bot', 'ia' => 'Inteligencia artificial', 'whatsapp' => 'WhatsApp (app de Meta)'];    $input = 'w-full border rounded-lg px-3 py-2';
@endphp
<div x-data="{ tab: '{{ request('tab', 'empresa') }}' }">
    <div class="flex gap-1 overflow-x-auto scroll-thin mb-6 p-1 rounded-control bg-raised border border-line w-fit max-w-full">
        @foreach ($tabs as $k => $label)
            <button type="button" @click="tab = '{{ $k }}'" :class="tab === '{{ $k }}' && 'tab-on'" class="tab">{{ $label }}</button>
        @endforeach
    </div>

    {{-- EMPRESA --}}
    <form x-show="tab === 'empresa'" x-cloak method="POST" action="{{ route('settings.update', 'empresa') }}" class="panel p-6 max-w-3xl space-y-4 text-sm">
        @csrf
        <p class="text-muted">Estos datos los usa el bot para presentarse y responder dónde están, horarios, etc.</p>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="label">Nombre de la empresa *</label><input name="company_name" value="{{ $v['company_name'] }}" required class="{{ $input }}"></div>
            <div><label class="label">Rubro</label><input name="company_business" value="{{ $v['company_business'] }}" class="{{ $input }}" placeholder="Alquiler de maquinaria / Agencia de viajes"></div>
        </div>
        <div><label class="label">Descripción</label><textarea name="company_description" rows="3" class="{{ $input }}" placeholder="Quiénes son, experiencia, diferenciales...">{{ $v['company_description'] }}</textarea></div>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="label">Dirección</label><input name="company_address" value="{{ $v['company_address'] }}" class="{{ $input }}"></div>
            <div><label class="label">Ciudad</label><input name="company_city" value="{{ $v['company_city'] }}" class="{{ $input }}"></div>
            <div><label class="label">Horario de atención</label><input name="company_hours" value="{{ $v['company_hours'] }}" class="{{ $input }}" placeholder="Lun a Sáb 8:00 a 18:00"></div>
            <div><label class="label">Teléfono</label><input name="company_phone" value="{{ $v['company_phone'] }}" class="{{ $input }}"></div>
            <div><label class="label">Correo</label><input name="company_email" type="email" value="{{ $v['company_email'] }}" class="{{ $input }}"></div>
            <div><label class="label">Web / redes</label><input name="company_website" value="{{ $v['company_website'] }}" class="{{ $input }}"></div>
        </div>
        <button class="btn-primary">Guardar</button>
    </form>

    {{-- BOT --}}
    <form x-show="tab === 'bot'" x-cloak method="POST" action="{{ route('settings.update', 'bot') }}" class="panel p-6 max-w-3xl space-y-4 text-sm">
        @csrf
        <label class="flex items-center gap-2 font-medium"><input type="checkbox" name="bot_enabled" value="1" @checked(($v['bot_enabled'] ?? '1') === '1')> Bot encendido en todas las líneas (interruptor general)</label>
        <p class="text-muted">El tono, el saludo, las instrucciones y los campos del lead ahora se configuran en cada <a href="{{ route('profiles.index') }}" class="text-brand underline">perfil de bot</a>, y cada línea usa un perfil. También puedes apagar el bot solo en una línea desde <a href="{{ route('lines.index') }}" class="text-brand underline">Líneas WhatsApp</a>.</p>
        <button class="btn-primary">Guardar</button>
    </form>

    {{-- IA --}}
    <form x-show="tab === 'ia'" x-cloak method="POST" action="{{ route('settings.update', 'ia') }}" class="panel p-6 max-w-3xl space-y-4 text-sm"
          x-data="aiSettings({{ Js::from(['url' => $v['ai_base_url'], 'model' => $v['ai_model'], 'hasKey' => $secretsSet['ai_api_key'], 'endpoint' => route('settings.models')]) }})">
        @csrf
        <p class="text-muted">Elige el proveedor de IA:</p>
        <div class="flex flex-wrap gap-2">
            <template x-for="p in providers" :key="p.url">
                <button type="button" @click="selectProvider(p)"
                        :class="url === p.url ? 'bg-ink text-canvas border-ink' : 'hover:bg-raised'"
                        class="border rounded-lg px-3 py-1.5" x-text="p.name"></button>
            </template>
        </div>
        <div><label class="label">URL base de la API *</label><input name="ai_base_url" x-model="url" required class="{{ $input }} font-mono"></div>
        <div>
            <label class="label">API key</label>
            <input name="ai_api_key" x-model="apiKey" @change="if (apiKey) load()" type="password" autocomplete="new-password" class="{{ $input }} font-mono"
                   placeholder="{{ $secretsSet['ai_api_key'] ? '•••••••• (guardada — déjalo vacío para conservarla)' : 'Pega aquí tu API key' }}">
            <p class="hint">Se guarda cifrada en la base de datos. Si cambias de proveedor, pega la API key de ese proveedor.</p>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="label">Modelo *</label>
                <input type="hidden" name="ai_model" :value="model">
                <div class="flex gap-2">
                    <template x-if="!manual">
                        <select x-model="model" @change="if (model === '__manual__') { manual = true; model = ''; }" class="{{ $input }} font-mono" :disabled="loading">
                            <option value="" x-text="loading ? 'Cargando modelos…' : (models.length ? 'Elige un modelo' : 'Pulsa para cargar')"></option>
                            <template x-if="model && !models.includes(model)"><option :value="model" x-text="model + ' (actual)'"></option></template>
                            <template x-for="m in models" :key="m"><option :value="m" x-text="m" :selected="m === model"></option></template>
                            <option value="__manual__">Escribir otro…</option>
                        </select>
                    </template>
                    <template x-if="manual">
                        <input x-model="model" placeholder="nombre-exacto-del-modelo" class="{{ $input }} font-mono">
                    </template>
                    <button type="button" @click="manual ? (manual = false) : load()" class="border rounded-lg px-3 hover:bg-raised" :title="manual ? 'Volver a la lista' : 'Cargar modelos del proveedor'" x-text="manual ? '' : ''"></button>
                </div>
                <p x-show="error" x-text="error" class="text-xs text-danger mt-1"></p>
                <p x-show="!error" class="hint">La lista viene directo del proveedor con tu API key. Para un bot de ventas basta un modelo "flash", "lite" o "mini".</p>
            </div>
            <div>
                <label class="label">Temperatura</label>
                <input name="ai_temperature" value="{{ $v['ai_temperature'] }}" class="{{ $input }}" placeholder="vacío = valor del modelo">
                <p class="hint">0 = más preciso, 1 = más creativo. Déjalo vacío si tu modelo no la admite (recomendado con Gemini 3).</p>
            </div>
        </div>
        <button class="btn-primary">Guardar</button>
        <a href="{{ route('simulator.index') }}" class="ml-2 link">Probar en el simulador →</a>
    </form>

    {{-- WHATSAPP --}}
    <form x-show="tab === 'whatsapp'" x-cloak method="POST" action="{{ route('settings.update', 'whatsapp') }}" class="panel p-6 max-w-3xl space-y-4 text-sm">
        @csrf
        <div class="rounded-lg bg-raised border p-4 space-y-2">
            <div class="font-medium">Datos de la app de Meta (comunes a todas las líneas)</div>
            <div><span class="text-muted">URL de devolución de llamada:</span> <code class="bg-surface border rounded px-1">{{ $webhookUrl }}</code></div>
            <p class="text-xs text-pool">En local esta URL no es pública. Usa ngrok y pega en Meta la URL https de ngrok + <code>/webhook/whatsapp</code>. Suscríbete al campo <strong>messages</strong>. Es la misma URL para todos los números.</p>
            <p class="text-xs text-muted">El <strong>Phone Number ID</strong> y el <strong>Access Token</strong> de cada número se configuran en <a href="{{ route('lines.index') }}" class="text-brand underline">Líneas WhatsApp</a>.</p>
        </div>
        <div><label class="label">Versión de la Graph API</label><input name="wa_api_version" value="{{ $v['wa_api_version'] }}" class="{{ $input }} font-mono" placeholder="v21.0"></div>
        <div><label class="label">Verify Token (lo inventas tú y lo pegas igual en Meta)</label><input name="wa_verify_token" value="{{ $v['wa_verify_token'] }}" class="{{ $input }} font-mono"></div>
        <div>
            <label class="label">App Secret (recomendado)</label>
            <input name="wa_app_secret" type="password" autocomplete="new-password" class="{{ $input }} font-mono" placeholder="{{ $secretsSet['wa_app_secret'] ? '•••••••• (guardado)' : 'Para validar que los webhooks vienen de Meta' }}">
            @if ($secretsSet['wa_app_secret'])<label class="flex items-center gap-2 mt-1 text-xs"><input type="checkbox" name="clear_wa_app_secret" value="1"> Borrar App Secret</label>@endif
        </div>
        <button class="btn-primary">Guardar</button>
    </form>

</div>
<script>
function aiSettings(cfg) {
    return {
        providers: [
            { name: 'OpenAI (ChatGPT)', url: 'https://api.openai.com/v1' },
            { name: 'Google Gemini', url: 'https://generativelanguage.googleapis.com/v1beta/openai' },
            { name: 'Anthropic Claude', url: 'https://api.anthropic.com/v1' },
            { name: 'DeepSeek', url: 'https://api.deepseek.com/v1' },
        ],
        url: cfg.url || '',
        model: cfg.model || '',
        apiKey: '',
        models: [],
        manual: false,
        loading: false,
        error: '',
        init() {
            if (cfg.hasKey && this.url) this.load();
        },
        selectProvider(p) {
            if (this.url === p.url) return;
            this.url = p.url;
            this.model = '';
            this.models = [];
            this.error = '';
            if (this.apiKey) this.load();
            else this.error = 'Pega la API key de ' + p.name + ' para ver sus modelos.';
        },
        async load() {
            this.loading = true; this.error = '';
            try {
                const res = await fetch(cfg.endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({ base_url: this.url, api_key: this.apiKey }),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) throw new Error(data.error || data.message || ('Error ' + res.status));
                this.models = data.models;
                if (!this.models.length) this.error = 'El proveedor no devolvió modelos de chat.';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },
    };
}
</script>
@endsection