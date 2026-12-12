import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import { StatusChip, StatusSelect, takeLead } from '../../components/lead';
import { ClientChip } from '../../components/client';
import { Button, Card, cx, Empty, Page, Pagination, Segmented } from '../../components/ui';
import { clean, route } from '../../lib/route';

export default function LeadsIndex({ leads, profiles, tab, fields, totalCount, poolCount, lines, sellers, filters }) {
    const { auth, statuses } = usePage().props;
    const vista = filters.vista ?? 'todos';
    const [f, setF] = useState({ q: '', linea: '', vendedor: '', status: '', desde: '', hasta: '', ...filters });
    const filtersOn = ['q', 'linea', 'vendedor', 'status', 'desde', 'hasta'].some((k) => filters[k]);
    const [open, setOpen] = useState(filtersOn);
    usePoll(8000, { only: ['leads', 'profiles', 'totalCount', 'poolCount'] });

    const go = (params) => router.get(route('leads.index'), clean({ perfil: tab, ...params }), { preserveState: true, preserveScroll: true, replace: true });
    const apply = (e) => { e.preventDefault(); go({ ...f, vista }); };
    const canEdit = (l) => auth.isAdmin || l.assigneeId === auth.id;
    const exportUrl = route('leads.export', { perfil: tab, ...filters });

    return (
        <Page title="Leads" actions={<a href={exportUrl} className="inline-flex items-center gap-2 rounded-control font-semibold px-3 py-1.5 text-xs bg-surface border border-line hover:bg-raised"><Icon name="download" className="w-4 h-4" /><span className="hidden sm:inline">Exportar CSV</span></a>}>
            <Head title="Leads" />
            {/* Perfiles (cada uno con sus columnas) */}
            <div className="flex gap-1 overflow-x-auto scroll-thin -mx-1 px-1 pb-1 mb-4" role="tablist">
                {[...profiles, { id: 'todos', name: 'Todos', count: totalCount }].map((p) => (
                    <Link key={p.id} href={route('leads.index', { perfil: p.id })} role="tab" aria-selected={tab === p.id} preserveScroll
                          className={cx('px-3 py-2 text-sm rounded-control whitespace-nowrap transition-colors', tab === p.id ? 'bg-surface text-ink font-semibold border border-line' : 'text-muted hover:text-ink hover:bg-raised')}>
                        {p.name} <span className="text-xs text-muted tabular-nums">{p.count}</span>
                    </Link>
                ))}
            </div>

            <div className="flex flex-wrap items-center gap-2 mb-4">
                <Segmented value={vista} onChange={(v) => go({ ...filters, vista: v })}
                           options={[{ value: 'todos', label: 'Todos' }, { value: 'mios', label: 'Míos' }, { value: 'bolsa', label: 'Bolsa', count: poolCount || undefined }]} />
                <Button variant="quiet" size="sm" onClick={() => setOpen(!open)} aria-expanded={open}>
                    <Icon name="filter" className="w-4 h-4" /> Filtros {filtersOn && <span className="w-1.5 h-1.5 rounded-full bg-brand" />}
                </Button>

                {open && (
                    <form onSubmit={apply} className="w-full panel p-3 grid sm:grid-cols-2 lg:grid-cols-[2fr_repeat(3,1fr)_auto_auto] gap-2">
                        <input value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} placeholder="Nombre, teléfono o interés" aria-label="Buscar" />
                        {lines.length > 1 && (
                            <select value={f.linea} onChange={(e) => setF({ ...f, linea: e.target.value })} aria-label="Línea">
                                <option value="">Todas las líneas</option>
                                {lines.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
                            </select>
                        )}
                        {auth.isAdmin && (
                            <select value={f.vendedor} onChange={(e) => setF({ ...f, vendedor: e.target.value })} aria-label="Asesor">
                                <option value="">Todos los asesores</option>
                                {sellers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </select>
                        )}
                        <select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} aria-label="Estado">
                            <option value="">Todos los estados</option>
                            {statuses.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                        </select>
                        <div className="flex gap-2 sm:col-span-2 lg:col-span-1">
                            <input type="date" value={f.desde} onChange={(e) => setF({ ...f, desde: e.target.value })} className="flex-1 px-2!" aria-label="Desde" />
                            <input type="date" value={f.hasta} onChange={(e) => setF({ ...f, hasta: e.target.value })} className="flex-1 px-2!" aria-label="Hasta" />
                        </div>
                        <div className="flex gap-2">
                            <Button type="submit" variant="dark" className="flex-1">Aplicar</Button>
                            <Button variant="quiet" onClick={() => { setF({ q: '', linea: '', vendedor: '', status: '', desde: '', hasta: '' }); go({ vista }); }}>Limpiar</Button>
                        </div>
                    </form>
                )}
            </div>

            {/* Escritorio: tabla */}
            <Card className="overflow-hidden hidden md:block">
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="table-head">
                            <tr>
                                <th>Cliente</th><th>Línea</th>
                                {tab !== 'todos' ? fields.map((fl) => <th key={fl.key}>{fl.label}</th>) : <th>Perfil</th>}
                                <th>Interés</th><th>Asesor</th><th>Estado</th><th className="text-right!">Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            {leads.data.length === 0 && <tr><td colSpan={12}><Empty title="No hay leads con estos filtros" /></td></tr>}
                            {leads.data.map((l) => (
                                <tr key={l.id} onClick={() => router.visit(route('leads.show', l.id))} className={cx('hover:bg-raised cursor-pointer [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line', l.inPool && 'is-pool')}>
                                    <td>
                                        <div className="font-semibold">{l.name || 'Sin nombre'}</div>
                                        <div className="text-xs text-muted">{l.phone}{l.test && <span className="text-violet-600 dark:text-violet-300"> prueba</span>}</div>
                                        {l.client && <ClientChip client={l.client} className="mt-1 py-0!" />}
                                    </td>
                                    <td className="text-muted whitespace-nowrap">{l.line ?? '—'}</td>
                                    {tab !== 'todos' ? fields.map((fl) => <td key={fl.key} className="text-muted">{l.data[fl.key] ?? '—'}</td>) : <td className="text-muted">{l.profile ?? '—'}</td>}
                                    <td className="text-muted max-w-[220px] truncate">{l.interest}</td>
                                    <td className="whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                                        {l.assignee ?? <Button variant="pool" size="sm" onClick={() => takeLead(l)}>Tomar</Button>}
                                    </td>
                                    <td onClick={(e) => e.stopPropagation()}>{canEdit(l) ? <StatusSelect lead={l} /> : <StatusChip status={l.status} />}</td>
                                    <td className="text-xs text-muted whitespace-nowrap text-right">{l.created}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination meta={leads} />
            </Card>

            {/* Móvil: tarjetas */}
            <div className="md:hidden space-y-2">
                {leads.data.length === 0 && <Card><Empty title="No hay leads con estos filtros" /></Card>}
                {leads.data.map((l) => (
                    <Card key={l.id} className={cx('p-4', l.inPool && 'is-pool')}>
                        <Link href={route('leads.show', l.id)} className="block">
                            <div className="flex items-start gap-2">
                                <div className="flex-1 min-w-0">
                                    <div className="font-semibold truncate">{l.name || 'Sin nombre'}</div>
                                    <div className="text-xs text-muted">{l.line} · {l.ago}</div>
                                </div>
                                <StatusChip status={l.status} />
                            </div>
                            {l.interest && <p className="text-sm text-muted mt-2 line-clamp-2">{l.interest}</p>}
                            {tab !== 'todos' && fields.length > 0 && (
                                <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs mt-2">
                                    {fields.slice(0, 4).map((fl) => <div key={fl.key} className="contents"><dt className="text-muted">{fl.label}</dt><dd className="truncate">{l.data[fl.key] ?? '—'}</dd></div>)}
                                </dl>
                            )}
                        </Link>
                        <div className="mt-3 flex items-center justify-between">
                            <span className={cx('text-xs', l.assignee ? 'text-muted' : 'text-pool font-semibold')}>{l.assignee ?? 'En la bolsa'}</span>
                            {l.inPool && <Button variant="pool" size="sm" onClick={() => takeLead(l)}>Tomar</Button>}
                        </div>
                    </Card>
                ))}
                <Pagination meta={leads} />
            </div>
        </Page>
    );
}
