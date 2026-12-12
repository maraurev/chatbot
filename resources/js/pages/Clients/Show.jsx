import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ClientChip, ClientModal, ClientWarning } from '../../components/client';
import { ClientDataCard } from '../../components/ClientFields';
import Icon from '../../components/Icon';
import { StatusChip } from '../../components/lead';
import { Button, Card, Chip, Empty, Page } from '../../components/ui';
import { route } from '../../lib/route';

export default function ClientShow({ client, leads, conversations, stats, ratings, fields }) {
    const [open, setOpen] = useState(false);
    const title = client.name || client.phone;
    const phone = client.phone.replace(/\D/g, '');

    return (
        <Page title={title} back={route('clients.index')}
              actions={<Button variant="quiet" onClick={() => setOpen(true)}><Icon name="edit" className="w-4 h-4" />Editar</Button>}>
            <Head title={title} />
            <div className="grid lg:grid-cols-[320px_1fr] gap-6 items-start">
                <Card className="p-5 space-y-4 text-sm">
                    <div>
                        <div className="text-lg font-bold">{title}</div>
                        <div className="text-muted">{client.phone}</div>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {client.rating ? <ClientChip client={{ rating: client.rating, tone: client.ratingTone }} /> : <Chip>Sin calificar</Chip>}
                        <Chip>Desde {client.since}</Chip>
                    </div>
                    <dl className="grid grid-cols-3 gap-2 text-center">
                        {[['Atenciones', stats.requests], ['Concretadas', stats.won], ['No concretadas', stats.lost], ['Reclamos', stats.complaints], ['Observaciones', stats.remarks]].map(([k, v]) => (
                            <div key={k} className="rounded-control bg-raised py-2"><dd className="text-xl font-bold tabular-nums">{v}</dd><dt className="text-xs text-muted">{k}</dt></div>
                        ))}
                    </dl>
                    <div className="border-t border-line pt-4"><ClientDataCard client={client} fields={fields} /></div>
                    <div className="border-t border-line pt-4">
                        <h2 className="font-semibold mb-1">Notas del equipo</h2>
                        <p className="text-muted whitespace-pre-line">{client.notes || 'Sin notas.'}</p>
                    </div>
                    {client.markedBy && <p className="text-xs text-muted">Lo guardó como cliente {client.markedBy}.</p>}
                    {client.channel === 'whatsapp' && <a target="_blank" rel="noopener" href={`https://wa.me/${phone}`} className="link inline-flex items-center gap-1">Abrir en WhatsApp <Icon name="external" className="w-3.5 h-3.5" /></a>}
                </Card>

                <div className="space-y-6">
                    <ClientWarning contact={client} />
                    <Card className="overflow-hidden">
                        <h2 className="font-bold px-5 py-3 border-b border-line">Pedidos y requerimientos</h2>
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
            <ClientModal open={open} onClose={() => setOpen(false)} contact={client} ratings={ratings} stay={false} />
        </Page>
    );
}
