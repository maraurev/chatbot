import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button, cx, Field, Modal } from './ui';
import { route } from '../lib/route';

const OUTCOMES = [
    { value: 'ganado', label: 'Se concretó', hint: 'El lead pasa a ganado y el bot empieza un pedido nuevo.' },
    { value: 'perdido', label: 'No se concretó', hint: 'El lead pasa a perdido y el bot empieza un pedido nuevo.' },
    { value: 'abierto', label: 'Sigue abierto', hint: 'El bot continúa el mismo pedido, sin volver a derivarlo.' },
];

/**
 * Reactivar el bot = cerrar el capítulo anterior: el bot ya no lee la atención del asesor,
 * solo una nota de cómo terminó (no repite la derivación y gasta menos).
 */
export default function ReactivateModal({ open, onClose, conversationId, reactivation }) {
    const [profile, setProfile] = useState('');
    const [outcome, setOutcome] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        if (open) { setProfile(String(reactivation?.defaultProfileId ?? '')); setOutcome(''); }
    }, [open]);
    if (!reactivation) return null;
    const lead = reactivation.openLead;

    const save = () => {
        setBusy(true);
        router.post(route('conversations.toggle', conversationId), { profile_id: profile || null, outcome: lead ? outcome : null }, {
            preserveScroll: true, preserveState: true, onSuccess: onClose, onFinish: () => setBusy(false),
        });
    };

    return (
        <Modal open={open} onClose={onClose} title="Reactivar el bot"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy} disabled={lead && !outcome}>Reactivar bot</Button></>}>
            <div className="space-y-5 text-sm">
                <p className="text-muted">El bot atenderá solo los mensajes nuevos. De la atención anterior recibe un resumen corto, así no repite la derivación.</p>
                {lead && (
                    <fieldset>
                        <legend className="font-medium mb-1.5">¿Cómo quedó el pedido «{lead.interest || 'sin detalle'}»?</legend>
                        <div className="space-y-2" role="radiogroup">
                            {OUTCOMES.map((o) => (
                                <label key={o.value} className={cx('flex gap-3 items-start rounded-control border px-3 py-2.5 cursor-pointer', outcome === o.value ? 'border-brand bg-brand-soft' : 'border-line')}>
                                    <input type="radio" name="outcome" className="mt-1" checked={outcome === o.value} onChange={() => setOutcome(o.value)} />
                                    <span><span className="font-medium block">{o.label}</span><span className="text-muted">{o.hint}</span></span>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                )}
                <Field label="¿Con qué perfil atiende ahora?" hint="Puedes usar un perfil distinto, por ejemplo uno de postventa. Se configura por línea en Líneas WhatsApp.">
                    {(id) => (
                        <select id={id} value={profile} onChange={(e) => setProfile(e.target.value)} className="w-full">
                            {reactivation.profiles.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </select>
                    )}
                </Field>
            </div>
        </Modal>
    );
}
