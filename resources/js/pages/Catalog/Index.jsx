import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import CatalogFiles from '../../components/CatalogFiles';
import CategoryTree, { CategoryOptions, flatten } from '../../components/CategoryTree';
import Icon from '../../components/Icon';
import TagInput from '../../components/TagInput';
import { Button, Card, Chip, cx, Empty, Field, Input, Modal, Page, Pagination, Segmented, TAG_COLORS, TagChip } from '../../components/ui';
import { route } from '../../lib/route';

const ONLY_LIST = ['items', 'tree', 'uncategorized', 'tags', 'totals', 'filters'];

export default function CatalogIndex({ items, filters, tree, uncategorized, tags, totals, generalFiles, editing, media }) {
    const [q, setQ] = useState(filters.q ?? '');
    const [selected, setSelected] = useState([]);
    const [tagsOpen, setTagsOpen] = useState(false);
    const [showAllTags, setShowAllTags] = useState(false);

    const visit = (patch, opts = {}) => {
        const params = Object.fromEntries(Object.entries({ ...filters, ...patch })
            .filter(([, v]) => v !== '' && v !== null && v !== undefined && !(Array.isArray(v) && v.length === 0)));
        if (params.vista === 'items') delete params.vista;
        router.get(route('catalog.index'), params, { preserveState: true, preserveScroll: true, replace: true, ...opts });
    };
    const openItem = (id) => visit({ editar: id }, { only: ['editing'] });
    const closeItem = () => visit({ editar: undefined }, { only: ['editing'] });

    useEffect(() => {
        if (q === (filters.q ?? '')) return;
        const t = setTimeout(() => visit({ q, page: undefined }), 300);
        return () => clearTimeout(t);
    }, [q]);
    useEffect(() => setSelected((s) => s.filter((id) => items.data.some((i) => i.id === id))), [items.data]);

    const toggleTag = (id) => {
        const cur = filters.tags ?? [];
        visit({ tags: cur.includes(id) ? cur.filter((t) => t !== id) : [...cur, id], page: undefined });
    };
    const filtering = filters.q || filters.cat || filters.estado || (filters.tags ?? []).length > 0;
    const allOnPage = items.data.length > 0 && items.data.every((i) => selected.includes(i.id));
    const visibleTags = showAllTags ? tags : tags.slice(0, 14);

    return (
        <Page title="Catálogo" actions={<>
            <Button variant="quiet" size="sm" onClick={() => setTagsOpen(true)}><Icon name="tag" className="w-4 h-4" /><span className="hidden sm:inline">Etiquetas</span></Button>
            <Button size="sm" onClick={() => openItem('nuevo')}><Icon name="plus" className="w-4 h-4" />Nuevo ítem</Button>
        </>}>
            <Head title="Catálogo" />
            <div className="flex flex-wrap items-center gap-3 mb-4">
                <Segmented value={filters.vista} onChange={(v) => visit({ vista: v, page: undefined })}
                           options={[{ value: 'items', label: 'Ítems', count: totals.items }, { value: 'archivos', label: 'Archivos generales', count: generalFiles.length }]} />
                <p className="text-sm text-muted flex-1 min-w-[240px]">El bot solo cotiza con estos precios. Los inactivos no se le muestran ({totals.active} activos).</p>
            </div>

            {filters.vista === 'archivos' ? (
                <Card className="p-4 sm:p-6 max-w-3xl">
                    <CatalogFiles files={generalFiles} uploadUrl={route('catalog.files.general')} tags={tags} media={media} only={['generalFiles', 'tags']}
                                  title="Archivos generales de la empresa" hint="Brochure, lista de precios, políticas, catálogo en PDF… El bot los envía cuando el cliente los pide." />
                </Card>
            ) : (
                <div className="grid lg:grid-cols-[270px_minmax(0,1fr)] gap-6 items-start">
                <Card className="hidden lg:block p-3 sticky top-24 max-h-[calc(100dvh-8rem)] overflow-y-auto scroll-thin">
                    <CategoryTree tree={tree} selected={filters.cat} total={totals.items} uncategorized={uncategorized}
                                  onSelect={(id) => visit({ cat: id ?? undefined, page: undefined })} />
                </Card>
                <div className="min-w-0">
                    {filters.cat && filters.cat !== 'sin' && <Breadcrumb tree={tree} id={Number(filters.cat)} onSelect={(id) => visit({ cat: id ?? undefined, page: undefined })} />}
                    <Card className="p-3 mb-4 space-y-3">
                        <div className="grid sm:grid-cols-[1fr_200px_190px] lg:grid-cols-[1fr_190px] gap-2">
                            <div className="relative">
                                <Icon name="search" className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
                                <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar por nombre, categoría, etiqueta o característica" className="w-full pl-9!" aria-label="Buscar en el catálogo" />
                            </div>
                            <select value={filters.cat ?? ''} onChange={(e) => visit({ cat: e.target.value, page: undefined })} aria-label="Categoría" className="lg:hidden">
                                <option value="">Todas las categorías</option>
                                <CategoryOptions tree={tree} />
                                {uncategorized > 0 && <option value="sin">Sin categoría</option>}
                            </select>
                            <select value={filters.estado ?? ''} onChange={(e) => visit({ estado: e.target.value, page: undefined })} aria-label="Estado">
                                <option value="">Activos e inactivos</option>
                                <option value="activos">Solo activos</option>
                                <option value="inactivos">Solo inactivos</option>
                            </select>
                        </div>
                        {tags.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-xs text-muted mr-1">Etiquetas:</span>
                                {visibleTags.map((t) => <TagChip key={t.id} tag={t} active={(filters.tags ?? []).includes(t.id)} onClick={() => toggleTag(t.id)} />)}
                                {tags.length > 14 && <button type="button" className="text-xs link" onClick={() => setShowAllTags(!showAllTags)}>{showAllTags ? 'Ver menos' : `Ver todas (${tags.length})`}</button>}
                                {filtering && <button type="button" className="text-xs text-muted hover:text-ink ml-auto" onClick={() => { setQ(''); router.get(route('catalog.index'), {}, { preserveState: true, replace: true }); }}>Limpiar filtros</button>}
                            </div>
                        )}
                    </Card>

                    {selected.length > 0 && <BulkBar ids={selected} tags={tags} tree={tree} onDone={() => setSelected([])} />}

                    <Card className="overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="table-head">
                                    <tr>
                                        <th className="w-10"><input type="checkbox" checked={allOnPage} onChange={(e) => setSelected(e.target.checked ? items.data.map((i) => i.id) : [])} aria-label="Seleccionar todos los de esta página" /></th>
                                        <th>Ítem</th><th className="hidden sm:table-cell">Categoría</th><th className="hidden sm:table-cell">Precio</th><th className="hidden lg:table-cell">Disponibilidad</th><th className="hidden sm:table-cell">Archivos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {items.data.length === 0 && (
                                        <tr><td colSpan={6}>
                                            {filtering ? <Empty icon="search" title="Nada coincide con estos filtros" /> : (
                                                <Empty icon="box" title="Tu catálogo está vacío" action={<Button onClick={() => openItem('nuevo')}><Icon name="plus" className="w-4 h-4" />Agregar el primer ítem</Button>}>
                                                    Agrega máquinas, paquetes turísticos, productos o servicios con su precio.
                                                </Empty>
                                            )}
                                        </td></tr>
                                    )}
                                    {items.data.map((i) => (
                                        <tr key={i.id} onClick={() => openItem(i.id)} className={cx('cursor-pointer hover:bg-raised [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line [&>td]:align-top', !i.active && 'opacity-55', selected.includes(i.id) && 'bg-brand-soft/60')}>
                                            <td onClick={(e) => e.stopPropagation()}>
                                                <input type="checkbox" checked={selected.includes(i.id)} aria-label={`Seleccionar ${i.name}`}
                                                       onChange={(e) => setSelected((s) => (e.target.checked ? [...s, i.id] : s.filter((x) => x !== i.id)))} />
                                            </td>
                                            <td className="sm:min-w-[240px]">
                                                <div className="font-semibold">{i.name}{!i.active && <span className="text-xs text-muted font-normal"> · inactivo</span>}</div>
                                                <div className="sm:hidden text-xs text-muted">{[i.category, i.price ? `${i.price} ${i.priceUnit ?? ''}` : 'A consultar'].filter(Boolean).join(' · ')}</div>
                                                {i.description && <div className="hidden sm:block text-xs text-muted line-clamp-1 max-w-md">{i.description}</div>}
                                                {i.tags.length > 0 && <div className="flex flex-wrap gap-1 mt-1.5">{i.tags.map((t) => <TagChip key={t.id} tag={t} />)}</div>}
                                            </td>
                                            <td className="text-muted whitespace-nowrap hidden sm:table-cell">{i.category || '—'}</td>
                                            <td className="whitespace-nowrap hidden sm:table-cell">{i.price ? <>{i.price} <span className="text-muted">{i.priceUnit}</span></> : <span className="text-muted">A consultar</span>}</td>
                                            <td className="text-muted hidden lg:table-cell">{i.availability || '—'}</td>
                                            <td className="text-muted tabular-nums hidden sm:table-cell">{i.files || '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination meta={items} only={ONLY_LIST} />
                    </Card>
                </div>
                </div>
            )}

            <ItemPanel item={editing} tags={tags} tree={tree} media={media} onClose={closeItem} />
            <TagsModal open={tagsOpen} onClose={() => setTagsOpen(false)} tags={tags} />
        </Page>
    );
}

/** Barra de acciones para los ítems seleccionados. */
function BulkBar({ ids, tags, tree, onDone }) {
    const [mode, setMode] = useState(null);
    const [value, setValue] = useState('');
    const [busy, setBusy] = useState(false);
    const run = (action, extra = {}) => {
        setBusy(true);
        router.post(route('catalog.bulk'), { ids, action, ...extra }, {
            preserveScroll: true, preserveState: true,
            onSuccess: () => { setMode(null); setValue(''); if (action === 'delete') onDone(); },
            onFinish: () => setBusy(false),
        });
    };

    return (
        <div className="sticky top-16 z-10 mb-3 panel shadow-pop px-3 py-2 flex flex-wrap items-center gap-2 text-sm">
            <span className="font-semibold mr-1">{ids.length} seleccionados</span>
            {mode === null && <>
                <Button variant="quiet" size="sm" onClick={() => setMode('tag')}><Icon name="tag" className="w-4 h-4" />Agregar etiqueta</Button>
                <Button variant="quiet" size="sm" onClick={() => setMode('untag')}>Quitar etiqueta</Button>
                <Button variant="quiet" size="sm" onClick={() => setMode('category')}>Mover a categoría</Button>
                <Button variant="quiet" size="sm" onClick={() => run('activate')} loading={busy}>Activar</Button>
                <Button variant="quiet" size="sm" onClick={() => run('deactivate')} loading={busy}>Desactivar</Button>
                <Button variant="ghost" size="sm" className="text-danger!" onClick={() => setMode('delete')}><Icon name="trash" className="w-4 h-4" />Eliminar</Button>
                <button type="button" onClick={onDone} className="ml-auto text-muted hover:text-ink text-xs">Quitar selección</button>
            </>}
            {(mode === 'tag' || mode === 'untag') && (
                <form className="flex flex-wrap items-center gap-2" onSubmit={(e) => { e.preventDefault(); if (value.trim()) run(mode, { tag: value.trim() }); }}>
                    <input list="bulk-tags" value={value} onChange={(e) => setValue(e.target.value)} placeholder={mode === 'tag' ? 'Etiqueta (nueva o existente)' : 'Etiqueta a quitar'} className="py-1.5!" autoFocus />
                    <datalist id="bulk-tags">{tags.map((t) => <option key={t.id} value={t.name} />)}</datalist>
                    <Button type="submit" size="sm" loading={busy}>{mode === 'tag' ? 'Agregar' : 'Quitar'}</Button>
                    <Button variant="ghost" size="sm" onClick={() => setMode(null)}>Cancelar</Button>
                </form>
            )}
            {mode === 'category' && (
                <form className="flex flex-wrap items-center gap-2" onSubmit={(e) => { e.preventDefault(); run('category', { category_id: value || null }); }}>
                    <select value={value} onChange={(e) => setValue(e.target.value)} className="py-1.5!" autoFocus aria-label="Mover a la categoría">
                        <option value="">Sin categoría</option>
                        <CategoryOptions tree={tree} />
                    </select>
                    <Button type="submit" size="sm" loading={busy}>Aplicar</Button>
                    <Button variant="ghost" size="sm" onClick={() => setMode(null)}>Cancelar</Button>
                </form>
            )}
            {mode === 'delete' && <>
                <span className="text-danger">Se eliminarán {ids.length} ítems con sus archivos. No se puede deshacer.</span>
                <Button variant="danger" size="sm" loading={busy} onClick={() => run('delete')}>Sí, eliminar</Button>
                <Button variant="ghost" size="sm" onClick={() => setMode(null)}>Cancelar</Button>
            </>}
        </div>
    );
}

/** Panel lateral para crear o editar un ítem sin salir de la lista. */
function ItemPanel({ item, tags, tree, media, onClose }) {
    if (!item) return null;
    return (
        <div className="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label={item.id ? 'Editar ítem' : 'Nuevo ítem'}>
            <div className="absolute inset-0 bg-ink/40" onClick={onClose} />
            <div className="modal-enter absolute inset-y-0 right-0 w-full max-w-2xl bg-surface border-l border-line shadow-pop flex flex-col">
                <ItemForm key={item.id ?? 'nuevo'} item={item} tags={tags} tree={tree} media={media} onClose={onClose} />
            </div>
        </div>
    );
}

function ItemForm({ item, tags, tree, media, onClose }) {
    const form = useForm({
        name: item.name, category_id: item.category_id ?? '', description: item.description, price: item.price, currency: item.currency,
        price_unit: item.price_unit, availability: item.availability, active: item.active, sort: item.sort,
        tags: item.tags, specs: item.specs.length ? item.specs : [{ k: '', v: '' }],
    });
    const [confirm, setConfirm] = useState(false);
    useEffect(() => {
        const onKey = (e) => e.key === 'Escape' && onClose();
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, []);

    const submit = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, preserveState: true };
        item.id ? form.put(route('catalog.update', item.id), opts) : form.post(route('catalog.store') + window.location.search, opts);
    };
    const setSpec = (i, key, v) => form.setData('specs', form.data.specs.map((s, j) => (j === i ? { ...s, [key]: v } : s)));

    return (
        <>
            <div className="flex items-center gap-3 px-5 h-16 border-b border-line shrink-0">
                <h2 className="font-bold text-lg flex-1 truncate">{item.id ? item.name : 'Nuevo ítem'}</h2>
                <button type="button" onClick={onClose} className="text-muted hover:text-ink p-1" aria-label="Cerrar"><Icon name="x" /></button>
            </div>
            <div className="flex-1 overflow-y-auto scroll-thin">
                <form id="item-form" onSubmit={submit} className="p-5 space-y-4">
                    <div className="grid sm:grid-cols-2 gap-4">
                        <Input form={form} name="name" label="Nombre" required placeholder="Ej. Excavadora CAT 320 / Tour Machu Picchu" />
                        <Input form={form} name="category_id" as="select" label="Categoría" hint={tree.length ? null : 'Crea categorías en el panel de la izquierda.'}>
                            <option value="">Sin categoría</option>
                            <CategoryOptions tree={tree} />
                        </Input>
                    </div>
                    <Field label="Etiquetas" hint="Para filtrar rápido y para que el bot encuentre el ítem (ej. 20 toneladas, con operador, oferta)." error={form.errors.tags}>
                        {(id) => <TagInput id={id} value={form.data.tags} onChange={(v) => form.setData('tags', v)} suggestions={tags} />}
                    </Field>
                    <Input form={form} name="description" as="textarea" rows={3} label="Descripción" placeholder="Lo que el bot debe saber para recomendarlo" />
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                        <Input form={form} name="price" type="number" step="0.01" min="0" label="Precio" placeholder="Vacío = a consultar" />
                        <Input form={form} name="currency" as="select" label="Moneda">
                            <option value="PEN">S/ (PEN)</option>
                            <option value="USD">US$ (USD)</option>
                        </Input>
                        <Input form={form} name="price_unit" list="units" label="Unidad" placeholder="por día" />
                        <Input form={form} name="availability" list="avail" label="Disponibilidad" />
                        <datalist id="units">{['por día', 'por hora', 'por semana', 'por mes', 'por persona', 'por grupo', 'por unidad'].map((u) => <option key={u} value={u} />)}</datalist>
                        <datalist id="avail">{['Disponible', 'A consultar', 'Agotado', 'Bajo pedido'].map((u) => <option key={u} value={u} />)}</datalist>
                    </div>

                    <div>
                        <div className="label">Características</div>
                        <p className="text-xs text-muted mb-2">El bot solo las lee cuando el cliente se interesa en este ítem: capacidad, duración, qué incluye, garantía…</p>
                        <div className="space-y-2">
                            {form.data.specs.map((s, i) => (
                                <div key={i} className="flex gap-2">
                                    <input value={s.k} onChange={(e) => setSpec(i, 'k', e.target.value)} placeholder="Ej. Incluye operador" className="w-1/3" aria-label="Característica" />
                                    <input value={s.v} onChange={(e) => setSpec(i, 'v', e.target.value)} placeholder="Ej. Sí" className="flex-1" aria-label="Valor" />
                                    <Button variant="ghost" size="icon" onClick={() => form.setData('specs', form.data.specs.filter((_, j) => j !== i))} aria-label="Quitar característica"><Icon name="x" className="w-4 h-4" /></Button>
                                </div>
                            ))}
                        </div>
                        <button type="button" onClick={() => form.setData('specs', [...form.data.specs, { k: '', v: '' }])} className="link text-sm mt-2">Agregar característica</button>
                    </div>

                    <div className="flex flex-wrap items-center gap-6">
                        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Activo (el bot lo ofrece)</label>
                        <label className="flex items-center gap-2 text-sm">Orden <input type="number" value={form.data.sort} onChange={(e) => form.setData('sort', e.target.value)} className="w-20 py-1!" /></label>
                    </div>
                </form>

                <div className="px-5 pb-6">
                    <div className="border-t border-line pt-5">
                        {item.id ? (
                            <CatalogFiles files={item.files} uploadUrl={route('catalog.files.store', item.id)} tags={tags} media={media} only={['editing', 'items', 'tags']}
                                          title="Archivos de este ítem" hint="Fichas técnicas, fotos, itinerarios o cotizaciones modelo. El bot los envía por WhatsApp cuando el cliente los pide." />
                        ) : (
                            <p className="text-xs text-muted">Después de guardar podrás adjuntar fichas técnicas, fotos o itinerarios a este ítem.</p>
                        )}
                    </div>
                </div>
            </div>
            <div className="px-5 py-3 border-t border-line bg-raised flex items-center gap-2 shrink-0">
                {item.id && (confirm ? (
                    <span className="flex items-center gap-2 text-sm">
                        <span className="text-danger">¿Eliminar con sus archivos?</span>
                        <Button variant="danger" size="sm" onClick={() => router.delete(route('catalog.destroy', item.id), { preserveScroll: true, onSuccess: onClose })}>Eliminar</Button>
                        <Button variant="ghost" size="sm" onClick={() => setConfirm(false)}>No</Button>
                    </span>
                ) : <Button variant="ghost" size="sm" className="text-danger!" onClick={() => setConfirm(true)}><Icon name="trash" className="w-4 h-4" />Eliminar</Button>)}
                <span className="flex-1" />
                <Button variant="quiet" onClick={onClose}>Cerrar</Button>
                <Button type="submit" form="item-form" loading={form.processing}>{item.id ? 'Guardar cambios' : 'Crear ítem'}</Button>
            </div>
        </>
    );
}

/** Crear, renombrar, colorear y eliminar etiquetas. */
function TagsModal({ open, onClose, tags }) {
    const form = useForm({ name: '', color: 'green' });
    return (
        <Modal open={open} onClose={onClose} title="Etiquetas" size="md">
            <form className="flex gap-2 mb-4" onSubmit={(e) => { e.preventDefault(); form.post(route('tags.store'), { preserveScroll: true, preserveState: true, only: ['tags'], onSuccess: () => form.reset('name') }); }}>
                <input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Nueva etiqueta" className="flex-1" maxLength={40} required aria-label="Nombre de la etiqueta" />
                <ColorPicker value={form.data.color} onChange={(c) => form.setData('color', c)} />
                <Button type="submit" loading={form.processing}>Crear</Button>
            </form>
            {form.errors.name && <p className="text-xs text-danger -mt-2 mb-3">{form.errors.name}</p>}
            {tags.length === 0 ? <p className="text-sm text-muted">Aún no hay etiquetas. También se crean al escribirlas en un ítem.</p> : (
                <ul className="divide-y divide-line border border-line rounded-control">
                    {tags.map((t) => <TagRow key={t.id} tag={t} />)}
                </ul>
            )}
        </Modal>
    );
}

function TagRow({ tag }) {
    const [name, setName] = useState(tag.name);
    const [confirm, setConfirm] = useState(false);
    const save = (patch) => router.put(route('tags.update', tag.id), { name, color: tag.color, ...patch }, { preserveScroll: true, preserveState: true, only: ['tags', 'items'] });
    return (
        <li className="flex items-center gap-2 px-3 py-2">
            <ColorPicker value={tag.color} onChange={(c) => save({ color: c })} />
            <input value={name} onChange={(e) => setName(e.target.value)} onBlur={() => name.trim() && name !== tag.name && save({})} onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()} className="flex-1 py-1!" aria-label="Nombre" />
            <span className="text-xs text-muted tabular-nums w-16 text-right">{tag.count} ítems</span>
            {confirm ? (
                <span className="flex items-center gap-1 text-xs">
                    <button type="button" className="font-semibold text-danger" onClick={() => router.delete(route('tags.destroy', tag.id), { preserveScroll: true, preserveState: true, only: ['tags', 'items'] })}>Eliminar</button>
                    <button type="button" className="text-muted" onClick={() => setConfirm(false)}>No</button>
                </span>
            ) : <Button variant="ghost" size="icon" onClick={() => setConfirm(true)} aria-label={`Eliminar ${tag.name}`} className="hover:text-danger"><Icon name="trash" className="w-4 h-4" /></Button>}
        </li>
    );
}

function ColorPicker({ value, onChange }) {
    const [open, setOpen] = useState(false);
    return (
        <div className="relative">
            <button type="button" onClick={() => setOpen(!open)} className={cx('w-8 h-8 rounded-full border-2 border-surface ring-1 ring-line', TAG_COLORS[value])} aria-label="Color" />
            {open && (
                <div className="absolute z-10 mt-1 p-2 bg-surface border border-line rounded-control shadow-pop grid grid-cols-4 gap-1.5 w-max">
                    {Object.keys(TAG_COLORS).map((c) => (
                        <button key={c} type="button" onClick={() => { onChange(c); setOpen(false); }} className={cx('w-7 h-7 rounded-full', TAG_COLORS[c], c === value && 'ring-2 ring-brand')} aria-label={c} />
                    ))}
                </div>
            )}
        </div>
    );
}

/** Ruta de la categoría elegida: Maquinaria › Excavadoras › De orugas */
function Breadcrumb({ tree, id, onSelect }) {
    const flat = flatten(tree);
    const chain = [];
    let cur = flat.find((c) => c.id === id);
    while (cur) { chain.unshift(cur); cur = flat.find((c) => c.id === cur.parent_id); }
    if (!chain.length) return null;
    return (
        <nav className="flex flex-wrap items-center gap-1 text-sm mb-3" aria-label="Ruta de la categoría">
            <button type="button" className="text-muted hover:text-ink" onClick={() => onSelect(null)}>Catálogo</button>
            {chain.map((c, i) => (
                <span key={c.id} className="flex items-center gap-1">
                    <Icon name="chevron" className="w-3.5 h-3.5 text-muted" />
                    {i === chain.length - 1 ? <span className="font-semibold">{c.name}</span> : <button type="button" className="text-muted hover:text-ink" onClick={() => onSelect(c.id)}>{c.name}</button>}
                </span>
            ))}
            {chain.at(-1)?.description && <span className="w-full text-xs text-muted mt-0.5">{chain.at(-1).description}</span>}
        </nav>
    );
}
