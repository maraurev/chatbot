import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from './Icon';
import { Button, Chip, cx, Field, Modal } from './ui';
import { route } from '../lib/route';

/** Marca de cliente (con su calificación, si tiene). La calificación solo la ve el equipo. */
export function ClientChip({ client, className }) {
    if (!client) return null;
    const labels = { bueno: 'Cliente · bueno', regular: 'Cliente · regular', malo: 'Cliente · no recomendable' };
    return <Chip tone={client.tone ?? 'brand'} className={className}><Icon name="star" className="w-3 h-3" />{labels[client.rating] ?? 'Cliente'}</Chip>;
}

/** Aviso para el asesor cuando el cliente está marcado como no recomendable. */
export function ClientWarning({ contact, className }) {
    if (!contact?.isClient || contact.rating !== 'malo') return null;
    return (
        <div className={cx('flex gap-2.5 items-start rounded-panel border border-danger/30 bg-danger-soft px-4 py-2.5 text-sm', className)} role="note">
            <Icon name="alert" className="w-4 h-4 mt-0.5 text-danger shrink-0" />
            <p><strong className="text-danger">Cliente no recomendable.</strong>{contact.notes ? ` ${contact.notes}` : ' Revisa su historial antes de comprometer algo.'}</p>
        </div>
    );
}

/** Ventana para guardar como cliente o editar su calificación y notas. */
export function ClientModal({ open, onClose, contact, ratings, suggestedName, stay = true }) {
    const [data, setData] = useState({ name: '', rating: '', notes: '' });
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState({});
    useEffect(() => {
        if (open) setData({ name: contact.name || suggestedName || '', rating: contact.rating ?? '', notes: contact.notes ?? '' });
    }, [open]);

    const save = (e) => {
        e?.preventDefault();
        setBusy(true);
        router.post(route('clients.store', contact.id), data, {
            preserveScroll: true, preserveState: true,
            onSuccess: onClose, onError: setErrors, onFinish: () => setBusy(false),
        });
    };
    const remove = () => {
        setBusy(true);
        router.delete(route('clients.destroy', contact.id), { data: stay ? { stay: 1 } : {}, preserveScroll: stay, preserveState: stay, onSuccess: onClose, onFinish: () => setBusy(false) });
    };

    return (
        <Modal open={open} onClose={onClose} title={contact.isClient ? 'Editar cliente' : 'Guardar como cliente'}
               footer={<>
                   {contact.isClient && <button type="button" onClick={remove} disabled={busy} className="mr-auto text-sm font-medium text-danger hover:underline">Quitar de clientes</button>}
                   <Button variant="quiet" onClick={onClose}>Cancelar</Button>
                   <Button onClick={save} loading={busy}>{contact.isClient ? 'Guardar cambios' : 'Guardar como cliente'}</Button>
               </>}>
            <form onSubmit={save} className="space-y-4">
                {!contact.isClient && (
                    <p className="text-sm text-muted">Cuando vuelva a escribir, el bot lo saludará por su nombre y no le pedirá otra vez sus datos. Su historial de pedidos queda en Clientes.</p>
                )}
                {contact.personalMode && <p className="text-sm rounded-panel border border-pool/30 bg-pool-soft px-3 py-2">Este número está en la lista de personales. Al guardarlo como cliente, el bot vuelve a atenderlo.</p>}
                <Field label="Nombre" error={errors.name}>
                    {(id) => <input id={id} value={data.name} onChange={(e) => setData({ ...data, name: e.target.value })} className="w-full" placeholder="Cómo se llama el cliente" />}
                </Field>
                <fieldset>
                    <legend className="text-sm font-medium mb-1.5">Calificación <span className="text-muted font-normal">(solo la ve tu equipo; el bot no)</span></legend>
                    <div className="flex flex-wrap gap-2" role="radiogroup">
                        {[{ value: '', label: 'Sin calificar', tone: 'quiet' }, ...ratings].map((r) => (
                            <button key={r.value || 'none'} type="button" role="radio" aria-checked={data.rating === r.value}
                                    onClick={() => setData({ ...data, rating: r.value })}
                                    className={cx('rounded-full px-3 py-1.5 text-sm font-medium border transition-colors',
                                        data.rating === r.value
                                            ? { brand: 'bg-brand text-brand-ink border-brand', pool: 'bg-pool text-white border-pool', danger: 'bg-danger text-white border-danger', quiet: 'bg-ink text-surface border-ink' }[r.tone]
                                            : 'bg-surface border-line text-muted hover:text-ink')}>
                                {r.label}
                            </button>
                        ))}
                    </div>
                </fieldset>
                <Field label="Notas para el equipo" hint="Por qué esa calificación: pagó puntual, pidió crédito y no pagó, compra cada temporada…" error={errors.notes}>
                    {(id) => <textarea id={id} rows={3} value={data.notes} onChange={(e) => setData({ ...data, notes: e.target.value })} className="w-full" />}
                </Field>
            </form>
        </Modal>
    );
}

/** Tarjeta lateral de la conversación: cliente sí/no, calificación y acciones. */
export function ClientCard({ contact, ratings, suggestedName, isAdmin, conversationId }) {
    const [open, setOpen] = useState(false);
    const [personal, setPersonal] = useState(false);

    return (
        <div className="space-y-3 text-sm">
            <div className="flex items-center gap-2">
                <h2 className="font-bold flex-1">Cliente</h2>
                {contact.isClient && <Button variant="quiet" size="sm" onClick={() => setOpen(true)}><Icon name="edit" className="w-3.5 h-3.5" />Editar</Button>}
            </div>
            {contact.isClient ? (
                <>
                    <div className="flex flex-wrap gap-1.5">
                        <ClientChip client={{ rating: contact.rating, tone: contact.ratingTone === 'quiet' ? 'brand' : contact.ratingTone }} />
                        <Chip>Desde {contact.since}</Chip>
                        <Chip>{contact.requests} {contact.requests === 1 ? 'pedido' : 'pedidos'}</Chip>
                    </div>
                    {contact.notes && <p className="text-muted whitespace-pre-line">{contact.notes}</p>}
                    <Button variant="quiet" size="sm" href={route('clients.show', contact.id)}>Ver historial del cliente</Button>
                </>
            ) : (
                <>
                    <p className="text-muted">Si ya lo atendiste y vale la pena recordarlo, guárdalo: el bot lo reconocerá cuando vuelva.</p>
                    <Button variant="quiet" className="w-full" onClick={() => setOpen(true)}><Icon name="user-check" className="w-4 h-4" />Guardar como cliente</Button>
                </>
            )}
            {isAdmin && !contact.isClient && !contact.personalMode && (
                <button type="button" onClick={() => setPersonal(true)} className="flex items-center gap-1.5 text-xs text-muted hover:text-ink">
                    <Icon name="bell-off" className="w-3.5 h-3.5" />Es un familiar o conocido: no atender con el bot
                </button>
            )}

            <ClientModal open={open} onClose={() => setOpen(false)} contact={contact} ratings={ratings} suggestedName={suggestedName} />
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
