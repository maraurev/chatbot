import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Icon from '../components/Icon';
import { Button, Card, Page } from '../components/ui';
import { MicButton, RecorderBar, useVoiceRecorder } from '../components/VoiceRecorder';
import { postJson } from '../lib/http';
import { route } from '../lib/route';

/** *negrita* y _cursiva_ como en WhatsApp, sin HTML del usuario. */
function WaText({ text }) {
    const parts = (text ?? '').split(/(\*[^*\n]+\*|_[^_\n]+_)/g);
    return parts.map((p, i) => (/^\*[^*]+\*$/.test(p) ? <strong key={i}>{p.slice(1, -1)}</strong> : /^_[^_]+_$/.test(p) ? <em key={i}>{p.slice(1, -1)}</em> : p));
}

export default function Simulator({ line, lines, history, lead: initialLead, botActive: initialBot, companyName, accept }) {
    const { auth } = usePage().props;
    const [messages, setMessages] = useState(history);
    const [lead, setLead] = useState(initialLead);
    const [botActive, setBotActive] = useState(initialBot);
    const [text, setText] = useState('');
    const [file, setFile] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const box = useRef(null);
    const fileRef = useRef(null);
    const voice = useVoiceRecorder();

    useEffect(() => { setMessages(history); setLead(initialLead); setBotActive(initialBot); }, [line?.id, history.length]);
    useEffect(() => { if (box.current) box.current.scrollTop = box.current.scrollHeight; }, [messages, loading]);

    if (!line) {
        return (
            <Page title="Simulador del bot">
                <Card className="p-8 text-center text-sm text-muted">
                    No tienes ninguna línea activa asignada. {auth.isAdmin ? <>Crea una en <Link href={route('lines.index')} className="link">Líneas WhatsApp</Link>.</> : 'Pide al administrador que te asigne una línea.'}
                </Card>
            </Page>
        );
    }

    const clearFile = () => { setFile(null); if (fileRef.current) fileRef.current.value = ''; };

    const send = async (e, voiceFile = null) => {
        e?.preventDefault();
        const body = voiceFile ? '' : text.trim();
        if (!body && !file && !voiceFile) return;
        const form = new FormData();
        form.append('linea', line.id);
        if (body) form.append('message', body);
        if (voiceFile) form.append('voice', voiceFile);
        else if (file) form.append('file', file);

        const pending = voiceFile
            ? { id: 'p' + Date.now(), dir: 'in', type: 'audio', body: '', url: null, pending: true }
            : { id: 'p' + Date.now(), dir: 'in', type: file ? 'document' : 'text', body: file ? (body ? body + '\n' : '') + file.name : body, url: null, pending: !!file };
        if (voiceFile) voice.discard();
        setMessages((m) => [...m, pending]);
        if (!voiceFile) { setText(''); clearFile(); }
        setLoading(true); setError('');
        try {
            const data = await postJson(route('simulator.send'), form);
            setMessages((m) => [...m.map((x) => (x.id === pending.id && data.incoming ? data.incoming : x)), ...(data.replies ?? [])]);
            setLead(data.lead); setBotActive(data.bot_active);
        } catch (err) {
            setError(`No se pudo obtener respuesta: ${err.message}. Revisa storage/logs/laravel.log`);
        } finally {
            setLoading(false);
        }
    };

    return (
        <Page title="Simulador del bot" actions={<Button variant="quiet" size="sm" onClick={() => router.post(route('simulator.reset'), { linea: line.id })}><Icon name="refresh" className="w-4 h-4" />Reiniciar conversación</Button>}>
            <Head title="Simulador" />
            <div className="flex flex-wrap items-center gap-3 mb-4 text-sm">
                <span className="text-muted">Probar como si el cliente escribiera a:</span>
                <select value={line.id} onChange={(e) => router.get(route('simulator.index'), { linea: e.target.value })} aria-label="Línea">
                    {lines.map((l) => <option key={l.id} value={l.id}>{l.name} — perfil {l.profile ?? '(sin perfil)'}</option>)}
                </select>
                {!line.botActive && <span className="text-xs text-pool font-medium">El bot está apagado en esta línea: no responderá.</span>}
            </div>
            <p className="text-sm text-muted mb-4">Habla con el bot como si fueras un cliente. Usa la misma IA, perfil, catálogo y reglas que en WhatsApp. Los leads de prueba se guardan marcados como <span className="text-violet-600 dark:text-violet-300">prueba</span> y asignados a ti.</p>

            <div className="grid lg:grid-cols-3 gap-6">
                <Card className="lg:col-span-2 overflow-hidden flex flex-col h-[70vh]">
                    <div className="px-4 py-3 border-b border-line flex items-center gap-3">
                        <span className="w-9 h-9 rounded-full bg-brand text-brand-ink grid place-items-center"><Icon name="bot" className="w-5 h-5" /></span>
                        <span className="min-w-0">
                            <span className="block font-semibold truncate">{companyName}</span>
                            <span className="block text-xs text-muted">Escribe como si fueras el cliente de {line.name}</span>
                        </span>
                    </div>
                    <div ref={box} className="flex-1 overflow-y-auto scroll-thin bg-chat px-3 sm:px-5 py-4 space-y-1.5">
                        {messages.map((m) => (
                            <div key={m.id} className={`flex ${m.dir === 'in' ? 'justify-end' : 'justify-start'}`}>
                                <div className={`max-w-[85%] sm:max-w-[75%] rounded-2xl px-3.5 py-2 text-[15px] leading-snug shadow-sm ${m.dir === 'in' ? 'bg-chat-out rounded-tr-sm' : 'bg-chat-in rounded-tl-sm'}`}>
                                    {m.type && m.type !== 'text' && (
                                        <div className="mb-1">
                                            {!m.url ? <div className="text-xs italic text-muted">{m.type === 'audio' ? 'enviando nota de voz…' : 'enviando archivo…'}</div>
                                                : m.type === 'image' || m.type === 'sticker' ? <a href={m.url} target="_blank" rel="noopener"><img src={m.url} alt="" className="rounded max-h-56 max-w-full" /></a>
                                                : m.type === 'audio' ? <audio controls preload="none" src={m.url} className="max-w-full" />
                                                : m.type === 'video' ? <video controls preload="none" src={m.url} className="rounded max-h-56 max-w-full" />
                                                : <a href={m.url} target="_blank" rel="noopener" className="flex items-center gap-2 bg-surface/70 border border-line rounded-lg px-2 py-1.5 hover:bg-surface"><Icon name="file" className="w-4 h-4 shrink-0" /><span className="truncate">{m.name}</span></a>}
                                            {m.transcript && <div className="mt-1 text-xs text-muted italic border-l-2 border-line pl-2">{m.type === 'audio' ? 'Transcripción: ' : 'La IA vio: '}{m.transcript}</div>}
                                            {m.error && <div className="mt-1 text-[11px] text-pool" title={m.error}>La IA no pudo procesar este archivo.</div>}
                                        </div>
                                    )}
                                    {m.body && !(m.type !== 'text' && m.pending) && <div className="whitespace-pre-line break-words"><WaText text={m.body} /></div>}
                                </div>
                            </div>
                        ))}
                        {loading && <div className="flex justify-start"><div className="bg-chat-in rounded-2xl rounded-tl-sm px-3.5 py-2 text-sm text-muted">escribiendo…</div></div>}
                        {!botActive && <div className="text-center text-xs text-ink bg-chat-agent rounded-lg py-2">El bot derivó la conversación a un humano y ya no responderá. Reinicia para seguir probando.</div>}
                    </div>
                    <form onSubmit={send} className="p-3 border-t border-line space-y-2">
                        {file && (
                            <div className="text-xs text-muted flex items-center gap-2">
                                <Icon name="clip" className="w-3.5 h-3.5" /><span>{file.name}</span>
                                <button type="button" onClick={clearFile} className="text-danger font-medium">Quitar</button>
                                <span>(puedes escribir un texto para acompañarlo)</span>
                            </div>
                        )}
                        {voice.error && <p className="text-xs text-danger">{voice.error}</p>}
                        <div className="flex gap-2">
                            {voice.state !== 'idle' ? (
                                <RecorderBar voice={voice} onSend={(f) => send(null, f)} sending={loading} />
                            ) : (
                                <>
                                    <label className="inline-flex items-center rounded-control px-3 py-2 bg-surface border border-line hover:bg-raised cursor-pointer" title="Enviar imagen o documento como cliente">
                                        <Icon name="clip" /><span className="sr-only">Adjuntar archivo</span>
                                        <input ref={fileRef} type="file" className="hidden" accept={accept} onChange={(e) => setFile(e.target.files[0] ?? null)} />
                                    </label>
                                    <input value={text} onChange={(e) => setText(e.target.value)} disabled={loading} placeholder="Escribe como cliente" aria-label="Mensaje" className="flex-1 py-2.5!" autoFocus />
                                    {!text.trim() && !file
                                        ? <MicButton voice={voice} disabled={loading} />
                                        : <Button type="submit" className="px-3.5!" disabled={loading} aria-label="Enviar"><Icon name="send" /></Button>}
                                </>
                            )}
                        </div>
                    </form>
                </Card>

                <Card className="p-5 text-sm h-fit">
                    <h2 className="font-semibold mb-3">Lead capturado (en vivo)</h2>
                    {!lead ? <p className="text-muted">Todavía no hay datos. Cuando muestres interés el bot empezará a registrarlos.</p> : (
                        <div className="space-y-1.5">
                            <div><span className="text-muted">Estado:</span> {lead.status}</div>
                            <div><span className="text-muted">Nombre:</span> {lead.name || '—'}</div>
                            <div><span className="text-muted">Interés:</span> {lead.interest || '—'}</div>
                            {Object.entries(lead.data ?? {}).map(([k, v]) => <div key={k}><span className="text-muted">{k}:</span> {String(v)}</div>)}
                            {lead.summary && <div className="pt-2 border-t border-line text-muted">{lead.summary}</div>}
                        </div>
                    )}
                    {error && <p className="mt-3 text-danger text-xs">{error}</p>}
                </Card>
            </div>
        </Page>
    );
}
