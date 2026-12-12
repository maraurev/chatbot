import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import ChatThread from '../../components/Chat';
import ConversationList from '../../components/ConversationList';
import Icon from '../../components/Icon';
import { StatusChip } from '../../components/lead';
import { ClientCard, ClientChip, ClientWarning } from '../../components/client';
import { MicButton, RecorderBar, useVoiceRecorder } from '../../components/VoiceRecorder';
import { Button, Card, Chip, Field, Modal } from '../../components/ui';
import { Page } from '../../components/ui';
import { route } from '../../lib/route';

export default function ConversationShow({ conversation: c, messages, list, lead, sellers, accept, maxMb, contact, ratings }) {
    const { auth } = usePage().props;
    usePoll(3000, { only: ['conversation', 'messages', 'list', 'lead', 'contact'] });
    const [assignTo, setAssignTo] = useState(c.assigneeId ?? '');
    useEffect(() => setAssignTo(c.assigneeId ?? ''), [c.assigneeId]);

    const [deleting, setDeleting] = useState(false);
    const post = (name, data = {}) => router.post(route(name, c.id), data, { preserveScroll: true, preserveState: true });

    return (
        <Page title={c.name} back={route('conversations.index', c.personal ? { filtro: 'personales' } : {})} wide>
            <Head title={c.name} />
            <div className="grid lg:grid-cols-[300px_1fr] min-[1500px]:grid-cols-[320px_1fr_300px] gap-6 items-start">
                <Card className="overflow-hidden hidden lg:block lg:sticky lg:top-24 max-h-[calc(100dvh-8rem)] overflow-y-auto scroll-thin">
                    <ConversationList items={list} activeId={c.id} />
                </Card>

                <Card className="overflow-hidden flex flex-col">
                    <div className="px-4 sm:px-5 py-3 border-b border-line flex flex-wrap items-center gap-2">
                        <div className="flex-1 min-w-0">
                            <div className="font-semibold truncate">{c.phone}</div>
                            <div className="flex flex-wrap gap-1 mt-1">
                                <Chip className="py-0!">{c.lineLabel}</Chip>
                                {c.personal ? (
                                    <Chip tone="bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300" className="py-0!"><Icon name="bell-off" className="w-3 h-3" />Personal{c.personalNote ? ` · ${c.personalNote}` : ''}</Chip>
                                ) : (
                                    <>
                                        <ClientChip client={c.client} className="py-0!" />
                                        {c.assignee ? <Chip tone="brand" className="py-0!">{c.assignee}</Chip> : <Chip tone="pool" className="py-0!">En la bolsa</Chip>}
                                        <Chip tone={c.botActive ? 'brand' : 'bg-chat-agent text-ink'} className="py-0!">{c.botActive ? 'Responde el bot' : 'Atiende una persona'}</Chip>
                                    </>
                                )}
                            </div>
                        </div>
                        {c.personal && auth.isAdmin && (
                            <Button variant="quiet" size="sm" onClick={() => post('personal.conversation', { undo: 1 })} title="El bot vuelve a atender este número">Atender con el bot</Button>
                        )}
                        {!c.personal && c.inPool && <Button variant="pool" size="sm" onClick={() => post('conversations.take')}>Tomar</Button>}
                        {!c.personal && c.canManage && (
                            <Button variant="quiet" size="sm" onClick={() => post('conversations.toggle')} title={c.botActive ? 'El bot deja de responder y atiendes tú' : 'El bot vuelve a responder'}>
                                <Icon name={c.botActive ? 'pause' : 'play'} className="w-4 h-4" />{c.botActive ? 'Pausar bot' : 'Reactivar bot'}
                            </Button>
                        )}
                        {auth.isAdmin && (
                            <Button variant="quiet" size="sm" onClick={() => setDeleting(true)} title="Eliminar conversación" aria-label="Eliminar conversación">
                                <Icon name="trash" className="w-4 h-4" />
                            </Button>
                        )}
                    </div>

                    {c.personal && <p className="px-4 sm:px-5 py-2 text-sm border-b border-line bg-raised text-muted">Número personal: el bot no responde, no se crean leads y los mensajes se borran solos después de unos días.</p>}
                    <ClientWarning contact={contact} className="mx-3 mt-3" />
                    <ChatThread messages={messages} className="h-[calc(100dvh-20rem)] min-h-[320px]" />
                    <Composer c={c} accept={accept} maxMb={maxMb} isAdmin={auth.isAdmin} />
                </Card>
                {auth.isAdmin && <DeleteConversationModal open={deleting} onClose={() => setDeleting(false)} c={c} />}

                <aside className="space-y-6 lg:col-start-2 min-[1500px]:col-start-auto min-[1500px]:sticky min-[1500px]:top-24 grid sm:grid-cols-2 min-[1500px]:grid-cols-1 gap-6 space-y-0! items-start">
                    {!c.personal && (
                        <Card className="p-4 sm:p-5">
                            <ClientCard contact={contact} ratings={ratings} suggestedName={lead?.name} isAdmin={auth.isAdmin} conversationId={c.id} />
                        </Card>
                    )}

                    {auth.isAdmin && !c.personal && (
                        <Card className="p-4 sm:p-5 space-y-2">
                            <h2 className="font-bold">Asesor</h2>
                            <select value={assignTo} onChange={(e) => setAssignTo(e.target.value)} className="w-full" aria-label="Asignar a">
                                <option value="">Devolver a la bolsa</option>
                                {sellers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </select>
                            <Button variant="quiet" className="w-full" onClick={() => post('conversations.assign', { user_id: assignTo || null })}>Asignar</Button>
                            <p className="hint">Asesores de esta línea y administradores.</p>
                        </Card>
                    )}

                    {!c.personal && <Card className="p-4 sm:p-5 text-sm">
                        <h2 className="font-bold mb-3">Lead</h2>
                        {lead ? (
                            <div className="space-y-2">
                                <StatusChip status={lead.status} />
                                <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 mt-2">
                                    <dt className="text-muted">Nombre</dt><dd>{lead.name || '—'}</dd>
                                    <dt className="text-muted">Interés</dt><dd>{lead.interest || '—'}</dd>
                                    {Object.entries(lead.data).map(([k, v]) => <div key={k} className="contents"><dt className="text-muted">{k.replaceAll('_', ' ')}</dt><dd>{String(v)}</dd></div>)}
                                </dl>
                                {lead.summary && <p className="pt-3 mt-2 border-t border-line text-muted">{lead.summary}</p>}
                                {auth.modules.includes('leads') && <Link href={route('leads.show', lead.id)} className="link inline-block mt-2">Ver y editar el lead</Link>}
                            </div>
                        ) : (
                            <p className="text-muted">El bot aún no registró un lead para este cliente en esta línea.</p>
                        )}
                    </Card>}
                </aside>
            </div>
        </Page>
    );
}

function Composer({ c, accept, maxMb, isAdmin }) {
    const form = useForm({ body: '', file: null, voice: null });
    const fileRef = useRef(null);
    const textRef = useRef(null);
    const voice = useVoiceRecorder();

    useEffect(() => {
        const el = textRef.current;
        if (!el) return;
        el.style.height = 'auto';
        el.style.height = el.scrollHeight + 'px';
    }, [form.data.body]);

    const send = (e) => {
        e?.preventDefault();
        if (!form.data.body.trim() && !form.data.file) return;
        form.transform((d) => ({ body: d.body, file: d.file }));
        form.post(route('conversations.reply', c.id), {
            preserveScroll: true,
            forceFormData: !!form.data.file,
            onSuccess: () => { form.reset(); if (fileRef.current) fileRef.current.value = ''; },
        });
    };

    // La nota de voz se envía sola, sin el texto escrito
    const sendVoice = (file) => {
        form.transform(() => ({ voice: file }));
        form.post(route('conversations.reply', c.id), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => voice.discard(),
        });
    };

    const empty = !form.data.body.trim() && !form.data.file;
    const busy = voice.state !== 'idle';

    return (
        <form onSubmit={send} className="border-t border-line p-3 space-y-2">
            {c.windowClosed && <p className="rounded-panel border px-4 py-2 text-sm bg-pool-soft border-pool/30">Pasaron más de 24 horas desde el último mensaje del cliente: WhatsApp solo permite enviarle plantillas aprobadas.</p>}
            {(form.errors.body || form.errors.file || form.errors.voice || voice.error) && <p className="text-sm text-danger" role="alert">{form.errors.body || form.errors.file || form.errors.voice || voice.error}</p>}
            {form.data.file && !busy && (
                <div className="flex items-center gap-2 text-sm">
                    <Chip><Icon name="clip" className="w-3.5 h-3.5" />{form.data.file.name}</Chip>
                    <button type="button" className="text-muted hover:text-danger text-xs" onClick={() => { form.setData('file', null); fileRef.current.value = ''; }}>Quitar</button>
                    <span className="text-xs text-muted">El texto irá como pie del archivo.</span>
                </div>
            )}
            <div className="flex items-end gap-2">
                {busy ? (
                    <RecorderBar voice={voice} onSend={sendVoice} sending={form.processing} />
                ) : (
                    <>
                        <label className="inline-flex items-center rounded-control px-3 py-2 bg-surface border border-line hover:bg-raised cursor-pointer" title={`Adjuntar archivo (hasta ${maxMb} MB)`}>
                            <Icon name="clip" /><span className="sr-only">Adjuntar archivo</span>
                            <input ref={fileRef} type="file" className="hidden" accept={accept} onChange={(e) => form.setData('file', e.target.files[0] ?? null)} />
                        </label>
                        <textarea ref={textRef} rows={1} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder="Escribe un mensaje" aria-label="Mensaje"
                                  className="flex-1 py-2.5! resize-none max-h-40"
                                  onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } }} />
                        {/* Sin texto ni archivo: micrófono. Con texto: enviar (como en WhatsApp) */}
                        {empty
                            ? <MicButton voice={voice} disabled={c.windowClosed} />
                            : <Button type="submit" className="px-3.5!" loading={form.processing} aria-label="Enviar"><Icon name="send" /></Button>}
                    </>
                )}
            </div>
            <p className="text-[11px] text-muted">
                Sale por {c.lineName}, el número al que escribió el cliente. Enter envía, Shift+Enter hace un salto de línea. Con la caja vacía, el micrófono graba una nota de voz.
                {c.inPool && !isAdmin && ' Al responder, la conversación pasa a ser tuya.'}
            </p>
        </form>
    );
}

/** Solo administradores: se pide el motivo, que queda en el historial de eliminadas. */
function DeleteConversationModal({ open, onClose, c }) {
    const form = useForm({ reason: '', reset_leads: true });
    useEffect(() => { if (open) form.reset(); }, [open]);
    const submit = (e) => {
        e?.preventDefault();
        form.delete(route('conversations.destroy', c.id), { onSuccess: onClose });
    };
    return (
        <Modal open={open} onClose={onClose} title="Eliminar conversación"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button>
                   <Button variant="danger" onClick={submit} loading={form.processing} disabled={form.data.reason.trim().length < 5}>Eliminar conversación</Button></>}>
            <form onSubmit={submit} className="space-y-4 text-sm">
                <p>Se borrarán los mensajes y archivos de la conversación con <strong>{c.name}</strong> en {c.lineLabel}. No se puede deshacer.</p>
                <label className="flex gap-2.5 items-start rounded-control border border-line px-3 py-2.5 cursor-pointer">
                    <input type="checkbox" className="mt-0.5" checked={form.data.reset_leads} onChange={(e) => form.setData('reset_leads', e.target.checked)} />
                    <span>
                        <span className="font-medium block">Atenderlo como cliente nuevo si vuelve a escribir</span>
                        <span className="text-muted">Borra también sus leads abiertos en esta línea, para que el bot empiece de cero. Los leads ganados o perdidos se conservan siempre.</span>
                    </span>
                </label>
                {c.client && <p className="text-muted">Sigue guardado como cliente: el bot lo saludará por su nombre. Si no quieres eso, quítalo desde Clientes.</p>}
                <Field label="Motivo" hint="Queda en Conversaciones › Eliminadas, junto con tu nombre y la fecha." error={form.errors.reason} required>
                    {(id) => <textarea id={id} rows={3} autoFocus value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="w-full" placeholder="Ej.: número equivocado, spam, pedido del cliente…" />}
                </Field>
            </form>
        </Modal>
    );
}
