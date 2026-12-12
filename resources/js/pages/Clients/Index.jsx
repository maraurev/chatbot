import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ClientChip } from '../../components/client';
import { Card, Empty, Page, Pagination, Segmented } from '../../components/ui';
import { clean, route } from '../../lib/route';

export default function ClientsIndex({ clients, ratings, filters, total }) {
    const [q, setQ] = useState(filters.q ?? '');
    const go = (patch) => router.get(route('clients.index'), clean({ ...filters, ...patch }), { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => {
        if (q === (filters.q ?? '')) return;
        const t = setTimeout(() => go({ q, page: undefined }), 350);
        return () => clearTimeout(t);
    }, [q]);

    const options = [{ value: '', label: 'Todos' }, ...ratings.map((r) => ({ value: r.value, label: r.label })), { value: 'sin', label: 'Sin calificar' }];
    const empty = total === 0
        ? <Empty icon="star" title="Todavía no hay clientes guardados">Después de atender a alguien, usa «Guardar como cliente» en su conversación o en su lead. El bot lo reconocerá cuando vuelva a escribir.</Empty>
        : <Empty icon="star" title="Ningún cliente coincide con la búsqueda" />;

    return (
        <Page title="Clientes">
            <Head title="Clientes" />
            <div className="flex flex-wrap items-center gap-3 mb-4">
                <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nombre o teléfono" aria-label="Buscar" className="w-full sm:w-72" />
                <div className="overflow-x-auto scroll-thin"><Segmented value={filters.calificacion ?? ''} onChange={(v) => go({ calificacion: v, page: undefined })} options={options} /></div>
                <span className="text-sm text-muted ml-auto">{total} {total === 1 ? 'cliente' : 'clientes'}</span>
            </div>

            <Card className="overflow-hidden hidden md:block">
                <table className="w-full text-sm">
                    <thead className="table-head">
                        <tr><th>Cliente</th><th>Calificación</th><th className="text-right!">Pedidos</th><th className="text-right!">Concretados</th><th>Cliente desde</th><th className="text-right!">Último contacto</th></tr>
                    </thead>
                    <tbody>
                        {clients.data.length === 0 && <tr><td colSpan={6}>{empty}</td></tr>}
                        {clients.data.map((c) => (
                            <tr key={c.id} onClick={() => router.visit(route('clients.show', c.id))} className="hover:bg-raised cursor-pointer [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line">
                                <td>
                                    <div className="font-semibold">{c.name || 'Sin nombre'}</div>
                                    <div className="text-xs text-muted">{c.phone}</div>
                                </td>
                                <td>{c.rating ? <ClientChip client={{ rating: c.rating, tone: c.ratingTone }} /> : <span className="text-muted">Sin calificar</span>}</td>
                                <td className="text-right tabular-nums">{c.requests}</td>
                                <td className="text-right tabular-nums">{c.won}</td>
                                <td className="text-muted">{c.since}</td>
                                <td className="text-muted text-right">{c.lastContact ?? '—'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <Pagination meta={clients} />
            </Card>

            <div className="md:hidden space-y-2">
                {clients.data.length === 0 && <Card>{empty}</Card>}
                {clients.data.map((c) => (
                    <Card key={c.id} className="p-4">
                        <Link href={route('clients.show', c.id)} className="block">
                            <div className="flex items-start gap-2">
                                <div className="flex-1 min-w-0">
                                    <div className="font-semibold truncate">{c.name || 'Sin nombre'}</div>
                                    <div className="text-xs text-muted">{c.phone} · {c.requests} {c.requests === 1 ? 'pedido' : 'pedidos'}</div>
                                </div>
                                {c.rating && <ClientChip client={{ rating: c.rating, tone: c.ratingTone }} />}
                            </div>
                            {c.lastContact && <p className="text-xs text-muted mt-2">Último contacto {c.lastContact}</p>}
                        </Link>
                    </Card>
                ))}
                <Pagination meta={clients} />
            </div>
        </Page>
    );
}
