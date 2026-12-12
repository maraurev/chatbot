import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Card, Chip, Empty, Page, Pagination } from '../../components/ui';
import { clean, route } from '../../lib/route';

export default function DeletedConversations({ items, filters, retentionDays }) {
    const [q, setQ] = useState(filters.q ?? '');
    useEffect(() => {
        if (q === (filters.q ?? '')) return;
        const t = setTimeout(() => router.get(route('conversations.deleted'), clean({ q }), { preserveState: true, replace: true }), 350);
        return () => clearTimeout(t);
    }, [q]);

    return (
        <Page title="Conversaciones eliminadas" back={route('conversations.index')}>
            <Head title="Conversaciones eliminadas" />
            <div className="flex flex-wrap items-center gap-3 mb-4">
                <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nombre, teléfono o motivo" aria-label="Buscar" className="w-full sm:w-80" />
                <p className="text-sm text-muted">
                    {retentionDays ? `Cada registro se borra solo a los ${retentionDays} días.` : 'Los registros no se borran automáticamente.'} Puedes cambiarlo en Configuración › Limpieza.
                </p>
            </div>

            <Card className="overflow-hidden">
                {items.data.length === 0 ? (
                    <Empty icon="trash" title={filters.q ? 'Ningún registro coincide con la búsqueda' : 'No hay conversaciones eliminadas'}>
                        {!filters.q && 'Cuando un administrador elimine una conversación, aquí quedará quién lo hizo, cuándo y por qué.'}
                    </Empty>
                ) : (
                    <ul className="divide-y divide-line">
                        {items.data.map((d) => (
                            <li key={d.id} className="px-4 sm:px-5 py-4 grid sm:grid-cols-[220px_1fr] gap-x-6 gap-y-2">
                                <div className="text-sm">
                                    <div className="font-semibold">{d.contact || 'Sin nombre'}</div>
                                    <div className="text-muted text-xs">{d.phone}</div>
                                    <div className="flex flex-wrap gap-1 mt-1.5">
                                        {d.line && <Chip className="py-0!">{d.line}</Chip>}
                                        {d.wasClient && <Chip tone="brand" className="py-0!">Era cliente</Chip>}
                                        {d.wasPersonal && <Chip className="py-0!">Personal</Chip>}
                                    </div>
                                </div>
                                <div className="min-w-0">
                                    <p className="text-[15px] whitespace-pre-line">{d.reason}</p>
                                    <p className="text-xs text-muted mt-1.5">
                                        Eliminada por <strong className="text-ink font-medium">{d.by}</strong> el {d.when} · {d.messages} {d.messages === 1 ? 'mensaje' : 'mensajes'}{d.leadsDeleted > 0 && ` y ${d.leadsDeleted} ${d.leadsDeleted === 1 ? 'lead abierto' : 'leads abiertos'}`}
                                        {d.period && ` · conversación del ${d.period}`}{d.assignee && ` · la atendía ${d.assignee}`}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={items} />
            </Card>
        </Page>
    );
}
