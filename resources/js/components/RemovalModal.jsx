import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import Icon from './Icon';
import { Button, Field, Modal } from './ui';

const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;

/**
 * Conversación y leads van amarrados: este aviso dice exactamente qué se borra junto
 * y pide el motivo (queda en Conversaciones › Eliminadas). Solo administradores.
 */
export default function RemovalModal({ open, onClose, title, who, removal, url }) {
    const form = useForm({ reason: '' });
    useEffect(() => { if (open) form.reset(); }, [open]);
    if (!removal) return null;

    const submit = (e) => {
        e?.preventDefault();
        form.delete(url, { onSuccess: onClose });
    };
    const parts = [
        removal.hasConversation && `la conversación (${plural(removal.messages, 'mensaje', 'mensajes')} y sus archivos)`,
        removal.leads > 0 && plural(removal.leads, 'lead', 'leads'),
    ].filter(Boolean);

    return (
        <Modal open={open} onClose={onClose} title={title}
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button>
                   <Button variant="danger" onClick={submit} loading={form.processing} disabled={form.data.reason.trim().length < 5}>Eliminar</Button></>}>
            <form onSubmit={submit} className="space-y-4 text-sm">
                <p>
                    La conversación y los leads de <strong>{who}</strong> van juntos, así que se eliminará{parts.length > 1 ? 'n' : ''} <strong>{parts.join(' y ')}</strong>.
                    No se puede deshacer. Si vuelve a escribir, el bot lo atenderá desde cero.
                </p>
                {removal.lists?.length > 0 && (
                    <p className="flex gap-2 rounded-panel border border-danger/30 bg-danger-soft px-3 py-2">
                        <Icon name="star" className="w-4 h-4 mt-0.5 shrink-0 text-danger" />
                        <span><strong>Está guardado en {removal.lists.join(' y ')}:</strong> saldrá de {removal.lists.length > 1 ? 'esas listas' : 'esa lista'}, junto con su calificación, notas y datos.</span>
                    </p>
                )}
                {removal.won > 0 && (
                    <p className="flex gap-2 rounded-panel border border-pool/40 bg-pool-soft px-3 py-2">
                        <Icon name="alert" className="w-4 h-4 mt-0.5 shrink-0" />
                        <span>Incluye {plural(removal.won, 'venta ganada', 'ventas ganadas')}: dejará{removal.won > 1 ? 'n' : ''} de contar en tus estadísticas.</span>
                    </p>
                )}
                <Field label="Motivo" hint="Queda en Conversaciones › Eliminadas, junto con tu nombre y la fecha." error={form.errors.reason} required>
                    {(id) => <textarea id={id} rows={3} autoFocus value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="w-full" placeholder="Ej.: número equivocado, spam, prueba interna…" />}
                </Field>
            </form>
        </Modal>
    );
}
