import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { StatusChip, takeLead } from '../components/lead';
import { Button, Card, cx, Page } from '../components/ui';
import { route } from '../lib/route';

const fmt = (n) => Number(n).toLocaleString('es-PE');

export default function Dashboard({ stats, porEstado, porDia, recientes, pool, aiOk, waOk, usage, mensajesHoy }) {
    const { auth, statuses } = usePage().props;
    const canLeads = auth.modules.includes('leads');
    usePoll(10000, { only: ['stats', 'porEstado', 'porDia', 'recientes', 'pool', 'mensajesHoy', 'usage'] });
    const h = new Date().getHours();
    const greeting = `${h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches'}, ${auth.name.split(' ')[0]}`;
    const total = Math.max(1, Object.values(porEstado).reduce((a, b) => a + b, 0));

    return (
        <Page title={greeting}>
            <Head title="Inicio" />
            {(!aiOk || !waOk) && auth.isAdmin && (
                <div className="rounded-panel border px-4 py-3 text-sm bg-pool-soft border-pool/30 mb-6 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-6">
                    <span className="font-semibold">Falta configurar:</span>
                    {!aiOk && <Link className="link" href={route('settings.index', { tab: 'ia' })}>la inteligencia artificial</Link>}
                    {!waOk && <Link className="link" href={route('lines.index')}>una línea de WhatsApp conectada</Link>}
                    {!waOk && <span className="text-muted sm:ml-auto">Mientras tanto, prueba el bot en el <Link className="link" href={route('simulator.index')}>simulador</Link>.</span>}
                </div>
            )}

            {canLeads && (
                <Card className="is-pool mb-6 overflow-hidden">
                    <div className="px-4 sm:px-6 pt-5 pb-3 flex items-baseline gap-3">
                        <h2 className="text-lg font-bold">
                            {pool.length === 0 ? 'Nadie espera en la bolsa' : `${stats.bolsa} ${stats.bolsa === 1 ? 'cliente espera que alguien lo tome' : 'clientes esperan que alguien los tome'}`}
                        </h2>
                        {stats.bolsa > pool.length && <Link href={route('leads.index', { perfil: 'todos', vista: 'bolsa' })} className="link text-sm ml-auto">Ver toda la bolsa</Link>}
                    </div>
                    {pool.length === 0 ? (
                        <p className="px-4 sm:px-6 pb-5 text-sm text-muted">Cuando el bot registre un cliente nuevo en tus líneas aparecerá aquí para que lo tomes.</p>
                    ) : (
                        <ul className="divide-y divide-line border-t border-line">
                            {pool.map((l) => (
                                <li key={l.id} className="px-4 sm:px-6 py-3 flex flex-wrap items-center gap-x-4 gap-y-1">
                                    <Link href={route('leads.show', l.id)} className="min-w-0 flex-1 basis-56">
                                        <span className="font-semibold">{l.name || 'Sin nombre'}</span>
                                        {l.interest && <span className="text-muted text-sm"> — {l.interest.slice(0, 60)}</span>}
                                    </Link>
                                    <span className="text-xs text-muted">{l.line}</span>
                                    <span className={cx('text-xs tabular-nums', l.late ? 'text-danger font-semibold' : 'text-muted')} title="Tiempo esperando">espera {l.waiting}</span>
                                    <Button variant="pool" size="sm" onClick={() => takeLead(l)}>Tomar</Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            )}

            <Card className={cx('grid grid-cols-2 md:grid-cols-4 mb-6 [&>div]:p-4 sm:[&>div]:p-5 [&>div:nth-child(odd)]:border-r md:[&>div]:border-r md:[&>div:last-child]:border-r-0 [&>div:nth-child(-n+2)]:border-b md:[&>div]:border-b-0', usage && 'xl:grid-cols-5')}>
                <Stat label="Leads hoy" value={stats.leads_hoy} note={`${stats.leads_total} en total`} />
                <Stat label="Requieren atención" value={stats.atencion} note="el bot los derivó" tone={stats.atencion ? 'text-danger' : ''} />
                <Stat label="Ganados" value={stats.ganados} note="ventas o reservas cerradas" tone="text-brand" />
                <Stat label="Conversaciones" value={stats.conversaciones} note={mensajesHoy !== null ? `${mensajesHoy} mensajes hoy` : null} />
                {usage && (
                    <div className="col-span-2 md:col-span-4 xl:col-span-1 border-r-0! border-t xl:border-t-0">
                        <div className="text-sm text-muted">IA este mes</div>
                        <div className="text-3xl font-extrabold tabular-nums mt-1">{fmt(usage.requests)}</div>
                        <div className="text-xs text-muted mt-1">llamadas, {fmt(usage.tokens)} tokens. <Link href={route('lines.index')} className="link">Ver por línea</Link></div>
                    </div>
                )}
            </Card>

            {canLeads && <LeadsChart data={porDia} />}

            {canLeads && (
                <div className="grid lg:grid-cols-3 gap-6">
                    <Card className="p-4 sm:p-6">
                        <h2 className="font-bold mb-4">Leads por estado</h2>
                        <div className="flex h-2.5 rounded-full overflow-hidden bg-raised mb-4" role="img" aria-label="Distribución de leads por estado">
                            {statuses.filter((s) => porEstado[s.value] > 0).map((s) => (
                                <div key={s.value} className={cx(s.color, 'bg-current!')} style={{ width: `${(porEstado[s.value] / total) * 100}%` }} />
                            ))}
                        </div>
                        <ul className="space-y-2 text-sm">
                            {statuses.map((s) => (
                                <li key={s.value} className="flex items-center gap-2">
                                    <span className={cx('w-2.5 h-2.5 rounded-full bg-current!', s.color)} />
                                    <Link href={route('leads.index', { perfil: 'todos', status: s.value })} className="flex-1 hover:underline">{s.label}</Link>
                                    <span className="tabular-nums font-semibold">{porEstado[s.value] ?? 0}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card className="lg:col-span-2 overflow-hidden">
                        <div className="px-4 sm:px-6 pt-5 pb-3 flex items-baseline">
                            <h2 className="font-bold flex-1">Últimos leads</h2>
                            <Link href={route('leads.index')} className="link text-sm">Ver todos</Link>
                        </div>
                        <ul className="divide-y divide-line border-t border-line">
                            {recientes.length === 0 && (
                                <li className="px-6 py-10 text-center text-sm text-muted">
                                    Aún no hay leads.{auth.modules.includes('simulator') && <> Prueba el bot en el <Link className="link" href={route('simulator.index')}>simulador</Link>.</>}
                                </li>
                            )}
                            {recientes.map((l) => (
                                <li key={l.id} className={l.inPool ? 'is-pool' : ''}>
                                    <Link href={route('leads.show', l.id)} className="px-4 sm:px-6 py-3 flex flex-wrap items-center gap-x-4 gap-y-1 hover:bg-raised">
                                        <span className="min-w-0 flex-1 basis-48">
                                            <span className="font-medium block truncate">{l.name || 'Sin nombre'}</span>
                                            <span className="text-xs text-muted">{l.phone} · {l.line}</span>
                                        </span>
                                        <span className={cx('text-xs', l.assignee ? 'text-muted' : 'text-pool font-semibold')}>{l.assignee ?? 'En la bolsa'}</span>
                                        <StatusChip status={l.status} />
                                        <span className="text-xs text-muted w-24 text-right">{l.ago}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            )}
        </Page>
    );
}

function Stat({ label, value, note, tone }) {
    return (
        <div>
            <div className="text-sm text-muted">{label}</div>
            <div className={cx('text-3xl font-extrabold tabular-nums mt-1', tone)}>{value}</div>
            {note && <div className="text-xs text-muted mt-1">{note}</div>}
        </div>
    );
}

/** Barras de leads por día (14 días). Hoy va en el color de la marca. */
function LeadsChart({ data }) {
    const max = Math.max(1, ...data.map((d) => d.total));
    const total = data.reduce((a, d) => a + d.total, 0);
    const week = data.slice(7).reduce((a, d) => a + d.total, 0);
    const prev = data.slice(0, 7).reduce((a, d) => a + d.total, 0);
    const diff = week - prev;
    return (
        <Card className="p-4 sm:p-6 mb-6">
            <div className="flex flex-wrap items-baseline gap-x-6 gap-y-1 mb-5">
                <h2 className="font-bold flex-1">Leads de los últimos 14 días</h2>
                <span className="text-sm text-muted">
                    <strong className="text-ink tabular-nums">{week}</strong> esta semana
                    {prev > 0 || week > 0 ? <span className={cx('ml-2 tabular-nums', diff > 0 ? 'text-brand' : diff < 0 ? 'text-danger' : '')}>{diff > 0 ? '+' : ''}{diff} frente a la anterior</span> : null}
                </span>
            </div>
            <div className="flex items-end gap-1 sm:gap-2 h-36" role="img" aria-label={`${total} leads en 14 días; ${week} en los últimos 7`}>
                {data.map((d, i) => {
                    const today = i === data.length - 1;
                    return (
                        <div key={d.date} className="group flex-1 h-full flex flex-col justify-end items-center gap-1.5 min-w-0">
                            <span className={cx('text-[11px] tabular-nums transition-opacity', d.total ? 'text-muted' : 'opacity-0', !today && 'sm:opacity-0 sm:group-hover:opacity-100')}>{d.total}</span>
                            <div className={cx('w-full max-w-9 rounded-t-[5px] transition-colors', today ? 'bg-brand' : 'bg-brand/30 group-hover:bg-brand/55')}
                                 style={{ height: d.total ? `${Math.max(6, (d.total / max) * 100)}%` : '3px', opacity: d.total ? 1 : 0.5 }} title={`${d.label}: ${d.total} leads`} />
                        </div>
                    );
                })}
            </div>
            <div className="flex gap-1 sm:gap-2 mt-2 border-t border-line pt-2">
                {data.map((d, i) => (
                    <span key={d.date} className={cx('flex-1 text-center text-[10px] sm:text-[11px] text-muted truncate', i % 2 && i !== data.length - 1 && 'invisible sm:visible', i === data.length - 1 && 'text-ink font-semibold')}>
                        {i === data.length - 1 ? 'Hoy' : d.label}
                    </span>
                ))}
            </div>
        </Card>
    );
}
