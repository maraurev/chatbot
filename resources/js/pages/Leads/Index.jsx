import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../../components/Icon';
import { StatusChip, StatusSelect, takeLead } from '../../components/lead';
import { ClientChip } from '../../components/client';
import { Button, Card, cx, Empty, Page, Pagination, Segmented } from '../../components/ui';
import { clean, route } from '../../lib/route';

// Color de la fila según el estado (franja a la izquierda + fondo suave)
export const ROW_TONE = {
    nuevo: 'bg-sky-50/70 dark:bg-sky-400/[.06] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-sky-500',
    en_proceso: 'bg-violet-50/70 dark:bg-violet-400/[.06] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-violet-500',
    requiere_atencion: 'bg-red-50/80 dark:bg-red-400/[.08] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-red-500',
    ganado: 'bg-emerald-50/70 dark:bg-emerald-400/[.06] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-emerald-500',
    perdido: 'bg-zinc-100/70 dark:bg-zinc-400/[.05] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-zinc-400',
    reclamo: 'bg-orange-50/80 dark:bg-orange-400/[.07] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-orange-500',
    observacion: 'bg-slate-100/70 dark:bg-slate-400/[.06] [&>td:first-child]:shadow-[inset_4px_0_0] [&>td:first-child]:shadow-slate-500',
};
const CARD_TONE = {
    nuevo: 'border-l-4 border-l-sky-500', en_proceso: 'border-l-4 border-l-violet-500', requiere_atencion: 'border-l-4 border-l-red-500 bg-red-50/60 dark:bg-red-400/[.06]',
    ganado: 'border-l-4 border-l-emerald-500', perdido: 'border-l-4 border-l-zinc-400', reclamo: 'border-l-4 border-l-orange-500', observacion: 'border-l-4 border-l-slate-500',
};
const DOT = {
    nuevo: 'bg-sky-500', en_proceso: 'bg-violet-500', requiere_atencion: 'bg-red-500', ganado: 'bg-emerald-500',
    perdido: 'bg-zinc-400', reclamo: 'bg-orange-500', observacion: 'bg-slate-500',
};

export default function LeadsIndex({ leads, profiles, tab, fields, totalCount, poolCount, lines, sellers, filters, statusCounts }) {
    const { auth, statuses } = usePage().props;
    const vista = filters.vista ?? 'todos';
    const chosen = (filters.status ?? '').split(',').filter(Boolean);
    const [q, setQ] = useState(filters.q ?? '');
    const filtersOn = ['q', 'linea', 'vendedor', 'status', 'desde', 'hasta'].some((k) => filters[k]);
    usePoll(8000, { only: ['leads', 'profiles', 'totalCount', 'poolCount', 'statusCounts'] });

    // Cada cambio se aplica al instante y queda recordado en este navegador (ver lib/remember.js)
    const go = (patch) => router.get(route('leads.index'), clean({ perfil: tab, ...filters, ...patch, page: undefined }), { preserveState: true, preserveScroll: true, replace: true });
    useEffect(() => {
        if (q === (filters.q ?? '')) return;
        const t = setTimeout(() => go({ q }), 400);
        return () => clearTimeout(t);
    }, [q]);
    const toggleStatus = (v) => go({ status: (chosen.includes(v) ? chosen.filter((s) => s !== v) : [...chosen, v]).join(',') || undefined });
    const clearAll = () => { setQ(''); router.get(route('leads.index'), clean({ perfil: tab, vista: filters.vista }), { preserveState: true, preserveScroll: true, replace: true }); };

    const canEdit = (l) => auth.isAdmin || l.assigneeId === auth.id;
    const exportUrl = route('leads.export', { perfil: tab, ...filters });

    return (
        <Page title="Leads" actions={<a href={exportUrl} className="inline-flex items-center gap-2 rounded-control font-semibold px-3 py-1.5 text-xs bg-surface border border-line hover:bg-raised"><Icon name="download" className="w-4 h-4" /><span className="hidden sm:inline">Exportar CSV</span></a>}>
            <Head title="Leads" />
            {/* Perfiles (cada uno con sus columnas) */}
            <div className="flex gap-1 overflow-x-auto scroll-thin -mx-1 px-1 pb-1 mb-4" role="tablist">
                {[...profiles, { id: 'todos', name: 'Todos', count: totalCount }].map((p) => (
                    <Link key={p.id} href={route('leads.index', { ...filters, perfil: p.id, page: undefined })} role="tab" aria-selected={tab === p.id} preserveScroll
                          className={cx('px-3 py-2 text-sm rounded-control whitespace-nowrap transition-colors', tab === p.id ? 'bg-surface text-ink font-semibold border border-line' : 'text-muted hover:text-ink hover:bg-raised')}>
                        {p.name} <span className="text-xs text-muted tabular-nums">{p.count}</span>
                    </Link>
                ))}
            </div>

            {/* Filtros siempre visibles */}
            <div className="panel p-3 sm:p-4 mb-4 space-y-3">
                <div className="flex flex-wrap items-center gap-2">
                    <Segmented value={vista} onChange={(v) => go({ vista: v })}
                               options={[{ value: 'todos', label: 'Todos' }, { value: 'mios', label: 'Míos' }, { value: 'bolsa', label: 'Bolsa', count: poolCount || undefined }]} />
                    <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nombre, teléfono o interés" aria-label="Buscar" className="flex-1 min-w-[200px]" />
                    {lines.length > 1 && (
                        <select value={filters.linea ?? ''} onChange={(e) => go({ linea: e.target.value })} aria-label="Línea" className="flex-1 sm:flex-none sm:w-auto!">
                            <option value="">Todas las líneas</option>
                            {lines.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
                        </select>
                    )}
                    {auth.isAdmin && (
                        <select value={filters.vendedor ?? ''} onChange={(e) => go({ vendedor: e.target.value })} aria-label="Asesor" className="flex-1 sm:flex-none sm:w-auto!">
                            <option value="">Todos los asesores</option>
                            {sellers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                    )}
                    <div className="flex items-center gap-1.5 text-sm w-full sm:w-auto">
                        <span className="text-muted">Del</span>
                        <input type="date" value={filters.desde ?? ''} onChange={(e) => go({ desde: e.target.value })} className="flex-1 min-w-0 sm:flex-none sm:w-auto! px-2!" aria-label="Desde" />
                        <span className="text-muted">al</span>
                        <input type="date" value={filters.hasta ?? ''} onChange={(e) => go({ hasta: e.target.value })} className="flex-1 min-w-0 sm:flex-none sm:w-auto! px-2!" aria-label="Hasta" />
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Estados que quieres ver">
                    <span className="text-xs text-muted mr-1">Estado:</span>
                    {statuses.map((s) => {
                        const on = chosen.includes(s.value);
                        return (
                            <button key={s.value} type="button" onClick={() => toggleStatus(s.value)} aria-pressed={on}
                                    className={cx('inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                                        on ? cx(s.color, 'border-transparent ring-2 ring-offset-1 ring-offset-surface ring-current/30') : 'border-line text-muted hover:text-ink hover:bg-raised')}>
                                <span className={cx('w-2 h-2 rounded-full', DOT[s.value])} />
                                {s.label}
                                <span className="tabular-nums opacity-70">{statusCounts?.[s.value] ?? 0}</span>
                            </button>
                        );
                    })}
                    {chosen.length > 0 && <button type="button" onClick={() => go({ status: undefined })} className="text-xs text-muted hover:text-ink ml-1">Ver todos los estados</button>}
                    {filtersOn && <button type="button" onClick={clearAll} className="text-xs text-muted hover:text-ink ml-auto inline-flex items-center gap-1"><Icon name="x" className="w-3.5 h-3.5" />Limpiar filtros</button>}
                </div>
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
                                <tr key={l.id} onClick={() => router.visit(route('leads.show', l.id))} className={cx('hover:brightness-[.97] dark:hover:brightness-125 cursor-pointer [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line', ROW_TONE[l.status])}>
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
                    <Card key={l.id} className={cx('p-4', CARD_TONE[l.status])}>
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
