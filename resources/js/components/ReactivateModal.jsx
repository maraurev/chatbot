import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button, cx, Field, Modal } from './ui';
import { route } from '../lib/route';

// Cómo terminó la atención: alimenta las estadísticas de clientes
const OUTCOMES = [
    { value: 'ganado', label: 'Se concretó', hint: 'Venta ganada.' },
    { value: 'perdido', label: 'No se concretó', hint: 'Venta perdida.' },
    { value: 'reclamo', label: 'Fue un reclamo', hint: 'Queda registrado como reclamo atendido.' },
    { value: 'observacion', label: 'Fue una observación', hint: 'Consulta, sugerencia o comentario atendido.' },
];
const OPEN = { value: 'abierto', label: 'Sigue abierto', hint: 'El bot continúa el mismo pedido, sin volver a derivarlo.' };

/**
 * Reactivar el bot = cerrar el capítulo anterior: el bot ya no lee la atención del asesor,
 * solo una nota de cómo terminó (no repite la derivación y gasta menos).
 */
export default function ReactivateModal({ open, onClose, conversationId, reactivation }) {
    const [profile, setProfile] = useState('');
    const [outcome, setOutcome] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        if (!open) return;
        setProfile(String(reactivation?.defaultProfileId ?? ''));
        // Si ya lo marcaron en Leads (ej. ganado), viene elegido; igual se puede cambiar
        const st = reactivation?.lead?.status;
        setOutcome(OUTCOMES.some((o) => o.value === st) ? st : '');
    }, [open]);
    if (!reactivation) return null;
    const lead = reactivation.lead;
    const options = reactivation.openLead ? [...OUTCOMES, OPEN] : OUTCOMES;

    const save = () => {
        setBusy(true);
        router.post(route('conversations.toggle', conversationId), { profile_id: profile || null, outcome }, {
            preserveScroll: true, preserveState: true, onSuccess: onClose, onFinish: () => setBusy(false),
        });
    };

    return (
        <Modal open={open} onClose={onClose} title="Reactivar el bot"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy} disabled={!outcome}>Reactivar bot</Button></>}>
            <div className="space-y-5 text-sm">
                <p className="text-muted">El bot atenderá solo los mensajes nuevos. De la atención anterior recibe un resumen corto, así no repite la derivación.</p>
                <fieldset>
                        <legend className="font-medium mb-1.5">1. ¿Cómo terminó esta atención{lead?.interest ? ` («${lead.interest}»)` : ''}?</legend>
                        <div className="grid sm:grid-cols-2 gap-2" role="radiogroup">
                            {options.map((o) => (
                                <label key={o.value} className={cx('flex gap-3 items-start rounded-control border px-3 py-2.5 cursor-pointer', outcome === o.value ? 'border-brand bg-brand-soft' : 'border-line')}>
                                    <input type="radio" name="outcome" className="mt-1" checked={outcome === o.value} onChange={() => setOutcome(o.value)} />
                                    <span><span className="font-medium block">{o.label}</span><span className="text-muted">{o.hint}</span></span>
                                </label>
                            ))}
                        </div>
                </fieldset>
                <Field label="2. ¿Con qué perfil atiende ahora?" hint="Puedes usar un perfil distinto, por ejemplo uno de postventa. Se configura por línea en Líneas WhatsApp.">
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
