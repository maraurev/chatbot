import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from './Icon';
import { Button, Chip, cx, Field, Modal } from './ui';
import { route } from '../lib/route';

const RATING_SHORT = { bueno: 'bueno', regular: 'regular', malo: 'no recomendable' };

/** Etiquetas de las pestañas donde está el contacto: "Cliente · bueno", "Proveedor". */
export function TagChips({ tags, className, onClick }) {
    if (!tags?.length) return null;
    return (
        <span className={cx('inline-flex flex-wrap gap-1', className)}>
            {tags.map((t) => (
                <Chip key={t.typeId} tone={t.rating ? t.tone : 'brand'} className={cx('py-0!', onClick && 'cursor-pointer hover:opacity-80')}
                      onClick={onClick ? (e) => { e.preventDefault(); e.stopPropagation(); onClick(t); } : undefined}>
                    <Icon name="star" className="w-3 h-3" />{t.label}{t.rating ? ` · ${RATING_SHORT[t.rating]}` : ''}
                </Chip>
            ))}
        </span>
    );
}

/** Calificación sola (en la tabla de una pestaña). */
export function RatingChip({ rating, tone }) {
    if (!rating) return <span className="text-muted">Sin calificar</span>;
    return <Chip tone={tone}><Icon name="star" className="w-3 h-3" />{RATING_SHORT[rating][0].toUpperCase() + RATING_SHORT[rating].slice(1)}</Chip>;
}

/** Aviso para el asesor si en alguna pestaña está marcado como no recomendable. */
export function ClientWarning({ contact, className }) {
    const bad = (contact?.memberships ?? []).filter((m) => m.rating === 'malo');
    if (!bad.length) return null;
    return (
        <div className={cx('space-y-1.5', className)}>
            {bad.map((m) => (
                <div key={m.typeId} className="flex gap-2.5 items-start rounded-panel border border-danger/30 bg-danger-soft px-4 py-2.5 text-sm" role="note">
                    <Icon name="alert" className="w-4 h-4 mt-0.5 text-danger shrink-0" />
                    <p><strong className="text-danger">{m.label} no recomendable.</strong>{m.notes ? ` ${m.notes}` : ' Revisa su historial antes de comprometer algo.'}</p>
                </div>
            ))}
        </div>
    );
}

/**
 * "Guardar como…": elige la pestaña (Cliente, Proveedor…), la calificación y notas.
 * Con `editing` (una de sus pestañas) edita esa y permite quitarlo de ella.
 */
export function SaveAsModal({ open, onClose, contact, ratings, suggestedName, editing = null, stay = true }) {
    const { contactTypes } = usePage().props;
    const taken = (contact.memberships ?? []).map((m) => m.typeId);
    const available = editing ? contactTypes.filter((t) => t.id === editing.typeId) : contactTypes.filter((t) => !taken.includes(t.id));
    const [data, setData] = useState({ type_id: '', name: '', rating: '', notes: '' });
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState({});
    const [confirmRemove, setConfirmRemove] = useState(false);

    useEffect(() => {
        if (!open) return;
        setErrors({}); setConfirmRemove(false);
        setData({
            type_id: String(editing?.typeId ?? available[0]?.id ?? ''),
            name: contact.name || suggestedName || '',
            rating: editing?.rating ?? '',
            notes: editing?.notes ?? '',
        });
    }, [open]);

    const type = contactTypes.find((t) => String(t.id) === String(data.type_id));
    const save = (e) => {
        e?.preventDefault();
        setBusy(true);
        router.post(route('clients.store', contact.id), data, { preserveScroll: true, preserveState: true, onSuccess: onClose, onError: setErrors, onFinish: () => setBusy(false) });
    };
    const remove = () => {
        setBusy(true);
        router.delete(route('clients.destroy', contact.id), {
            data: { type_id: editing.typeId, ...(stay ? { stay: 1 } : {}) }, preserveScroll: stay, preserveState: stay,
            onSuccess: onClose, onFinish: () => setBusy(false),
        });
    };

    if (!editing && available.length === 0) {
        return (
            <Modal open={open} onClose={onClose} title="Guardar como…" size="sm" footer={<Button variant="quiet" onClick={onClose}>Cerrar</Button>}>
                <p className="text-sm">Ya está en todas las pestañas.</p>
            </Modal>
        );
    }

    return (
        <Modal open={open} onClose={onClose} title={editing ? `Editar ${editing.label?.toLowerCase()}` : 'Guardar como…'}
               footer={confirmRemove ? (
                   <>
                       <Button variant="quiet" onClick={() => setConfirmRemove(false)}>Cancelar</Button>
                       <Button variant="danger" onClick={remove} loading={busy}>Quitar de {editing.type}</Button>
                   </>
               ) : (
                   <>
                       {editing && <button type="button" onClick={() => setConfirmRemove(true)} disabled={busy} className="mr-auto text-sm font-medium text-danger hover:underline">Quitar de {editing.type}</button>}
                       <Button variant="quiet" onClick={onClose}>Cancelar</Button>
                       <Button onClick={save} loading={busy}>{editing ? 'Guardar cambios' : `Guardar como ${type?.singular?.toLowerCase() ?? ''}`}</Button>
                   </>
               )}>
            {confirmRemove ? (
                <p className="text-sm rounded-panel border border-danger/30 bg-danger-soft px-3 py-2.5">
                    Saldrá de <strong>{editing.type}</strong>, junto con su calificación, notas y los datos de esa tabla. Sus conversaciones y leads se conservan.
                </p>
            ) : (
                <form onSubmit={save} className="space-y-4">
                    {!editing && (
                        <Field label="¿Dónde lo guardas?" hint={taken.length ? 'Puede estar en varias pestañas a la vez.' : null}>
                            {(id) => (
                                <div className="flex flex-wrap gap-2" role="radiogroup" id={id}>
                                    {available.map((t) => (
                                        <button key={t.id} type="button" role="radio" aria-checked={String(t.id) === String(data.type_id)} onClick={() => setData({ ...data, type_id: String(t.id) })}
                                                className={cx('rounded-full px-3 py-1.5 text-sm font-medium border', String(t.id) === String(data.type_id) ? 'bg-brand text-brand-ink border-brand' : 'bg-surface border-line text-muted hover:text-ink')}>
                                            {t.singular}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </Field>
                    )}
                    {type?.isSystem && !editing && <p className="text-sm text-muted">Cuando vuelva a escribir, el bot lo saludará por su nombre y no le pedirá otra vez sus datos.</p>}
                    {contact.personalMode && <p className="text-sm rounded-panel border border-pool/30 bg-pool-soft px-3 py-2">Este número está en la lista de personales. Al guardarlo, el bot vuelve a atenderlo.</p>}
                    <Field label="Nombre" error={errors.name}>
                        {(id) => <input id={id} value={data.name} onChange={(e) => setData({ ...data, name: e.target.value })} className="w-full" placeholder="Cómo se llama" />}
                    </Field>
                    <fieldset>
                        <legend className="text-sm font-medium mb-1.5">Calificación <span className="text-muted font-normal">(solo la ve tu equipo)</span></legend>
                        <div className="flex flex-wrap gap-2" role="radiogroup">
                            {[{ value: '', label: 'Sin calificar', tone: 'quiet' }, ...ratings].map((r) => (
                                <button key={r.value || 'none'} type="button" role="radio" aria-checked={data.rating === r.value} onClick={() => setData({ ...data, rating: r.value })}
                                        className={cx('rounded-full px-3 py-1.5 text-sm font-medium border',
                                            data.rating === r.value
                                                ? { brand: 'bg-brand text-brand-ink border-brand', pool: 'bg-pool text-white border-pool', danger: 'bg-danger text-white border-danger', quiet: 'bg-ink text-surface border-ink' }[r.tone]
                                                : 'bg-surface border-line text-muted hover:text-ink')}>
                                    {r.label}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <Field label="Notas para el equipo" hint="Por qué esa calificación: paga puntual, entrega a tiempo, pidió crédito y no pagó…" error={errors.notes}>
                        {(id) => <textarea id={id} rows={3} value={data.notes} onChange={(e) => setData({ ...data, notes: e.target.value })} className="w-full" />}
                    </Field>
                </form>
            )}
        </Modal>
    );
}

/** Tarjeta lateral de la conversación: en qué pestañas está y "Guardar como…". */
export function ClientCard({ contact, ratings, suggestedName, isAdmin, conversationId }) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [personal, setPersonal] = useState(false);
    const tags = contact.memberships ?? [];

    return (
        <div className="space-y-3 text-sm">
            <div className="flex items-center gap-2">
                <h2 className="font-bold flex-1">Contacto</h2>
                {tags.length > 0 && <Button variant="quiet" size="sm" href={route('clients.show', contact.id)}>Ver ficha</Button>}
            </div>
            {tags.length > 0 ? (
                <>
                    <TagChips tags={tags} onClick={(t) => setEditing(t)} />
                    {tags.filter((t) => t.notes).map((t) => <p key={t.typeId} className="text-muted whitespace-pre-line"><span className="font-medium text-ink">{t.label}:</span> {t.notes}</p>)}
                    <p className="text-xs text-muted">Toca una etiqueta para editar su calificación o quitarlo de esa pestaña.</p>
                </>
            ) : (
                <p className="text-muted">Si vale la pena recordarlo, guárdalo como cliente, proveedor u otro. El bot reconoce a los clientes cuando vuelven.</p>
            )}
            <Button variant="quiet" className="w-full" onClick={() => setOpen(true)}><Icon name="user-check" className="w-4 h-4" />Guardar como…</Button>
            {isAdmin && tags.length === 0 && !contact.personalMode && (
                <button type="button" onClick={() => setPersonal(true)} className="flex items-center gap-1.5 text-xs text-muted hover:text-ink">
                    <Icon name="bell-off" className="w-3.5 h-3.5" />Es un familiar o conocido: no atender con el bot
                </button>
            )}

            <SaveAsModal open={open} onClose={() => setOpen(false)} contact={contact} ratings={ratings} suggestedName={suggestedName} />
            <SaveAsModal open={!!editing} onClose={() => setEditing(null)} contact={contact} ratings={ratings} editing={editing} />
            <PersonalModal open={personal} onClose={() => setPersonal(false)} conversationId={conversationId} contact={contact} />
        </div>
    );
}

/** Confirmación rápida para pasar un número a la lista de personales desde la conversación. */
export function PersonalModal({ open, onClose, conversationId, contact }) {
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => { if (open) setNote(contact.personalNote ?? ''); }, [open]);
    const save = (e) => {
        e?.preventDefault();
        setBusy(true);
        router.post(route('personal.conversation', conversationId), { note }, { preserveScroll: true, preserveState: true, onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title="No atender con el bot" size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy}>No atender con el bot</Button></>}>
            <form onSubmit={save} className="space-y-3 text-sm">
                <p>El bot dejará de responder a <strong>{contact.phone}</strong> en todas las líneas. Sus mensajes seguirán llegando a <strong>Conversaciones › Personales</strong>, sin crear leads ni gastar IA.</p>
                <Field label="¿Quién es?" hint="Opcional. Ej.: Mamá, primo Luis.">
                    {(id) => <input id={id} value={note} onChange={(e) => setNote(e.target.value)} className="w-full" />}
                </Field>
            </form>
        </Modal>
    );
}
