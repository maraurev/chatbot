import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ClientChip } from '../../components/client';
import Icon from '../../components/Icon';
import { Button, Card, cx, Empty, Page, Pagination, Segmented } from '../../components/ui';
import ColumnsModal, { FieldValue } from '../../components/ClientFields';
import { clean, route } from '../../lib/route';

export default function ClientsIndex({ clients, ratings, filters, total, stats, fields, fieldTypes }) {
    const { auth } = usePage().props;
    const [columns, setColumns] = useState(false);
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
        <Page title="Clientes" actions={<>
            {auth.isAdmin && <Button variant="quiet" size="sm" onClick={() => setColumns(true)}><Icon name="columns" className="w-4 h-4" /><span className="hidden sm:inline">Columnas</span></Button>}
            {total > 0 && (
                <a href={route('clients.export', clean(filters))} className="inline-flex items-center gap-2 rounded-control font-semibold px-3 py-1.5 text-xs bg-surface border border-line hover:bg-raised">
                    <Icon name="download" className="w-4 h-4" /><span className="hidden sm:inline">Exportar a Excel</span>
                </a>
            )}
        </>}>
            {auth.isAdmin && <ColumnsModal open={columns} onClose={() => setColumns(false)} fields={fields} types={fieldTypes} />}
            <Head title="Clientes" />
            {total > 0 && <Stats stats={stats} />}
            <div className="flex flex-wrap items-center gap-3 mb-4">
                <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nombre o teléfono" aria-label="Buscar" className="w-full sm:w-72" />
                <div className="overflow-x-auto scroll-thin"><Segmented value={filters.calificacion ?? ''} onChange={(v) => go({ calificacion: v, page: undefined })} options={options} /></div>
                {(filters.q || filters.calificacion) && <button type="button" className="text-xs text-muted hover:text-ink" onClick={() => { setQ(''); router.get(route('clients.index'), {}, { preserveState: true, replace: true }); }}>Limpiar filtros</button>}
                <span className="text-sm text-muted ml-auto">{total} {total === 1 ? 'cliente' : 'clientes'}</span>
            </div>

            <Card className="overflow-x-auto scroll-thin hidden md:block">
                <table className="w-full text-sm">
                    <thead className="table-head">
                        <tr><th>Cliente</th>{fields.map((f) => <th key={f.id} className="whitespace-nowrap">{f.label}</th>)}<th>Calificación</th><th className="text-right!">Pedidos</th><th className="text-right!">Concretados</th><th>Cliente desde</th><th className="text-right!">Último contacto</th></tr>
                    </thead>
                    <tbody>
                        {clients.data.length === 0 && <tr><td colSpan={6 + fields.length}>{empty}</td></tr>}
                        {clients.data.map((c) => (
                            <tr key={c.id} onClick={() => router.visit(route('clients.show', c.id))} className="hover:bg-raised cursor-pointer [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line">
                                <td>
                                    <div className="font-semibold">{c.name || 'Sin nombre'}</div>
                                    <div className="text-xs text-muted">{c.phone}</div>
                                </td>
                                {fields.map((f) => <td key={f.id} className="max-w-[220px]"><FieldValue field={f} entry={c.data[f.key]} /></td>)}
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
                                    <dl className="mt-1 space-y-0.5 text-xs">
                                        {fields.filter((f) => c.data[f.key]).map((f) => <div key={f.id} className="flex gap-1"><dt className="text-muted">{f.label}:</dt><dd className="truncate"><FieldValue field={f} entry={c.data[f.key]} /></dd></div>)}
                                    </dl>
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

const pct = (a, b) => (b ? Math.round((a / b) * 100) : 0);

/** Cuadro de todos los clientes: cuántos compran, recurrentes, calificaciones y lo más pedido. */
function Stats({ stats: s }) {
    const maxTop = Math.max(1, ...s.top.map((t) => t.count));
    const rated = s.ratings.reduce((a, r) => a + r.count, 0);
    const bar = { brand: 'bg-brand', pool: 'bg-pool', danger: 'bg-danger', quiet: 'bg-line' };

    return (
        <div className="grid lg:grid-cols-[1fr_1.2fr] gap-4 mb-6">
            <Card className="p-5 space-y-5">
                <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4 gap-4">
                    <Kpi label="Clientes" value={s.total} />
                    <Kpi label="Concretaron" value={s.buyers} note={`${pct(s.buyers, s.total)}% de los clientes`} />
                    <Kpi label="Compran más de una vez" value={s.recurrent} note={`${pct(s.recurrent, s.buyers)}% de los que compran`} />
                    <Kpi label="Pedidos por cliente" value={s.avgRequests} note="en promedio" />
                </div>
                <div>
                    <div className="text-sm text-muted mb-2">Cómo terminaron sus atenciones</div>
                    <dl className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        {s.attentions.map((a) => (
                            <div key={a.value} className="rounded-control bg-raised px-3 py-2">
                                <dd className="text-lg font-bold tabular-nums">{a.count}</dd>
                                <dt className="text-xs text-muted">{{ ganado: 'Concretadas', perdido: 'No concretadas', reclamo: 'Reclamos', observacion: 'Observaciones' }[a.value]}</dt>
                            </div>
                        ))}
                    </dl>
                </div>
                <div>
                    <div className="text-sm text-muted mb-2">Calificación</div>
                    <div className="flex h-2.5 rounded-full overflow-hidden bg-raised" role="img" aria-label={s.ratings.map((r) => `${r.label}: ${r.count}`).join(', ')}>
                        {s.ratings.filter((r) => r.count).map((r) => <div key={r.value} className={bar[r.tone]} style={{ width: `${pct(r.count, rated)}%` }} />)}
                    </div>
                    <ul className="flex flex-wrap gap-x-4 gap-y-1 mt-2 text-xs">
                        {s.ratings.map((r) => (
                            <li key={r.value} className="flex items-center gap-1.5">
                                <span className={cx('w-2.5 h-2.5 rounded-full', bar[r.tone])} />{r.label} <span className="tabular-nums font-semibold">{r.count}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            </Card>

            <Card className="p-5">
                <div className="flex items-baseline gap-2 mb-3">
                    <h2 className="font-bold flex-1">Lo más pedido por los clientes que concretan</h2>
                    <span className="text-xs text-muted tabular-nums">{s.wonTotal} {s.wonTotal === 1 ? 'venta' : 'ventas'}</span>
                </div>
                {s.top.length === 0 ? (
                    <p className="text-sm text-muted">Aparecerá cuando tus clientes tengan pedidos ganados.</p>
                ) : (
                    <ol className="space-y-2">
                        {s.top.map((t, i) => (
                            <li key={i} className="text-sm">
                                <div className="flex gap-2 justify-between">
                                    <span className={cx('truncate', !t.category && 'text-muted')} title={t.category ? t.label : 'Sin categoría del catálogo: agrupado por lo que pidió'}>{t.label}</span>
                                    <span className="tabular-nums font-semibold">{t.count}</span>
                                </div>
                                <div className="h-1.5 rounded-full bg-raised mt-1"><div className="h-full rounded-full bg-brand" style={{ width: `${(t.count / maxTop) * 100}%` }} /></div>
                            </li>
                        ))}
                    </ol>
                )}
                {s.topUncategorized > 0 && s.top.length > 0 && (
                    <p className="text-xs text-muted mt-3">{s.topUncategorized} {s.topUncategorized === 1 ? 'venta no tiene' : 'ventas no tienen'} categoría del catálogo (son anteriores a este cambio); van agrupadas por lo que pidió, en gris.</p>
                )}
            </Card>
        </div>
    );
}

function Kpi({ label, value, note }) {
    return (
        <div>
            <div className="text-xs text-muted">{label}</div>
            <div className="text-2xl font-extrabold tabular-nums mt-0.5">{value}</div>
            {note && <div className="text-xs text-muted">{note}</div>}
        </div>
    );
}
