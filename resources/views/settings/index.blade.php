@extends('layouts.app')
@section('title', 'Configuración')
@section('content')
@php
    $tabs = ['empresa' => '🏢 Empresa', 'bot' => '🤖 Bot', 'ia' => '🧠 Inteligencia artificial', 'whatsapp' => '📱 WhatsApp', 'plantillas' => '🧩 Plantillas de rubro'];    $input = 'w-full border rounded-lg px-3 py-2';
@endphp
<div x-data="{ tab: '{{ request('tab', 'empresa') }}' }">
    <div class="flex flex-wrap gap-2 mb-6">
        @foreach ($tabs as $k => $label)
            <button type="button" @click="tab = '{{ $k }}'" :class="tab === '{{ $k }}' ? 'bg-slate-800 text-white' : 'bg-white hover:bg-slate-50'" class="text-sm rounded-lg px-3 py-2 shadow-sm">{{ $label }}</button>
        @endforeach
    </div>

    {{-- EMPRESA --}}
    <form x-show="tab === 'empresa'" x-cloak method="POST" action="{{ route('settings.update', 'empresa') }}" class="bg-white rounded-xl shadow-sm p-6 max-w-3xl space-y-4 text-sm">
        @csrf
        <p class="text-slate-600">Estos datos los usa el bot para presentarse y responder dónde están, horarios, etc.</p>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block font-medium mb-1">Nombre de la empresa *</label><input name="company_name" value="{{ $v['company_name'] }}" required class="{{ $input }}"></div>
            <div><label class="block font-medium mb-1">Rubro</label><input name="company_business" value="{{ $v['company_business'] }}" class="{{ $input }}" placeholder="Alquiler de maquinaria / Agencia de viajes"></div>
        </div>
        <div><label class="block font-medium mb-1">Descripción</label><textarea name="company_description" rows="3" class="{{ $input }}" placeholder="Quiénes son, experiencia, diferenciales...">{{ $v['company_description'] }}</textarea></div>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block font-medium mb-1">Dirección</label><input name="company_address" value="{{ $v['company_address'] }}" class="{{ $input }}"></div>
            <div><label class="block font-medium mb-1">Ciudad</label><input name="company_city" value="{{ $v['company_city'] }}" class="{{ $input }}"></div>
            <div><label class="block font-medium mb-1">Horario de atención</label><input name="company_hours" value="{{ $v['company_hours'] }}" class="{{ $input }}" placeholder="Lun a Sáb 8:00 a 18:00"></div>
            <div><label class="block font-medium mb-1">Teléfono</label><input name="company_phone" value="{{ $v['company_phone'] }}" class="{{ $input }}"></div>
            <div><label class="block font-medium mb-1">Correo</label><input name="company_email" type="email" value="{{ $v['company_email'] }}" class="{{ $input }}"></div>
            <div><label class="block font-medium mb-1">Web / redes</label><input name="company_website" value="{{ $v['company_website'] }}" class="{{ $input }}"></div>
        </div>
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-5 py-2">Guardar</button>
    </form>

    {{-- BOT --}}
    <form x-show="tab === 'bot'" x-cloak method="POST" action="{{ route('settings.update', 'bot') }}" class="bg-white rounded-xl shadow-sm p-6 max-w-3xl space-y-4 text-sm">
        @csrf
        <label class="flex items-center gap-2 font-medium"><input type="checkbox" name="bot_enabled" value="1" @checked(($v['bot_enabled'] ?? '1') === '1')> Bot encendido (si lo apagas, no responde a nadie)</label>
        <div><label class="block font-medium mb-1">Tono</label><input name="bot_tone" value="{{ $v['bot_tone'] }}" class="{{ $input }}" placeholder="amable, cercano y profesional"></div>
        <div><label class="block font-medium mb-1">Saludo de bienvenida</label><input name="bot_welcome" value="{{ $v['bot_welcome'] }}" class="{{ $input }}"></div>
        <div>
            <label class="block font-medium mb-1">Instrucciones del negocio</label>
            <p class="text-xs text-slate-500 mb-1">Reglas propias: cómo recomendar, qué preguntar, qué no prometer, cuándo derivar a un asesor. Una por línea.</p>
            <textarea name="bot_instructions" rows="8" class="{{ $input }} font-mono text-xs">{{ $v['bot_instructions'] }}</textarea>
        </div>
        <div><label class="block font-medium mb-1">Mensaje si falla la IA</label><input name="bot_fallback_message" value="{{ $v['bot_fallback_message'] }}" class="{{ $input }}"></div>
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-5 py-2">Guardar</button>
    </form>

    {{-- IA --}}
    <form x-show="tab === 'ia'" x-cloak method="POST" action="{{ route('settings.update', 'ia') }}" class="bg-white rounded-xl shadow-sm p-6 max-w-3xl space-y-4 text-sm"
          x-data="aiSettings({{ Js::from(['url' => $v['ai_base_url'], 'model' => $v['ai_model'], 'hasKey' => $secretsSet['ai_api_key'], 'endpoint' => route('settings.models')]) }})">
        @csrf
        <p class="text-slate-600">Elige el proveedor de IA:</p>
        <div class="flex flex-wrap gap-2">
            <template x-for="p in providers" :key="p.url">
                <button type="button" @click="selectProvider(p)"
                        :class="url === p.url ? 'bg-slate-800 text-white border-slate-800' : 'hover:bg-slate-50'"
                        class="border rounded-lg px-3 py-1.5" x-text="p.name"></button>
            </template>
        </div>
        <div><label class="block font-medium mb-1">URL base de la API *</label><input name="ai_base_url" x-model="url" required class="{{ $input }} font-mono"></div>
        <div>
            <label class="block font-medium mb-1">API key</label>
            <input name="ai_api_key" x-model="apiKey" @change="if (apiKey) load()" type="password" autocomplete="new-password" class="{{ $input }} font-mono"
                   placeholder="{{ $secretsSet['ai_api_key'] ? '•••••••• (guardada — déjalo vacío para conservarla)' : 'Pega aquí tu API key' }}">
            <p class="text-xs text-slate-500 mt-1">Se guarda cifrada en la base de datos. Si cambias de proveedor, pega la API key de ese proveedor.</p>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="block font-medium mb-1">Modelo *</label>
                <input type="hidden" name="ai_model" :value="model">
                <div class="flex gap-2">
                    <template x-if="!manual">
                        <select x-model="model" @change="if (model === '__manual__') { manual = true; model = ''; }" class="{{ $input }} font-mono" :disabled="loading">
                            <option value="" x-text="loading ? 'Cargando modelos…' : (models.length ? 'Elige un modelo' : 'Pulsa 🔄 para cargar')"></option>
                            <template x-if="model && !models.includes(model)"><option :value="model" x-text="model + ' (actual)'"></option></template>
                            <template x-for="m in models" :key="m"><option :value="m" x-text="m" :selected="m === model"></option></template>
                            <option value="__manual__">✏️ Escribir otro…</option>
                        </select>
                    </template>
                    <template x-if="manual">
                        <input x-model="model" placeholder="nombre-exacto-del-modelo" class="{{ $input }} font-mono">
                    </template>
                    <button type="button" @click="manual ? (manual = false) : load()" class="border rounded-lg px-3 hover:bg-slate-50" :title="manual ? 'Volver a la lista' : 'Cargar modelos del proveedor'" x-text="manual ? '📋' : '🔄'"></button>
                </div>
                <p x-show="error" x-text="error" class="text-xs text-red-600 mt-1"></p>
                <p x-show="!error" class="text-xs text-slate-500 mt-1">La lista viene directo del proveedor con tu API key. Para un bot de ventas basta un modelo "flash", "lite" o "mini".</p>
            </div>
            <div>
                <label class="block font-medium mb-1">Temperatura</label>
                <input name="ai_temperature" value="{{ $v['ai_temperature'] }}" class="{{ $input }}" placeholder="vacío = valor del modelo">
                <p class="text-xs text-slate-500 mt-1">0 = más preciso, 1 = más creativo. Déjalo vacío si tu modelo no la admite (recomendado con Gemini 3).</p>
            </div>
        </div>
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-5 py-2">Guardar</button>
        <a href="{{ route('simulator.index') }}" class="ml-2 text-emerald-700 hover:underline">Probar en el simulador →</a>
    </form>

    {{-- WHATSAPP --}}
    <form x-show="tab === 'whatsapp'" x-cloak method="POST" action="{{ route('settings.update', 'whatsapp') }}" class="bg-white rounded-xl shadow-sm p-6 max-w-3xl space-y-4 text-sm">
        @csrf
        <div class="rounded-lg bg-slate-50 border p-4 space-y-2">
            <div class="font-medium">Datos para configurar en Meta for Developers → WhatsApp → Configuración</div>
            <div><span class="text-slate-500">URL de devolución de llamada:</span> <code class="bg-white border rounded px-1">{{ $webhookUrl }}</code></div>
            <p class="text-xs text-amber-700">En local esta URL no es pública. Usa ngrok (ver README) y pega en Meta la URL https de ngrok + <code>/webhook/whatsapp</code>. Suscríbete al campo <strong>messages</strong>.</p>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label class="block font-medium mb-1">Phone Number ID</label><input name="wa_phone_number_id" value="{{ $v['wa_phone_number_id'] }}" class="{{ $input }} font-mono"></div>
            <div><label class="block font-medium mb-1">Versión de la Graph API</label><input name="wa_api_version" value="{{ $v['wa_api_version'] }}" class="{{ $input }} font-mono" placeholder="v21.0"></div>
        </div>
        <div>
            <label class="block font-medium mb-1">Access Token</label>
            <input name="wa_access_token" type="password" autocomplete="new-password" class="{{ $input }} font-mono" placeholder="{{ $secretsSet['wa_access_token'] ? '•••••••• (guardado — déjalo vacío para conservarlo)' : 'EAAG...' }}">
            <p class="text-xs text-slate-500 mt-1">El token temporal de Meta dura 24 h. Para uso continuo crea un usuario del sistema con token permanente.</p>
        </div>
        <div><label class="block font-medium mb-1">Verify Token (lo inventas tú y lo pegas igual en Meta)</label><input name="wa_verify_token" value="{{ $v['wa_verify_token'] }}" class="{{ $input }} font-mono"></div>
        <div>
            <label class="block font-medium mb-1">App Secret (recomendado)</label>
            <input name="wa_app_secret" type="password" autocomplete="new-password" class="{{ $input }} font-mono" placeholder="{{ $secretsSet['wa_app_secret'] ? '•••••••• (guardado)' : 'Para validar que los webhooks vienen de Meta' }}">
            @if ($secretsSet['wa_app_secret'])<label class="flex items-center gap-2 mt-1 text-xs"><input type="checkbox" name="clear_wa_app_secret" value="1"> Borrar App Secret</label>@endif
        </div>
        <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-5 py-2">Guardar</button>
    </form>

    {{-- PLANTILLAS --}}
    <div x-show="tab === 'plantillas'" x-cloak class="max-w-6xl">
        <p class="text-sm text-slate-600 mb-4">Adapta el bot a un rubro con un clic: cambia los <strong>campos del lead</strong>, el tono, el saludo y las instrucciones. Los datos de la empresa no se tocan. Opcionalmente agrega ítems e información de ejemplo (no borra los que ya tienes).</p>
                @include('templates._section')
        <div class="grid md:grid-cols-3 gap-4">
            @foreach ($presets as $key => $preset)
                <form method="POST" action="{{ route('settings.preset') }}" class="bg-white rounded-xl shadow-sm p-5 text-sm flex flex-col" onsubmit="return confirm('Se reemplazarán los campos del lead y las instrucciones del bot. ¿Continuar?')">
                    @csrf
                    <input type="hidden" name="preset" value="{{ $key }}">
                    <div class="font-semibold mb-2">{{ $preset['label'] }}</div>
                    <div class="text-xs text-slate-500 mb-3">Campos: {{ collect($preset['fields'])->pluck('label')->implode(', ') }}</div>
                    <label class="flex items-center gap-2 text-xs mb-3 mt-auto"><input type="checkbox" name="with_samples" value="1"> Agregar datos de ejemplo</label>
                    <button class="bg-slate-800 text-white rounded-lg py-2">Aplicar</button>
                </form>
            @endforeach
        </div>
    </div>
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