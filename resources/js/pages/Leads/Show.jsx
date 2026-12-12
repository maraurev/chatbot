import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import ChatThread from '../../components/Chat';
import { StatusChip, takeLead } from '../../components/lead';
import { ClientChip, ClientModal, ClientWarning } from '../../components/client';
import Icon from '../../components/Icon';
import SaveBar from '../../components/SaveBar';
import { Button, Card, Chip, cx, Field, Input, Modal, Page } from '../../components/ui';
import { route } from '../../lib/route';

export default function LeadShow({ lead, conversation, fields, otherData, canManage, sellers, contact, ratings }) {
    const { auth, statuses } = usePage().props;
    usePoll(5000, { only: ['lead', 'conversation', 'contact'] });
    const [clientOpen, setClientOpen] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [assignTo, setAssignTo] = useState(lead.assigneeId ?? '');

    const form = useForm({
        status: lead.status, name: lead.name ?? '', interest: lead.interest ?? '', summary: lead.summary ?? '', notes: lead.notes ?? '',
        data: { ...Object.fromEntries(fields.map((f) => [f.key, lead.data[f.key] ?? ''])), ...otherData },
    });
    const setData = (k, v) => form.setData('data', { ...form.data.data, [k]: v });
    const submit = (onSuccess) => form.put(route('leads.update', lead.id), { preserveScroll: true, onSuccess });
    const save = (e) => { e.preventDefault(); submit(() => form.setDefaults()); };
    const title = lead.name || `Lead #${lead.id}`;
    const phone = (lead.phone ?? '').replace(/\D/g, '');

    return (
        <Page title={title} back={route('leads.index', { perfil: lead.profileId ?? 'todos' })}>
            <Head title={title} />
            <Card className={cx('p-4 sm:p-6 mb-6', lead.inPool && 'is-pool')}>
                <div className="flex flex-wrap items-start gap-4">
                    <div className="flex-1 min-w-[220px]">
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusChip status={lead.status} />
                            <ClientChip client={lead.client} />
                            {lead.inPool ? <Chip tone="pool">En la bolsa</Chip> : <Chip>{lead.assignee}</Chip>}
                            <Chip>{lead.line ?? 'Sin línea'}</Chip>
                            {lead.profile && <Chip>{lead.profile}</Chip>}
                        </div>
                        <div className="mt-3 text-sm text-muted flex flex-wrap gap-x-4 gap-y-1">
                            <span>{lead.phone}</span>
                            <span>Creado {lead.created}</span>
                            {lead.taken && <span>Tomado {lead.taken}</span>}
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {contact && (contact.isClient
                            ? <Button variant="quiet" size="sm" href={route('clients.show', contact.id)}><Icon name="star" className="w-3.5 h-3.5" />Historial del cliente</Button>
                            : <Button variant="quiet" size="sm" onClick={() => setClientOpen(true)}><Icon name="user-check" className="w-3.5 h-3.5" />Guardar como cliente</Button>)}
                        {lead.channel === 'whatsapp' && <a target="_blank" rel="noopener" href={`https://wa.me/${phone}`} className="inline-flex items-center rounded-control font-semibold px-3 py-1.5 text-xs bg-surface border border-line hover:bg-raised">Abrir en WhatsApp</a>}
                        {lead.inPool && <Button variant="pool" onClick={() => takeLead(lead)}>Tomar este lead</Button>}
                        {auth.isAdmin && (
                            <div className="flex gap-2">
                                <select value={assignTo} onChange={(e) => setAssignTo(e.target.value)} className="py-1.5!" aria-label="Asignar a">
                                    <option value="">Devolver a la bolsa</option>
                                    {sellers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                                <Button variant="quiet" size="sm" onClick={() => router.post(route('leads.assign', lead.id), { user_id: assignTo || null }, { preserveScroll: true })}>Asignar</Button>
                            </div>
                        )}
                    </div>
                </div>
                {lead.summary && <p className="mt-4 text-[15px] leading-relaxed max-w-3xl">{lead.summary}</p>}
                <ClientWarning contact={contact} className="mt-4" />
            </Card>
            {contact && <ClientModal open={clientOpen} onClose={() => setClientOpen(false)} contact={contact} ratings={ratings} suggestedName={lead.name} />}

            <div className="grid lg:grid-cols-5 gap-6">
                <Card className="lg:col-span-2 p-4 sm:p-6 h-fit">
                    <form onSubmit={save} className="space-y-4">
                        <h2 className="font-bold">Datos del cliente</h2>
                        {!canManage && <p className="rounded-panel border px-4 py-2 text-sm bg-pool-soft border-pool/30">Toma este lead para poder editarlo.</p>}
                        <fieldset disabled={!canManage} className="space-y-4 disabled:opacity-60">
                            <Input form={form} name="status" as="select" label="Estado">
                                {statuses.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                            </Input>
                            <div className="grid sm:grid-cols-2 gap-4">
                                <Input form={form} name="name" label="Nombre" />
                                <Input form={form} name="interest" label="Interés o motivo" />
                            </div>
                            {(fields.length > 0 || Object.keys(otherData).length > 0) && (
                                <div className="grid sm:grid-cols-2 gap-4">
                                    {fields.map((f) => (
                                        <Field key={f.key} label={<>{f.label} {!f.active && <span className="text-muted font-normal">(inactivo)</span>}</>}>
                                            {(id) => <input id={id} type={f.type === 'date' ? 'date' : f.type === 'number' ? 'number' : 'text'} value={form.data.data[f.key] ?? ''} onChange={(e) => setData(f.key, e.target.value)} className="w-full" />}
                                        </Field>
                                    ))}
                                    {Object.keys(otherData).map((k) => (
                                        <Field key={k} label={<>{k} <span className="text-muted font-normal">(otro perfil)</span></>}>
                                            {(id) => <input id={id} value={form.data.data[k] ?? ''} onChange={(e) => setData(k, e.target.value)} className="w-full" />}
                                        </Field>
                                    ))}
                                </div>
                            )}
                            <Input form={form} name="summary" as="textarea" rows={3} label="Resumen" hint="Lo escribe la IA; puedes corregirlo." />
                            <Input form={form} name="notes" as="textarea" rows={4} label="Notas internas" hint="Solo las ve tu equipo." />
                            <p className="text-xs text-muted">Actualizado {lead.updated}. Los cambios se guardan con la barra que aparece abajo.</p>
                        </fieldset>
                    </form>
                </Card>

                <div className="lg:col-span-3 space-y-3">
                    <Card className="overflow-hidden">
                        <div className="px-4 sm:px-5 py-3 flex items-center border-b border-line">
                            <h2 className="font-bold flex-1">Conversación</h2>
                            {conversation && auth.modules.includes('conversations') && <Button size="sm" href={route('conversations.show', conversation.id)}>Responder</Button>}
                        </div>
                        <ChatThread messages={conversation?.messages ?? []} className="h-[55vh]" />
                    </Card>
                    {auth.isAdmin && <div className="text-right"><button type="button" onClick={() => setConfirm(true)} className="text-sm font-medium text-danger hover:underline">Eliminar lead</button></div>}
                </div>
            </div>

            {canManage && <SaveBar form={form} submit={submit} label="Cambios sin guardar en el lead" />}

            <Modal open={confirm} onClose={() => setConfirm(false)} title="Eliminar lead" size="sm"
                   footer={<><Button variant="quiet" onClick={() => setConfirm(false)}>Cancelar</Button><Button variant="danger" onClick={() => router.delete(route('leads.destroy', lead.id))}>Eliminar</Button></>}>
                <p className="text-sm">Se eliminará el lead de <strong>{title}</strong>. La conversación se conserva. No se puede deshacer.</p>
            </Modal>
        </Page>
    );
}
