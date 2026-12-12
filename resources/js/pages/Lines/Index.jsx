import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import { Button, Card, Chip, cx, Empty, Field, Input, Modal, Page, Toggle } from '../../components/ui';
import { route } from '../../lib/route';
import { toast } from '../../components/Toasts';

const fmt = (n) => Number(n).toLocaleString('es-PE');

export default function LinesIndex({ lines, profiles, users, webhookUrl, defaultProfile }) {
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const blank = { id: null, name: '', display_phone: '', phone_number_id: '', hasToken: false, bot_profile_id: defaultProfile ?? '', returning_profile_id: '', bot_active: true, active: true, users: [] };

    return (
        <Page title="Líneas de WhatsApp" actions={<Button size="sm" onClick={() => setEditing(blank)}><Icon name="plus" className="w-4 h-4" />Nueva línea</Button>}>
            <Head title="Líneas WhatsApp" />
            <p className="text-sm text-muted mb-2 max-w-4xl">
                Cada número de WhatsApp Business es una línea. Cada línea usa un <Link href={route('profiles.index')} className="link">perfil de bot</Link> (varias
                líneas pueden compartir el mismo) y tiene sus asesores, que ven y toman los leads de su bolsa.
            </p>
            <p className="text-sm text-muted mb-5 flex flex-wrap items-center gap-2">
                Todas las líneas usan la misma URL de webhook:
                <code className="bg-surface border border-line rounded px-1.5 py-0.5 text-xs">{webhookUrl}</code>
                <button type="button" className="link text-xs" onClick={() => { navigator.clipboard?.writeText(webhookUrl); toast('URL copiada'); }}>Copiar</button>
            </p>

            <div className="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
                {lines.length === 0 && <Card className="md:col-span-2 xl:col-span-3"><Empty icon="phone" title="Aún no hay líneas" action={<Button onClick={() => setEditing(blank)}>Crear la primera línea</Button>} /></Card>}
                {lines.map((l) => (
                    <Card key={l.id} className={cx('p-5 text-sm flex flex-col', !l.active && 'opacity-60')}>
                        <div className="flex items-start gap-2">
                            <div className="flex-1">
                                <div className="font-semibold">{l.name}</div>
                                <div className="text-xs text-muted">{l.display_phone || 'Número no indicado'}</div>
                            </div>
                            {!l.active ? <Chip>Inactiva</Chip> : l.connected ? <Chip tone="brand">Conectada</Chip> : <Chip tone="pool">Sin conectar</Chip>}
                        </div>
                        <dl className="mt-3 space-y-1 text-xs text-muted">
                            <div>Perfil: <strong className="text-ink">{l.profile ?? '— sin perfil —'}</strong>{l.returningProfile && <> · Clientes que vuelven: <strong className="text-ink">{l.returningProfile}</strong></>} · Bot {l.bot_active ? 'encendido' : 'apagado'}</div>
                            <div>Asesores: {l.userNames.join(', ') || 'ninguno'}</div>
                            <div>{fmt(l.conversations)} conversaciones · {fmt(l.leads)} leads</div>
                            <div>IA este mes: {fmt(l.requests)} llamadas · {fmt(l.tokens)} tokens{l.requests > 0 && <> · <strong className="text-ink">{fmt(Math.round(l.tokens / l.requests))}</strong> por llamada</>}</div>
                        </dl>
                        <div className="flex justify-between items-center text-xs mt-auto pt-3 mt-4 border-t border-line">
                            <button type="button" className="link" onClick={() => setEditing(l)}>Editar</button>
                            <button type="button" className="font-medium text-danger hover:underline" onClick={() => setDeleting(l)}>Eliminar</button>
                        </div>
                    </Card>
                ))}
            </div>

            {editing && <LineModal line={editing} profiles={profiles} users={users} onClose={() => setEditing(null)} />}
            {deleting && <DeleteLineModal line={deleting} lines={lines} onClose={() => setDeleting(null)} />}
        </Page>
    );
}

function LineModal({ line, profiles, users, onClose }) {
    const form = useForm({
        name: line.name, display_phone: line.display_phone ?? '', phone_number_id: line.phone_number_id ?? '', access_token: '', clear_token: false,
        bot_profile_id: line.bot_profile_id ?? '', returning_profile_id: line.returning_profile_id ?? '', bot_active: line.bot_active, active: line.active, users: line.users,
    });
    const submit = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        line.id ? form.put(route('lines.update', line.id), opts) : form.post(route('lines.store'), opts);
    };
    const toggleUser = (id) => form.setData('users', form.data.users.includes(id) ? form.data.users.filter((u) => u !== id) : [...form.data.users, id]);

    return (
        <Modal open onClose={onClose} title={line.id ? `Editar ${line.name}` : 'Nueva línea'} size="lg"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button type="submit" form="line-form" loading={form.processing}>Guardar</Button></>}>
            <form id="line-form" onSubmit={submit} className="space-y-5">
                <div className="grid md:grid-cols-2 gap-4">
                    <Input form={form} name="name" label="Nombre de la línea" required placeholder="Ej. Ventas 1, Soporte, Reclamos" />
                    <Input form={form} name="display_phone" label="Número (para mostrar)" placeholder="+51 984 000 000" />
                </div>
                <Input form={form} name="bot_profile_id" as="select" label="Perfil de bot" required hint="Define cómo responde el bot en este número y qué datos del lead pide.">
                    <option value="">Elige un perfil</option>
                    {profiles.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                </Input>
                <Input form={form} name="returning_profile_id" as="select" label="Perfil para clientes que vuelven" hint="Opcional. Atiende a los clientes guardados cuando vuelven a escribir y es el que se propone al reactivar el bot (ej. un perfil de postventa).">
                    <option value="">El mismo perfil de bot</option>
                    {profiles.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                </Input>

                <div className="rounded-control border border-line p-4 space-y-3 bg-raised">
                    <div className="font-medium">Conexión con Meta (WhatsApp Cloud API)</div>
                    <Input form={form} name="phone_number_id" label="Phone Number ID" inputClassName="font-mono" hint="En Meta for Developers → WhatsApp → Configuración de la API. Identifica a qué línea escribió cada cliente." />
                    <Input form={form} name="access_token" type="password" autoComplete="new-password" label="Access Token" inputClassName="font-mono"
                           placeholder={line.hasToken ? '•••••••• (guardado; déjalo vacío para conservarlo)' : 'EAAG...'} hint="Se guarda cifrado. Usa un token permanente (usuario del sistema) en producción." />
                    {line.hasToken && <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={form.data.clear_token} onChange={(e) => form.setData('clear_token', e.target.checked)} /> Borrar token</label>}
                </div>

                <Field label="Asesores de esta línea" hint="Verán la bolsa de esta línea y podrán tomar sus leads. Los administradores ven todo igual.">
                    <div className="grid md:grid-cols-2 gap-2">
                        {users.map((u) => (
                            <label key={u.id} className="flex items-center gap-2 border border-line rounded-control px-3 py-2 hover:bg-raised cursor-pointer text-sm">
                                <input type="checkbox" checked={form.data.users.includes(u.id)} onChange={() => toggleUser(u.id)} />
                                {u.name} <span className="text-xs text-muted">{u.role}</span>
                            </label>
                        ))}
                    </div>
                </Field>

                <div className="space-y-3">
                    <Toggle checked={form.data.bot_active} onChange={(v) => form.setData('bot_active', v)} label="Bot encendido en esta línea" />
                    <Toggle checked={form.data.active} onChange={(v) => form.setData('active', v)} label="Línea activa" hint="Si la desactivas, se ignoran los mensajes que lleguen a este número." />
                </div>
            </form>
        </Modal>
    );
}

/** Antes de eliminar, se elige a qué línea pasan sus chats y leads. */
function DeleteLineModal({ line, lines, onClose }) {
    const others = lines.filter((l) => l.id !== line.id);
    const hasHistory = line.conversations > 0 || line.leads > 0;
    const form = useForm({ target_id: others.find((l) => l.active)?.id ?? others[0]?.id ?? '', move_sellers: true });
    const blocked = hasHistory && others.length === 0;

    return (
        <Modal open onClose={onClose} title={`Eliminar ${line.name}`}
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button>
                   <Button variant="danger" disabled={blocked} loading={form.processing} onClick={() => form.delete(route('lines.destroy', line.id), { preserveScroll: true, onSuccess: onClose })}>Eliminar línea</Button></>}>
            <div className="space-y-4 text-sm">
                {!hasHistory ? (
                    <p>Esta línea no tiene conversaciones ni leads. Se eliminará y su número quedará libre para conectarlo de nuevo.</p>
                ) : blocked ? (
                    <p className="rounded-panel border px-4 py-3 bg-pool-soft border-pool/30">Tiene {line.conversations} conversaciones y {line.leads} leads, y no hay otra línea a la cual pasarlos. Crea otra línea primero.</p>
                ) : (
                    <>
                        <p>Tiene <strong>{fmt(line.conversations)} conversaciones</strong> y <strong>{fmt(line.leads)} leads</strong>. No se pierde nada: pasan a la línea que elijas, con todo su historial.</p>
                        <Input form={form} name="target_id" as="select" label="Pasar a la línea">
                            {others.map((l) => <option key={l.id} value={l.id}>{l.name}{!l.active ? ' (inactiva)' : ''} — perfil {l.profile ?? 'sin perfil'}</option>)}
                        </Input>
                        <Toggle checked={form.data.move_sellers} onChange={(v) => form.setData('move_sellers', v)} label="Sus asesores también pasan a esa línea" hint="Así siguen viendo la bolsa de esos clientes." />
                        <p className="text-xs text-muted">Si el número sigue conectado en Meta, los mensajes nuevos que lleguen a él se ignorarán. El consumo de IA de esta línea se conserva para el cobro.</p>
                    </>
                )}
            </div>
        </Modal>
    );
}
