import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../../components/Icon';
import { RatingChip, TagChips } from '../../components/client';
import ColumnsModal, { FieldValue } from '../../components/ClientFields';
import { Button, Card, cx, Empty, Field, Modal, Page, Pagination, Segmented } from '../../components/ui';
import { clean, route } from '../../lib/route';

/** Contactos por pestañas (Clientes, Proveedores…): cada pestaña es su propia tabla, con sus columnas y gráficos. */
export default function ContactsIndex({ types, type, clients, ratings, filters, total, stats, fields, fieldTypes, chartOptions }) {
    const { auth } = usePage().props;
    const [q, setQ] = useState(filters.q ?? '');
    const [modal, setModal] = useState(null); // columns | charts | newTab | rename | deleteTab | {move|add|remove, row}
    const go = (patch) => router.get(route('clients.index'), clean({ ...filters, tipo: type.id, ...patch, page: undefined }), { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => { setQ(filters.q ?? ''); }, [type.id]);
    useEffect(() => {
        if (q === (filters.q ?? '')) return;
        const t = setTimeout(() => go({ q }), 350);
        return () => clearTimeout(t);
    }, [q]);

    const options = [{ value: '', label: 'Todos' }, ...ratings.map((r) => ({ value: r.value, label: r.label })), { value: 'sin', label: 'Sin calificar' }];
    const filtersOn = ['q', 'calificacion', 'desde', 'hasta'].some((k) => filters[k]);
    const empty = total === 0
        ? <Empty icon="star" title={`Todavía no hay ${type.name.toLowerCase()} guardados`}>Desde una conversación o un lead, usa «Guardar como…» y elige {type.singular.toLowerCase()}.</Empty>
        : <Empty icon="star" title="Nadie coincide con estos filtros" />;
    const closeModal = () => setModal(null);

    return (
        <Page title="Contactos" actions={<>
            {auth.isAdmin && <Button variant="quiet" size="sm" onClick={() => setModal('columns')}><Icon name="columns" className="w-4 h-4" /><span className="hidden sm:inline">Columnas</span></Button>}
            {total > 0 && (
                <a href={route('clients.export', clean({ ...filters, tipo: type.id }))} className="inline-flex items-center gap-2 rounded-control font-semibold px-3 py-1.5 text-xs bg-surface border border-line hover:bg-raised">
                    <Icon name="download" className="w-4 h-4" /><span className="hidden sm:inline">Exportar a Excel</span>
                </a>
            )}
        </>}>
            <Head title={type.name} />

            {/* Pestañas */}
            <div className="flex items-center gap-1 overflow-x-auto scroll-thin -mx-1 px-1 pb-1 mb-4" role="tablist">
                {types.map((t) => (
                    <Link key={t.id} href={route('clients.index', { tipo: t.id })} role="tab" aria-selected={t.id === type.id} preserveScroll
                          className={cx('px-3 py-2 text-sm rounded-control whitespace-nowrap transition-colors', t.id === type.id ? 'bg-surface text-ink font-semibold border border-line' : 'text-muted hover:text-ink hover:bg-raised')}>
                        {t.name} <span className="text-xs text-muted tabular-nums">{t.count}</span>
                    </Link>
                ))}
                {auth.isAdmin && (
                    <>
                        <button type="button" onClick={() => setModal('newTab')} className="px-3 py-2 text-sm rounded-control whitespace-nowrap text-muted hover:text-ink hover:bg-raised inline-flex items-center gap-1"><Icon name="plus" className="w-4 h-4" />Nueva pestaña</button>
                        <TabMenu type={type} types={types} onRename={() => setModal('rename')} onDelete={() => setModal('deleteTab')} />
                    </>
                )}
            </div>

            {total > 0 && <Stats stats={stats} charts={type.charts} canEdit={auth.isAdmin} onEdit={() => setModal('charts')} />}

            <div className="flex flex-wrap items-center gap-3 mb-4">
                <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nombre o teléfono" aria-label="Buscar" className="w-full sm:w-64" />
                <div className="overflow-x-auto scroll-thin"><Segmented value={filters.calificacion ?? ''} onChange={(v) => go({ calificacion: v })} options={options} /></div>
                <div className="flex items-center gap-1.5 text-sm w-full sm:w-auto">
                    <span className="text-muted whitespace-nowrap">Agregados del</span>
                    <input type="date" value={filters.desde ?? ''} onChange={(e) => go({ desde: e.target.value })} className="flex-1 min-w-0 sm:flex-none sm:w-auto! px-2!" aria-label="Desde" />
                    <span className="text-muted">al</span>
                    <input type="date" value={filters.hasta ?? ''} onChange={(e) => go({ hasta: e.target.value })} className="flex-1 min-w-0 sm:flex-none sm:w-auto! px-2!" aria-label="Hasta" />
                </div>
                {filtersOn && <button type="button" className="text-xs text-muted hover:text-ink" onClick={() => { setQ(''); router.get(route('clients.index'), { tipo: type.id }, { preserveState: true, replace: true }); }}>Limpiar filtros</button>}
                <span className="text-sm text-muted ml-auto">{total} {total === 1 ? type.singular.toLowerCase() : type.name.toLowerCase()}</span>
            </div>

            <Card className="overflow-x-auto scroll-thin hidden md:block">
                <table className="w-full text-sm">
                    <thead className="table-head">
                        <tr>
                            <th>{type.singular}</th>{fields.map((f) => <th key={f.id} className="whitespace-nowrap">{f.label}</th>)}
                            <th>Calificación</th><th className="text-right!">Pedidos</th><th className="text-right!">Concretados</th><th>Desde</th><th className="text-right!">Último contacto</th><th />
                        </tr>
                    </thead>
                    <tbody>
                        {clients.data.length === 0 && <tr><td colSpan={8 + fields.length}>{empty}</td></tr>}
                        {clients.data.map((c) => (
                            <tr key={c.membershipId} onClick={() => router.visit(route('clients.show', c.id))} className="hover:bg-raised cursor-pointer [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line">
                                <td>
                                    <div className="font-semibold">{c.name || 'Sin nombre'}</div>
                                    <div className="text-xs text-muted">{c.phone}</div>
                                    {c.otherTypes.length > 0 && <div className="text-xs text-muted mt-0.5">También: {c.otherTypes.join(', ')}</div>}
                                </td>
                                {fields.map((f) => <td key={f.id} className="max-w-[220px]"><FieldValue field={f} entry={c.data[f.key]} /></td>)}
                                <td><RatingChip rating={c.rating} tone={c.ratingTone} /></td>
                                <td className="text-right tabular-nums">{c.requests}</td>
                                <td className="text-right tabular-nums">{c.won}</td>
                                <td className="text-muted">{c.since}</td>
                                <td className="text-muted text-right whitespace-nowrap">{c.lastContact ?? '—'}</td>
                                <td onClick={(e) => e.stopPropagation()} className="text-right"><RowMenu row={c} type={type} onPick={(action) => setModal({ action, row: c })} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <Pagination meta={clients} />
            </Card>

            <div className="md:hidden space-y-2">
                {clients.data.length === 0 && <Card>{empty}</Card>}
                {clients.data.map((c) => (
                    <Card key={c.membershipId} className="p-4">
                        <div className="flex items-start gap-2">
                            <Link href={route('clients.show', c.id)} className="flex-1 min-w-0">
                                <div className="font-semibold truncate">{c.name || 'Sin nombre'}</div>
                                <div className="text-xs text-muted">{c.phone} · {c.requests} {c.requests === 1 ? 'pedido' : 'pedidos'}</div>
                                <dl className="mt-1 space-y-0.5 text-xs">
                                    {fields.filter((f) => c.data[f.key]).map((f) => <div key={f.id} className="flex gap-1"><dt className="text-muted">{f.label}:</dt><dd className="truncate"><FieldValue field={f} entry={c.data[f.key]} /></dd></div>)}
                                </dl>
                                {c.lastContact && <p className="text-xs text-muted mt-2">Último contacto {c.lastContact}</p>}
                            </Link>
                            <div className="flex flex-col items-end gap-2">
                                {c.rating && <RatingChip rating={c.rating} tone={c.ratingTone} />}
                                <RowMenu row={c} type={type} onPick={(action) => setModal({ action, row: c })} />
                            </div>
                        </div>
                    </Card>
                ))}
                <Pagination meta={clients} />
            </div>

            {auth.isAdmin && <ColumnsModal open={modal === 'columns'} onClose={closeModal} fields={fields} types={fieldTypes} typeId={type.id} typeName={type.name} />}
            {auth.isAdmin && <ChartsModal open={modal === 'charts'} onClose={closeModal} type={type} options={chartOptions} />}
            {auth.isAdmin && <TabNameModal open={modal === 'newTab' || modal === 'rename'} onClose={closeModal} type={modal === 'rename' ? type : null} />}
            {auth.isAdmin && <DeleteTabModal open={modal === 'deleteTab'} onClose={closeModal} type={type} total={total} fields={fields} />}
            <MoveModal open={modal?.action === 'move' || modal?.action === 'add'} onClose={closeModal} action={modal?.action} row={modal?.row} type={type} types={types} />
            <RemoveModal open={modal?.action === 'remove'} onClose={closeModal} row={modal?.row} type={type} />
        </Page>
    );
}

/** Menú de cada fila: mover, agregar también a otra pestaña, quitar de esta. */
function RowMenu({ row, type, onPick }) {
    const [open, setOpen] = useState(false);
    useEffect(() => {
        if (!open) return;
        const close = () => setOpen(false);
        window.addEventListener('click', close);
        return () => window.removeEventListener('click', close);
    }, [open]);
    const items = [
        ['move', 'arrow-right', 'Mover a otra pestaña'],
        ['add', 'plus', 'Agregar también a…'],
        ['remove', 'trash', `Quitar de ${type.name}`],
    ];
    return (
        <div className="relative inline-block">
            <button type="button" onClick={(e) => { e.stopPropagation(); setOpen(!open); }} className="p-1.5 rounded-control text-muted hover:text-ink hover:bg-raised" aria-label={`Acciones para ${row.name || row.phone}`} aria-expanded={open}>
                <Icon name="more" className="w-4 h-4" />
            </button>
            {open && (
                <div className="absolute right-0 top-full mt-1 z-20 w-56 panel p-1 shadow-lg text-left" role="menu">
                    {items.map(([a, icon, label]) => (
                        <button key={a} type="button" role="menuitem" onClick={(e) => { e.stopPropagation(); setOpen(false); onPick(a); }}
                                className={cx('w-full flex items-center gap-2 px-3 py-2 text-sm rounded-control hover:bg-raised', a === 'remove' && 'text-danger')}>
                            <Icon name={icon} className="w-4 h-4" />{label}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/** Mover (sale de esta pestaña) o agregar también a otra (queda en las dos). */
function MoveModal({ open, onClose, action, row, type, types }) {
    const [to, setTo] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    useEffect(() => { if (open) { setTo(''); setError(''); } }, [open]);
    if (!row) return null;
    const others = types.filter((t) => t.id !== type.id);
    const moving = action === 'move';

    const save = () => {
        setBusy(true);
        const opts = { preserveScroll: true, preserveState: true, onSuccess: onClose, onError: (e) => setError(e.to ?? Object.values(e)[0]), onFinish: () => setBusy(false) };
        moving
            ? router.post(route('clients.move', row.id), { from: type.id, to }, opts)
            : router.post(route('clients.store', row.id), { type_id: to, name: row.name }, opts);
    };

    return (
        <Modal open={open} onClose={onClose} title={moving ? 'Mover a otra pestaña' : 'Agregar también a…'} size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy} disabled={!to}>{moving ? 'Mover' : 'Agregar'}</Button></>}>
            <div className="space-y-3 text-sm">
                <p>
                    {moving
                        ? <><strong>{row.name || row.phone}</strong> saldrá de {type.name}. Los datos de las columnas que existen en las dos pestañas (mismo nombre) se conservan; los demás se descartan.</>
                        : <><strong>{row.name || row.phone}</strong> seguirá en {type.name} y también estará en la pestaña que elijas, con su propia ficha.</>}
                </p>
                {others.length === 0 ? <p className="text-muted">No hay otras pestañas. Crea una con «Nueva pestaña».</p> : (
                    <div className="flex flex-wrap gap-2" role="radiogroup">
                        {others.map((t) => (
                            <button key={t.id} type="button" role="radio" aria-checked={String(to) === String(t.id)} onClick={() => setTo(t.id)}
                                    className={cx('rounded-full px-3 py-1.5 text-sm font-medium border', String(to) === String(t.id) ? 'bg-brand text-brand-ink border-brand' : 'bg-surface border-line text-muted hover:text-ink')}>
                                {t.name}
                            </button>
                        ))}
                    </div>
                )}
                {error && <p className="text-danger text-sm" role="alert">{error}</p>}
            </div>
        </Modal>
    );
}

function RemoveModal({ open, onClose, row, type }) {
    const [busy, setBusy] = useState(false);
    if (!row) return null;
    const remove = () => {
        setBusy(true);
        router.delete(route('clients.destroy', row.id), { data: { type_id: type.id, stay: 1 }, preserveScroll: true, preserveState: true, onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={`Quitar de ${type.name}`} size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button variant="danger" onClick={remove} loading={busy}>Quitar</Button></>}>
            <p className="text-sm"><strong>{row.name || row.phone}</strong> saldrá de {type.name}, junto con su calificación, notas y los datos de esta tabla. Sus conversaciones y leads se conservan{row.otherTypes.length ? `, y sigue en ${row.otherTypes.join(', ')}` : ''}.</p>
        </Modal>
    );
}

/** Opciones de la pestaña actual (renombrar, mover, eliminar). */
function TabMenu({ type, types, onRename, onDelete }) {
    const [open, setOpen] = useState(false);
    const i = types.findIndex((t) => t.id === type.id);
    useEffect(() => {
        if (!open) return;
        const close = () => setOpen(false);
        window.addEventListener('click', close);
        return () => window.removeEventListener('click', close);
    }, [open]);
    const move = (dir) => router.post(route('contact-types.move', type.id), { dir }, { preserveScroll: true, preserveState: true });
    return (
        <div className="relative">
            <button type="button" onClick={(e) => { e.stopPropagation(); setOpen(!open); }} className="p-2 rounded-control text-muted hover:text-ink hover:bg-raised" aria-label={`Opciones de la pestaña ${type.name}`} aria-expanded={open}>
                <Icon name="more" className="w-4 h-4" />
            </button>
            {open && (
                <div className="fixed sm:absolute right-4 sm:right-auto sm:left-0 top-auto mt-1 z-30 w-56 panel p-1 shadow-lg" role="menu">
                    <MenuItem icon="edit" onClick={onRename}>Renombrar «{type.name}»</MenuItem>
                    {i > 0 && <MenuItem icon="arrow-left" onClick={() => move('left')}>Mover a la izquierda</MenuItem>}
                    {i < types.length - 1 && <MenuItem icon="arrow-right" onClick={() => move('right')}>Mover a la derecha</MenuItem>}
                    {!type.isSystem && <MenuItem icon="trash" danger onClick={onDelete}>Eliminar pestaña</MenuItem>}
                </div>
            )}
        </div>
    );
}

function MenuItem({ icon, danger, onClick, children }) {
    return (
        <button type="button" role="menuitem" onClick={onClick} className={cx('w-full flex items-center gap-2 px-3 py-2 text-sm rounded-control hover:bg-raised text-left', danger && 'text-danger')}>
            <Icon name={icon} className="w-4 h-4" />{children}
        </button>
    );
}

function TabNameModal({ open, onClose, type }) {
    const form = useForm({ name: '' });
    useEffect(() => { if (open) { form.clearErrors(); form.setData('name', type?.name ?? ''); } }, [open]);
    const save = (e) => {
        e?.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        type ? form.put(route('contact-types.update', type.id), opts) : form.post(route('contact-types.store'), opts);
    };
    return (
        <Modal open={open} onClose={onClose} title={type ? 'Renombrar pestaña' : 'Nueva pestaña'} size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={form.processing}>{type ? 'Guardar' : 'Crear pestaña'}</Button></>}>
            <form onSubmit={save} className="space-y-3 text-sm">
                {!type && <p className="text-muted">Cada pestaña tiene su propia tabla, columnas y gráficos. Ej.: Proveedores, Transportistas, Socios.</p>}
                <Field label="Nombre (en plural)" error={form.errors.name} required>
                    {(id) => <input id={id} autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="w-full" placeholder="Proveedores" />}
                </Field>
            </form>
        </Modal>
    );
}

function DeleteTabModal({ open, onClose, type, total, fields }) {
    const [confirm, setConfirm] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => { if (open) setConfirm(''); }, [open]);
    const ok = confirm.trim().toLowerCase() === type.name.toLowerCase();
    const remove = () => { setBusy(true); router.delete(route('contact-types.destroy', type.id), { onSuccess: onClose, onFinish: () => setBusy(false) }); };
    return (
        <Modal open={open} onClose={onClose} title={`Eliminar la pestaña ${type.name}`}
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button variant="danger" onClick={remove} loading={busy} disabled={!ok}>Eliminar pestaña y su tabla</Button></>}>
            <div className="space-y-3 text-sm">
                <div className="flex gap-2 rounded-panel border border-danger/30 bg-danger-soft px-3 py-2.5">
                    <Icon name="alert" className="w-4 h-4 mt-0.5 shrink-0 text-danger" />
                    <div>
                        <p>Se eliminará <strong>toda la tabla de {type.name}</strong>:</p>
                        <ul className="list-disc ml-4 mt-1 space-y-0.5">
                            <li>{fields.length} {fields.length === 1 ? 'columna' : 'columnas'}{fields.length ? ` (${fields.map((f) => f.label).join(', ')})` : ''} y sus datos.</li>
                            <li>{total} {total === 1 ? 'contacto sale' : 'contactos salen'} de esta lista, con su calificación y notas de esta pestaña.</li>
                            <li>Sus gráficos.</li>
                        </ul>
                        <p className="mt-1">Las conversaciones y leads de esos contactos <strong>se conservan</strong>, y siguen en sus otras pestañas. No se puede deshacer.</p>
                    </div>
                </div>
                <Field label={`Escribe «${type.name}» para confirmar`}>
                    {(id) => <input id={id} value={confirm} onChange={(e) => setConfirm(e.target.value)} className="w-full" autoComplete="off" />}
                </Field>
            </div>
        </Modal>
    );
}

/** Elegir qué gráficos muestra esta pestaña. */
function ChartsModal({ open, onClose, type, options }) {
    const [chosen, setChosen] = useState([]);
    const [busy, setBusy] = useState(false);
    useEffect(() => { if (open) setChosen(type.charts ?? []); }, [open]);
    const toggle = (v) => setChosen(chosen.includes(v) ? chosen.filter((c) => c !== v) : [...chosen, v]);
    const save = () => { setBusy(true); router.put(route('contact-types.update', type.id), { charts: chosen.length ? chosen : [''] }, { preserveScroll: true, preserveState: true, onSuccess: onClose, onFinish: () => setBusy(false) }); };
    return (
        <Modal open={open} onClose={onClose} title={`Gráficos de ${type.name}`}
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy}>Guardar</Button></>}>
            <div className="space-y-2 text-sm">
                <p className="text-muted mb-3">Elige qué ver arriba de la tabla. Las columnas de esta pestaña también pueden tener su gráfico (cuántos tienen cada valor).</p>
                {options.map((o) => (
                    <label key={o.value} className={cx('flex gap-3 items-center rounded-control border px-3 py-2.5 cursor-pointer', chosen.includes(o.value) ? 'border-brand bg-brand-soft' : 'border-line')}>
                        <input type="checkbox" checked={chosen.includes(o.value)} onChange={() => toggle(o.value)} />
                        <span>{o.label}</span>
                    </label>
                ))}
            </div>
        </Modal>
    );
}

const pct = (a, b) => (b ? Math.round((a / b) * 100) : 0);
const bar = { brand: 'bg-brand', pool: 'bg-pool', danger: 'bg-danger', quiet: 'bg-line' };

/** Gráficos elegidos para la pestaña. */
function Stats({ stats: s, charts, canEdit, onEdit }) {
    const show = (k) => charts.includes(k);
    const blocks = [];
    if (show('kpis') || show('attentions') || show('ratings')) {
        blocks.push(
            <Card key="summary" className="p-5 space-y-5">
                {show('kpis') && (
                    <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4 gap-4">
                        <Kpi label="Total" value={s.total} />
                        <Kpi label="Concretaron" value={s.buyers} note={`${pct(s.buyers, s.total)}% del total`} />
                        <Kpi label="Más de una vez" value={s.recurrent} note={`${pct(s.recurrent, s.buyers)}% de los que concretan`} />
                        <Kpi label="Pedidos por contacto" value={s.avgRequests} note="en promedio" />
                    </div>
                )}
                {show('attentions') && (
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
                )}
                {show('ratings') && <Ratings ratings={s.ratings} />}
            </Card>,
        );
    }
    if (show('top')) blocks.push(<TopCard key="top" s={s} />);
    s.byField.forEach((f) => blocks.push(<BarsCard key={f.id} title={f.title} items={f.items} note={f.empty ? `${f.empty} sin este dato` : null} />));

    return (
        <div className="mb-6">
            {canEdit && (
                <div className="flex justify-end mb-2">
                    <button type="button" onClick={onEdit} className="text-xs text-muted hover:text-ink inline-flex items-center gap-1"><Icon name="chart" className="w-3.5 h-3.5" />Personalizar gráficos</button>
                </div>
            )}
            {blocks.length === 0
                ? <p className="text-sm text-muted">Sin gráficos en esta pestaña.</p>
                : <div className="grid lg:grid-cols-2 gap-4">{blocks}</div>}
        </div>
    );
}

function Ratings({ ratings }) {
    const rated = ratings.reduce((a, r) => a + r.count, 0);
    return (
        <div>
            <div className="text-sm text-muted mb-2">Calificación</div>
            <div className="flex h-2.5 rounded-full overflow-hidden bg-raised" role="img" aria-label={ratings.map((r) => `${r.label}: ${r.count}`).join(', ')}>
                {ratings.filter((r) => r.count).map((r) => <div key={r.value} className={bar[r.tone]} style={{ width: `${pct(r.count, rated)}%` }} />)}
            </div>
            <ul className="flex flex-wrap gap-x-4 gap-y-1 mt-2 text-xs">
                {ratings.map((r) => <li key={r.value} className="flex items-center gap-1.5"><span className={cx('w-2.5 h-2.5 rounded-full', bar[r.tone])} />{r.label} <span className="tabular-nums font-semibold">{r.count}</span></li>)}
            </ul>
        </div>
    );
}

function TopCard({ s }) {
    return (
        <BarsCard title="Lo más pedido por los que concretan" right={`${s.wonTotal} ${s.wonTotal === 1 ? 'venta' : 'ventas'}`}
                  items={s.top.map((t) => ({ label: t.label, count: t.count, muted: !t.category }))}
                  emptyText="Aparecerá cuando haya pedidos ganados."
                  note={s.topUncategorized > 0 && s.top.length > 0 ? `${s.topUncategorized} ${s.topUncategorized === 1 ? 'venta no tiene' : 'ventas no tienen'} categoría del catálogo; van agrupadas por lo que pidieron, en gris.` : null} />
    );
}

function BarsCard({ title, right, items, note, emptyText = 'Aún no hay datos en esta columna.' }) {
    const max = Math.max(1, ...items.map((t) => t.count));
    return (
        <Card className="p-5">
            <div className="flex items-baseline gap-2 mb-3">
                <h2 className="font-bold flex-1">{title}</h2>
                {right && <span className="text-xs text-muted tabular-nums">{right}</span>}
            </div>
            {items.length === 0 ? <p className="text-sm text-muted">{emptyText}</p> : (
                <ol className="space-y-2">
                    {items.map((t, i) => (
                        <li key={i} className="text-sm">
                            <div className="flex gap-2 justify-between"><span className={cx('truncate', t.muted && 'text-muted')}>{t.label}</span><span className="tabular-nums font-semibold">{t.count}</span></div>
                            <div className="h-1.5 rounded-full bg-raised mt-1"><div className="h-full rounded-full bg-brand" style={{ width: `${(t.count / max) * 100}%` }} /></div>
                        </li>
                    ))}
                </ol>
            )}
            {note && <p className="text-xs text-muted mt-3">{note}</p>}
        </Card>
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
