import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../components/Icon';
import SaveBar from '../components/SaveBar';
import { Button, Card, cx, Input, Page, Segmented, Toggle } from '../components/ui';
import { postJson } from '../lib/http';
import { route } from '../lib/route';
import { saveFilters } from '../lib/remember';

const TABS = [
    { value: 'empresa', label: 'Empresa' },
    { value: 'bot', label: 'Bot' },
    { value: 'ia', label: 'Inteligencia artificial' },
    { value: 'whatsapp', label: 'WhatsApp (app de Meta)' },
    { value: 'limpieza', label: 'Limpieza' },
];

export default function Settings({ values, secretsSet, webhookUrl, tab: initialTab }) {
    const [tab, setTab] = useState(initialTab);
    const change = (t) => { setTab(t); window.history.replaceState(window.history.state, '', route('settings.index', { tab: t })); saveFilters('/configuracion', `tab=${t}`); };

    return (
        <Page title="Configuración">
            <Head title="Configuración" />
            <div className="mb-6 overflow-x-auto scroll-thin"><Segmented value={tab} onChange={change} options={TABS} /></div>
            {/* Las pestañas se mantienen montadas: cambiar de pestaña no pierde lo que escribiste */}
            <div hidden={tab !== 'empresa'}><Company values={values} /></div>
            <div hidden={tab !== 'bot'}><Bot values={values} /></div>
            <div hidden={tab !== 'ia'}><Ai values={values} hasKey={secretsSet.ai_api_key} /></div>
            <div hidden={tab !== 'whatsapp'}><WhatsApp values={values} hasSecret={secretsSet.wa_app_secret} webhookUrl={webhookUrl} /></div>
            <div hidden={tab !== 'limpieza'}><Cleanup values={values} /></div>
        </Page>
    );
}

const SECTION_NAMES = { empresa: 'Empresa', bot: 'Bot', ia: 'Inteligencia artificial', whatsapp: 'WhatsApp', limpieza: 'Limpieza' };

function SectionForm({ section, form, children }) {
    const submit = (onSuccess) => form.post(route('settings.update', section), {
        preserveScroll: true, preserveState: true,
        onSuccess: () => { onSuccess?.(); if ('ai_api_key' in form.data) form.reset('ai_api_key'); if ('wa_app_secret' in form.data) form.reset('wa_app_secret'); },
    });
    return (
        <Card className="p-6 max-w-3xl">
            <form onSubmit={(e) => { e.preventDefault(); submit(() => form.setDefaults()); }} className="space-y-4">
                {children}
            </form>
            <SaveBar form={form} submit={submit} label={`Cambios sin guardar en ${SECTION_NAMES[section]}`} />
        </Card>
    );
}

function Company({ values: v }) {
    const keys = ['company_name', 'company_business', 'company_description', 'company_address', 'company_city', 'company_hours', 'company_phone', 'company_email', 'company_website'];
    const form = useForm(Object.fromEntries(keys.map((k) => [k, v[k] ?? ''])));
    return (
        <SectionForm section="empresa" form={form}>
            <p className="text-sm text-muted">Estos datos los usa el bot para presentarse y responder dónde están, horarios, etc.</p>
            <div className="grid md:grid-cols-2 gap-4">
                <Input form={form} name="company_name" label="Nombre de la empresa" required />
                <Input form={form} name="company_business" label="Rubro" placeholder="Alquiler de maquinaria / Agencia de viajes" />
            </div>
            <Input form={form} name="company_description" as="textarea" rows={3} label="Descripción" placeholder="Quiénes son, experiencia, diferenciales…" />
            <div className="grid md:grid-cols-2 gap-4">
                <Input form={form} name="company_address" label="Dirección" />
                <Input form={form} name="company_city" label="Ciudad" />
                <Input form={form} name="company_hours" label="Horario de atención" placeholder="Lun a Sáb 8:00 a 18:00" />
                <Input form={form} name="company_phone" label="Teléfono" />
                <Input form={form} name="company_email" type="email" label="Correo" />
                <Input form={form} name="company_website" label="Web / redes" placeholder="https://www.tuempresa.com" />
            </div>
        </SectionForm>
    );
}

function Bot({ values: v }) {
    const form = useForm({ bot_enabled: (v.bot_enabled ?? '1') === '1' });
    return (
        <SectionForm section="bot" form={form}>
            <Toggle checked={form.data.bot_enabled} onChange={(x) => form.setData('bot_enabled', x)} label="Bot encendido en todas las líneas" hint="Interruptor general. Apágalo si quieres que solo atiendan personas." />
            <p className="text-sm text-muted">
                El tono, el saludo, las instrucciones y los campos del lead se configuran en cada <Link href={route('profiles.index')} className="link">perfil de bot</Link>, y cada línea usa un perfil.
                También puedes apagar el bot solo en una línea desde <Link href={route('lines.index')} className="link">Líneas WhatsApp</Link>.
            </p>
        </SectionForm>
    );
}

const PROVIDERS = [
    { name: 'OpenAI (ChatGPT)', url: 'https://api.openai.com/v1' },
    { name: 'Google Gemini', url: 'https://generativelanguage.googleapis.com/v1beta/openai' },
    { name: 'Anthropic Claude', url: 'https://api.anthropic.com/v1' },
    { name: 'DeepSeek', url: 'https://api.deepseek.com/v1' },
];

function Ai({ values: v, hasKey }) {
    const form = useForm({ ai_base_url: v.ai_base_url ?? '', ai_api_key: '', ai_model: v.ai_model ?? '', ai_temperature: v.ai_temperature ?? '' });
    const [models, setModels] = useState([]);
    const [manual, setManual] = useState(false);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const load = async (url = form.data.ai_base_url, key = form.data.ai_api_key) => {
        setLoading(true); setError('');
        try {
            const data = await postJson(route('settings.models'), { base_url: url, api_key: key });
            setModels(data.models);
            if (!data.models.length) setError('El proveedor no devolvió modelos de chat.');
        } catch (e) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    };
    useEffect(() => { if (hasKey && form.data.ai_base_url) load(); }, []);

    const selectProvider = (p) => {
        if (form.data.ai_base_url === p.url) return;
        form.setData((d) => ({ ...d, ai_base_url: p.url, ai_model: '' }));
        setModels([]);
        form.data.ai_api_key ? load(p.url) : setError(`Pega la API key de ${p.name} para ver sus modelos.`);
    };

    return (
        <SectionForm section="ia" form={form}>
            <p className="text-sm text-muted">Elige el proveedor de IA:</p>
            <div className="flex flex-wrap gap-2">
                {PROVIDERS.map((p) => (
                    <button key={p.url} type="button" onClick={() => selectProvider(p)}
                            className={cx('border rounded-control px-3 py-1.5 text-sm', form.data.ai_base_url === p.url ? 'bg-ink text-canvas border-ink' : 'border-line hover:bg-raised')}>{p.name}</button>
                ))}
            </div>
            <Input form={form} name="ai_base_url" label="URL base de la API" required inputClassName="font-mono" />
            <Input form={form} name="ai_api_key" type="password" autoComplete="new-password" label="API key" inputClassName="font-mono"
                   placeholder={hasKey ? '•••••••• (guardada; déjala vacía para conservarla)' : 'Pega aquí tu API key'}
                   hint="Se guarda cifrada. Si cambias de proveedor, pega la API key de ese proveedor."
                   onBlur={() => form.data.ai_api_key && load()} />
            <div className="grid md:grid-cols-2 gap-4">
                <div>
                    <label className="label">Modelo <span className="text-danger">*</span></label>
                    <div className="flex gap-2">
                        {!manual ? (
                            <select value={form.data.ai_model} disabled={loading} className="w-full font-mono" aria-label="Modelo"
                                    onChange={(e) => (e.target.value === '__manual__' ? (setManual(true), form.setData('ai_model', '')) : form.setData('ai_model', e.target.value))}>
                                <option value="">{loading ? 'Cargando modelos…' : models.length ? 'Elige un modelo' : 'Pulsa para cargar'}</option>
                                {form.data.ai_model && !models.includes(form.data.ai_model) && <option value={form.data.ai_model}>{form.data.ai_model} (actual)</option>}
                                {models.map((m) => <option key={m} value={m}>{m}</option>)}
                                <option value="__manual__">Escribir otro…</option>
                            </select>
                        ) : (
                            <input value={form.data.ai_model} onChange={(e) => form.setData('ai_model', e.target.value)} placeholder="nombre-exacto-del-modelo" className="w-full font-mono" aria-label="Modelo" />
                        )}
                        <Button variant="quiet" className="px-3!" onClick={() => (manual ? setManual(false) : load())} title={manual ? 'Volver a la lista' : 'Cargar modelos del proveedor'} aria-label={manual ? 'Volver a la lista' : 'Cargar modelos'}>
                            <Icon name={manual ? 'back' : 'refresh'} className="w-4 h-4" />
                        </Button>
                    </div>
                    {error || form.errors.ai_model ? <p className="text-xs text-danger mt-1">{error || form.errors.ai_model}</p>
                        : <p className="hint">La lista viene directo del proveedor con tu API key. Para un bot de ventas basta un modelo «flash», «lite» o «mini».</p>}
                </div>
                <Input form={form} name="ai_temperature" label="Temperatura" placeholder="vacío = valor del modelo" hint="0 = más preciso, 1 = más creativo. Déjala vacía si tu modelo no la admite." />
            </div>
            <Link href={route('simulator.index')} className="link text-sm inline-block">Probar en el simulador</Link>
        </SectionForm>
    );
}

function WhatsApp({ values: v, hasSecret, webhookUrl }) {
    const form = useForm({ wa_api_version: v.wa_api_version ?? '', wa_verify_token: v.wa_verify_token ?? '', wa_app_secret: '', clear_wa_app_secret: false });
    return (
        <SectionForm section="whatsapp" form={form}>
            <div className="rounded-control bg-raised border border-line p-4 space-y-2 text-sm">
                <div className="font-medium">Datos de la app de Meta (comunes a todas las líneas)</div>
                <div><span className="text-muted">URL de devolución de llamada:</span> <code className="bg-surface border border-line rounded px-1">{webhookUrl}</code></div>
                <p className="text-xs text-pool">En local esta URL no es pública. Usa ngrok y pega en Meta la URL https de ngrok + <code>/webhook/whatsapp</code>. Suscríbete al campo <strong>messages</strong>. Es la misma URL para todos los números.</p>
                <p className="text-xs text-muted">El <strong>Phone Number ID</strong> y el <strong>Access Token</strong> de cada número se configuran en <Link href={route('lines.index')} className="link">Líneas WhatsApp</Link>.</p>
            </div>
            <Input form={form} name="wa_api_version" label="Versión de la Graph API" placeholder="v21.0" inputClassName="font-mono" />
            <Input form={form} name="wa_verify_token" label="Verify Token" hint="Lo inventas tú y lo pegas igual en Meta." inputClassName="font-mono" />
            <Input form={form} name="wa_app_secret" type="password" autoComplete="new-password" label="App Secret (recomendado)" inputClassName="font-mono"
                   placeholder={hasSecret ? '•••••••• (guardado)' : 'Para validar que los webhooks vienen de Meta'} />
            {hasSecret && <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={form.data.clear_wa_app_secret} onChange={(e) => form.setData('clear_wa_app_secret', e.target.checked)} /> Borrar App Secret</label>}
        </SectionForm>
    );
}

function Cleanup({ values: v }) {
    const form = useForm({
        retention_media_days: String(v.retention_media_days ?? 90),
        retention_chat_days: String(v.retention_chat_days ?? 180),
        retention_personal_days: String(v.retention_personal_days ?? 7),
        retention_deletions_days: String(v.retention_deletions_days ?? 120),
    });
    const rows = [
        ['retention_media_days', 'Archivos de quien no es cliente', 'Audios, fotos y documentos. El mensaje queda, sin el archivo.'],
        ['retention_chat_days', 'Conversaciones de quien no es cliente', 'Se borran si no hubo mensajes en ese tiempo. Los leads se conservan.'],
        ['retention_personal_days', 'Conversaciones personales', 'Familiares y conocidos de la lista de números personales.'],
        ['retention_deletions_days', 'Historial de conversaciones eliminadas', 'Los motivos de cada eliminación (Conversaciones › Eliminadas).'],
    ];
    return (
        <SectionForm section="limpieza" form={form}>
            <p className="text-sm text-muted">Cada madrugada se borra lo antiguo para que la base de datos y el disco no se llenen. <strong className="text-ink">Los clientes guardados nunca se borran.</strong> Escribe 0 para no borrar nunca.</p>
            <div className="divide-y divide-line border-y border-line">
                {rows.map(([key, label, hint]) => (
                    <div key={key} className="flex flex-wrap items-center gap-3 py-3">
                        <label htmlFor={key} className="flex-1 min-w-[220px]">
                            <span className="font-medium block text-sm">{label}</span>
                            <span className="hint block">{hint}</span>
                            {form.errors[key] && <span className="text-xs text-danger block" role="alert">{form.errors[key]}</span>}
                        </label>
                        <span className="flex items-center gap-2 text-sm">
                            <input id={key} type="number" min="0" max="3650" inputMode="numeric" value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} className="w-24 text-right tabular-nums" />
                            días
                        </span>
                    </div>
                ))}
            </div>
        </SectionForm>
    );
}
