import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ClientWarning, RatingChip, SaveAsModal } from '../../components/client';
import { ClientDataCard } from '../../components/ClientFields';
import Icon from '../../components/Icon';
import { StatusChip } from '../../components/lead';
import { Button, Card, Chip, cx, Empty, Modal, Page } from '../../components/ui';
import { route } from '../../lib/route';

/** Ficha del contacto: una sección por cada pestaña donde está (Cliente, Proveedor…), con su propia tabla. */
export default function ContactShow({ client, sections, types, leads, conversations, stats, ratings }) {
    const [editing, setEditing] = useState(null);
    const [adding, setAdding] = useState(false);
    const [moving, setMoving] = useState(null);
    const title = client.name || client.phone;
    const phone = client.phone.replace(/\D/g, '');
    const back = sections[0] ? route('clients.index', { tipo: sections[0].typeId }) : route('clients.index');
    const tag = (s) => ({ typeId: s.typeId, type: s.type, label: s.singular, rating: s.rating, notes: s.notes });

    return (
        <Page title={title} back={back}
              actions={<Button variant="quiet" onClick={() => setAdding(true)}><Icon name="plus" className="w-4 h-4" />Agregar a otra pestaña</Button>}>
            <Head title={title} />
            <div className="grid lg:grid-cols-[360px_1fr] gap-6 items-start">
                <div className="space-y-4">
                    <Card className="p-5 space-y-3 text-sm">
                        <div>
                            <div className="text-lg font-bold">{title}</div>
                            <div className="text-muted">{client.phone}</div>
                        </div>
                        <div className="flex flex-wrap gap-1.5">{sections.map((s) => <Chip key={s.typeId} tone="brand">{s.singular}</Chip>)}</div>
                        <dl className="grid grid-cols-3 gap-2 text-center">
                            {[['Atenciones', stats.requests], ['Concretadas', stats.won], ['No concretadas', stats.lost], ['Reclamos', stats.complaints], ['Observaciones', stats.remarks]].map(([k, v]) => (
                                <div key={k} className="rounded-control bg-raised py-2"><dd className="text-xl font-bold tabular-nums">{v}</dd><dt className="text-xs text-muted">{k}</dt></div>
                            ))}
                        </dl>
                        {client.channel === 'whatsapp' && <a target="_blank" rel="noopener" href={`https://wa.me/${phone}`} className="link inline-flex items-center gap-1">Abrir en WhatsApp <Icon name="external" className="w-3.5 h-3.5" /></a>}
                    </Card>

                    {sections.map((s) => (
                        <Card key={s.typeId} className="p-5 space-y-4 text-sm">
                            <div className="flex items-center gap-2">
                                <h2 className="font-bold flex-1"><Link href={route('clients.index', { tipo: s.typeId })} className="hover:underline">{s.type}</Link></h2>
                                <Button variant="quiet" size="sm" onClick={() => setEditing(tag(s))} title="Calificación y notas"><Icon name="edit" className="w-3.5 h-3.5" /></Button>
                                <Button variant="quiet" size="sm" onClick={() => setMoving(s)} title={`Mover a otra pestaña`}><Icon name="arrow-right" className="w-3.5 h-3.5" /></Button>
                            </div>
                            <div className="flex flex-wrap gap-1.5 items-center">
                                <RatingChip rating={s.rating} tone={s.ratingTone} />
                                <Chip>Desde {s.since}</Chip>
                            </div>
                            {s.notes && <p className="text-muted whitespace-pre-line">{s.notes}</p>}
                            {s.markedBy && <p className="text-xs text-muted">Lo guardó {s.markedBy}.</p>}
                            <div className="border-t border-line pt-4">
                                <ClientDataCard contactId={client.id} typeId={s.typeId} data={s.data} fields={s.fields} title={`Ficha de ${s.singular.toLowerCase()}`} />
                            </div>
                        </Card>
                    ))}
                </div>

                <div className="space-y-6">
                    <ClientWarning contact={client} />
                    <Card className="overflow-hidden">
                        <h2 className="font-bold px-5 py-3 border-b border-line">Pedidos y atenciones</h2>
                        {leads.length === 0 ? <Empty title="Aún no tiene pedidos registrados" /> : (
                            <ol className="divide-y divide-line">
                                {leads.map((l) => {
                                    const body = (
                                        <div className="flex items-start gap-3">
                                            <div className="w-20 shrink-0 text-xs text-muted tabular-nums pt-0.5">{l.date}</div>
                                            <div className="flex-1 min-w-0">
                                                <div className="font-medium">{l.interest || 'Consulta'}</div>
                                                {l.category && <div className="text-xs text-muted">{l.category}</div>}
                                                {l.summary && <p className="text-sm text-muted mt-0.5 line-clamp-2">{l.summary}</p>}
                                                <div className="text-xs text-muted mt-1">{[l.line, l.assignee].filter(Boolean).join(' · ')}</div>
                                            </div>
                                            <StatusChip status={l.status} />
                                        </div>
                                    );
                                    return <li key={l.id}>{l.canOpen ? <Link href={route('leads.show', l.id)} className="block px-5 py-3 hover:bg-raised">{body}</Link> : <div className="px-5 py-3">{body}</div>}</li>;
                                })}
                            </ol>
                        )}
                    </Card>

                    {conversations.length > 0 && (
                        <Card className="overflow-hidden">
                            <h2 className="font-bold px-5 py-3 border-b border-line">Conversaciones</h2>
                            <ul className="divide-y divide-line">
                                {conversations.map((c) => (
                                    <li key={c.id}>
                                        <Link href={route('conversations.show', c.id)} className="flex items-center gap-3 px-5 py-3 hover:bg-raised text-sm">
                                            <Icon name="chats" className="w-4 h-4 text-muted" />
                                            <span className="flex-1">{c.line ?? 'Sin línea'}{c.assignee && <span className="text-muted"> · {c.assignee}</span>}</span>
                                            <span className="text-xs text-muted">{c.when}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            </div>
            <SaveAsModal open={!!editing} onClose={() => setEditing(null)} contact={client} ratings={ratings} editing={editing} stay={sections.length > 1} />
            <SaveAsModal open={adding} onClose={() => setAdding(false)} contact={client} ratings={ratings} />
            <MoveSection open={!!moving} onClose={() => setMoving(null)} section={moving} types={types} sections={sections} contactId={client.id} />
        </Page>
    );
}

function MoveSection({ open, onClose, section, types, sections, contactId }) {
    const [to, setTo] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    useEffect(() => { if (open) { setTo(''); setError(''); } }, [open]);
    if (!section) return null;
    const taken = sections.map((s) => s.typeId);
    const options = types.filter((t) => !taken.includes(t.id));
    const save = () => {
        setBusy(true);
        router.post(route('clients.move', contactId), { from: section.typeId, to }, { preserveScroll: true, onSuccess: onClose, onError: (e) => setError(e.to ?? Object.values(e)[0]), onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={`Mover de ${section.type}`} size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy} disabled={!to}>Mover</Button></>}>
            <div className="space-y-3 text-sm">
                <p>Saldrá de {section.type}. Los datos de las columnas que existen en las dos pestañas (mismo nombre) se conservan; los demás se descartan.</p>
                {options.length === 0 ? <p className="text-muted">Ya está en todas las demás pestañas.</p> : (
                    <div className="flex flex-wrap gap-2" role="radiogroup">
                        {options.map((t) => (
                            <button key={t.id} type="button" role="radio" aria-checked={String(to) === String(t.id)} onClick={() => setTo(t.id)}
                                    className={cx('rounded-full px-3 py-1.5 text-sm font-medium border', String(to) === String(t.id) ? 'bg-brand text-brand-ink border-brand' : 'bg-surface border-line text-muted hover:text-ink')}>
                                {t.name}
                            </button>
                        ))}
                    </div>
                )}
                {error && <p className="text-danger" role="alert">{error}</p>}
            </div>
        </Modal>
    );
}
