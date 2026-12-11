import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from './Icon';
import { Button, cx, Input, Modal } from './ui';
import { route } from '../lib/route';

/** Árbol plano para selects: [{id, name, depth, path: "A > B"}] */
export function flatten(tree, depth = 0, prefix = '') {
    return tree.flatMap((n) => {
        const path = prefix ? `${prefix} > ${n.name}` : n.name;
        return [{ id: n.id, name: n.name, depth, path, count: n.count, parent_id: n.parent_id, description: n.description }, ...flatten(n.children, depth + 1, path)];
    });
}

/** <option> con sangría según el nivel. */
export function CategoryOptions({ tree, exclude }) {
    return flatten(tree).filter((c) => !exclude || !exclude(c)).map((c) => (
        <option key={c.id} value={c.id}>{'   '.repeat(c.depth)}{c.depth ? '└ ' : ''}{c.name}</option>
    ));
}

const ancestorsOf = (flat, id) => {
    const out = [];
    let cur = flat.find((c) => c.id === id);
    while (cur?.parent_id) { out.push(cur.parent_id); cur = flat.find((c) => c.id === cur.parent_id); }
    return out;
};

/**
 * Árbol de categorías del catálogo.
 * - selected / onSelect: filtra la lista por esa rama
 * - manage: muestra crear subcategoría, editar y eliminar
 */
export default function CategoryTree({ tree, selected, onSelect, total, uncategorized, manage = true }) {
    const flat = flatten(tree);
    const [open, setOpen] = useState(() => {
        try { return new Set(JSON.parse(localStorage.getItem('catTreeOpen') || '[]')); } catch { return new Set(); }
    });
    const [editing, setEditing] = useState(null); // {id?, name, parent_id, description}
    const [deleting, setDeleting] = useState(null);

    // La rama de la categoría elegida siempre queda abierta
    useEffect(() => {
        if (!selected || selected === 'sin') return;
        const need = ancestorsOf(flat, Number(selected));
        if (need.some((id) => !open.has(id))) setOpen((o) => new Set([...o, ...need]));
    }, [selected, tree]);
    useEffect(() => { try { localStorage.setItem('catTreeOpen', JSON.stringify([...open])); } catch {} }, [open]);

    const toggle = (id) => setOpen((o) => { const n = new Set(o); n.has(id) ? n.delete(id) : n.add(id); return n; });
    const sel = selected ? (selected === 'sin' ? 'sin' : Number(selected)) : null;

    const Row = ({ node, depth }) => {
        const hasKids = node.children.length > 0;
        const isOpen = open.has(node.id);
        const on = sel === node.id;
        return (
            <li>
                <div className={cx('group flex items-center gap-1 rounded-control pr-1 text-sm', on ? 'bg-brand-soft text-brand font-semibold' : 'hover:bg-raised')} style={{ paddingLeft: depth * 14 }}>
                    <button type="button" onClick={() => hasKids && toggle(node.id)} className={cx('w-6 h-7 grid place-items-center shrink-0 text-muted', !hasKids && 'invisible')}
                            aria-label={isOpen ? `Cerrar ${node.name}` : `Abrir ${node.name}`} aria-expanded={hasKids ? isOpen : undefined}>
                        <Icon name="chevron" className={cx('w-3.5 h-3.5 transition-transform', isOpen && 'rotate-90')} />
                    </button>
                    <button type="button" onClick={() => onSelect(on ? null : node.id)} className="flex-1 min-w-0 text-left py-1.5 truncate" title={node.description || node.name}>
                        {node.name}
                    </button>
                    <span className={cx('text-xs tabular-nums', on ? 'text-brand' : 'text-muted', manage && 'group-hover:hidden group-focus-within:hidden')}>{node.count}</span>
                    {manage && (
                        <span className="hidden group-hover:flex group-focus-within:flex items-center">
                            <button type="button" className="p-1 text-muted hover:text-ink" title="Nueva subcategoría" aria-label={`Nueva subcategoría en ${node.name}`}
                                    onClick={() => { setEditing({ name: '', parent_id: node.id, description: '' }); setOpen((o) => new Set([...o, node.id])); }}><Icon name="plus" className="w-3.5 h-3.5" /></button>
                            <button type="button" className="p-1 text-muted hover:text-ink" title="Editar o mover" aria-label={`Editar ${node.name}`}
                                    onClick={() => setEditing({ id: node.id, name: node.name, parent_id: node.parent_id ?? '', description: node.description ?? '' })}><Icon name="edit" className="w-3.5 h-3.5" /></button>
                            <button type="button" className="p-1 text-muted hover:text-danger" title="Eliminar" aria-label={`Eliminar ${node.name}`}
                                    onClick={() => setDeleting(node)}><Icon name="trash" className="w-3.5 h-3.5" /></button>
                        </span>
                    )}
                </div>
                {hasKids && isOpen && <ul>{node.children.map((c) => <Row key={c.id} node={c} depth={depth + 1} />)}</ul>}
            </li>
        );
    };

    return (
        <div>
            <div className="flex items-center gap-2 mb-2">
                <span className="font-semibold text-sm flex-1">Categorías</span>
                {manage && <Button variant="ghost" size="sm" onClick={() => setEditing({ name: '', parent_id: '', description: '' })}><Icon name="plus" className="w-4 h-4" />Nueva</Button>}
            </div>
            <ul className="space-y-0.5">
                <li>
                    <button type="button" onClick={() => onSelect(null)} className={cx('w-full flex items-center gap-2 rounded-control px-2 py-1.5 text-sm', sel === null ? 'bg-brand-soft text-brand font-semibold' : 'hover:bg-raised')}>
                        <span className="flex-1 text-left">Todo el catálogo</span><span className="text-xs tabular-nums">{total}</span>
                    </button>
                </li>
                {tree.map((n) => <Row key={n.id} node={n} depth={0} />)}
                {uncategorized > 0 && (
                    <li>
                        <button type="button" onClick={() => onSelect(sel === 'sin' ? null : 'sin')} className={cx('w-full flex items-center gap-2 rounded-control px-2 py-1.5 text-sm italic', sel === 'sin' ? 'bg-brand-soft text-brand font-semibold' : 'text-muted hover:bg-raised')}>
                            <span className="flex-1 text-left">Sin categoría</span><span className="text-xs tabular-nums not-italic">{uncategorized}</span>
                        </button>
                    </li>
                )}
            </ul>
            {tree.length === 0 && manage && <p className="text-xs text-muted mt-3">Organiza tu catálogo en categorías y subcategorías (por ejemplo Maquinaria → Excavadoras → De orugas). El bot las recorre nivel por nivel.</p>}

            {editing && <CategoryModal category={editing} tree={tree} onClose={() => setEditing(null)}
                                       onSaved={(parentId) => parentId && setOpen((o) => new Set([...o, Number(parentId), ...ancestorsOf(flat, Number(parentId))]))} />}
            <Modal open={!!deleting} onClose={() => setDeleting(null)} title="Eliminar categoría" size="sm"
                   footer={<><Button variant="quiet" onClick={() => setDeleting(null)}>Cancelar</Button>
                       <Button variant="danger" onClick={() => router.delete(route('categories.destroy', deleting.id), { preserveScroll: true, preserveState: true, onSuccess: () => { setDeleting(null); if (sel === deleting.id) onSelect(null); } })}>Eliminar</Button></>}>
                <p className="text-sm">¿Eliminar <strong>{deleting?.name}</strong>? No se borra ningún ítem: sus subcategorías y sus {deleting?.count} ítems pasan a la categoría de arriba{deleting?.parent_id ? '' : ' (quedan sin categoría o como categorías principales)'}.</p>
            </Modal>
        </div>
    );
}

function CategoryModal({ category, tree, onClose, onSaved }) {
    const form = useForm({ name: category.name, parent_id: category.parent_id ?? '', description: category.description ?? '' });
    const flat = flatten(tree);
    const self = flat.find((c) => c.id === category.id);
    // No se puede mover dentro de sí misma ni de sus subcategorías
    const exclude = (c) => category.id && (c.id === category.id || (self && c.path.startsWith(self.path + ' > ')));
    const submit = (e) => {
        e.preventDefault();
        const data = { ...form.data, parent_id: form.data.parent_id || null };
        // Al guardar, se abre la categoría de arriba para que se vea dónde quedó
        const opts = { preserveScroll: true, preserveState: true, onSuccess: () => { onSaved?.(data.parent_id); onClose(); } };
        form.transform(() => data);
        category.id ? form.put(route('categories.update', category.id), opts) : form.post(route('categories.store'), opts);
    };
    return (
        <Modal open onClose={onClose} title={category.id ? 'Editar categoría' : 'Nueva categoría'} size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button type="submit" form="cat-form" loading={form.processing}>Guardar</Button></>}>
            <form id="cat-form" onSubmit={submit} className="space-y-4">
                <Input form={form} name="name" label="Nombre" required maxLength={120} placeholder="Ej. Excavadoras" />
                <Input form={form} name="parent_id" as="select" label="Dentro de" hint="Déjalo en «Categoría principal» para el primer nivel.">
                    <option value="">Categoría principal</option>
                    <CategoryOptions tree={tree} exclude={exclude} />
                </Input>
                <Input form={form} name="description" as="textarea" rows={2} maxLength={300} label="Descripción para el bot (opcional)"
                       placeholder="Ej. Para movimiento de tierras en obras medianas y grandes" hint="El bot la lee al abrir esta categoría; ayuda a elegir la rama correcta." />
            </form>
        </Modal>
    );
}
