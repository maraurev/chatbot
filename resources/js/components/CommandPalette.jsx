import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import Icon from './Icon';
import { cx } from './ui';
import { route } from '../lib/route';
import { setTheme } from '../lib/theme';

/** Búsqueda rápida con Ctrl + K: ir a una pantalla o encontrar un lead, chat o ítem. */
export default function CommandPalette({ nav }) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [remote, setRemote] = useState([]);
    const [loading, setLoading] = useState(false);
    const [active, setActive] = useState(0);
    const inputRef = useRef(null);

    useEffect(() => {
        const onKey = (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setOpen((o) => !o); }
        };
        const onOpen = () => setOpen(true);
        window.addEventListener('keydown', onKey);
        window.addEventListener('palette:open', onOpen);
        return () => { window.removeEventListener('keydown', onKey); window.removeEventListener('palette:open', onOpen); };
    }, []);
    useEffect(() => { if (open) { setQ(''); setRemote([]); setActive(0); setTimeout(() => inputRef.current?.focus(), 10); } }, [open]);

    useEffect(() => {
        if (q.trim().length < 2) { setRemote([]); return; }
        const ctrl = new AbortController();
        setLoading(true);
        const t = setTimeout(() => {
            fetch(route('search', { q }), { headers: { Accept: 'application/json' }, signal: ctrl.signal })
                .then((r) => r.json()).then((d) => setRemote(d.results ?? [])).catch(() => {}).finally(() => setLoading(false));
        }, 200);
        return () => { clearTimeout(t); ctrl.abort(); };
    }, [q]);

    const items = useMemo(() => {
        const t = q.trim().toLowerCase();
        const pages = nav.filter(([, label]) => !t || label.toLowerCase().includes(t))
            .map(([name, label, icon]) => ({ group: 'Ir a', title: label, icon, run: () => router.visit(route(name)) }));
        const actions = [
            auth.modules.includes('catalog') && { title: 'Nuevo ítem del catálogo', icon: 'plus', run: () => router.visit(route('catalog.index', { editar: 'nuevo' })) },
            auth.modules.includes('leads') && { title: 'Ver la bolsa de leads', icon: 'leads', run: () => router.visit(route('leads.index', { perfil: 'todos', vista: 'bolsa' })) },
            { title: 'Tema claro', icon: 'sun', run: () => { setTheme('light'); window.dispatchEvent(new Event('theme:change')); } },
            { title: 'Tema oscuro', icon: 'moon', run: () => { setTheme('dark'); window.dispatchEvent(new Event('theme:change')); } },
        ].filter(Boolean).filter((a) => !t || a.title.toLowerCase().includes(t)).map((a) => ({ ...a, group: 'Acciones' }));
        const found = remote.map((r) => ({ group: 'Resultados', title: r.title, subtitle: r.subtitle, tag: r.type, icon: r.type === 'Chat' ? 'chats' : r.type === 'Lead' ? 'leads' : 'box', run: () => router.visit(r.url) }));
        return [...found, ...pages, ...actions];
    }, [q, remote, nav]);

    useEffect(() => setActive(0), [items.length]);
    if (!open) return null;

    const run = (item) => { setOpen(false); item?.run(); };
    const onKey = (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive((a) => Math.min(a + 1, items.length - 1)); }
        if (e.key === 'ArrowUp') { e.preventDefault(); setActive((a) => Math.max(a - 1, 0)); }
        if (e.key === 'Enter') { e.preventDefault(); run(items[active]); }
        if (e.key === 'Escape') setOpen(false);
    };
    let lastGroup = null;

    return (
        <div className="fixed inset-0 z-[70] flex items-start justify-center p-4 pt-[12vh]" role="dialog" aria-modal="true" aria-label="Búsqueda rápida">
            <div className="absolute inset-0 bg-ink/40" onClick={() => setOpen(false)} />
            <div className="modal-enter relative w-full max-w-xl bg-surface border border-line rounded-panel shadow-pop overflow-hidden">
                <div className="flex items-center gap-3 px-4 border-b border-line">
                    <Icon name="search" className="w-5 h-5 text-muted shrink-0" />
                    <input ref={inputRef} value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={onKey}
                           placeholder="Busca un cliente, teléfono, producto o pantalla"
                           className="flex-1 border-0! ring-0! focus:ring-0! focus:border-0! shadow-none! px-0! py-4! bg-transparent! text-base!" aria-label="Buscar" />
                    {loading && <span className="w-4 h-4 rounded-full border-2 border-muted border-r-transparent animate-spin" />}
                    <kbd className="hidden sm:inline text-[11px] text-muted border border-line rounded px-1.5 py-0.5">Esc</kbd>
                </div>
                <ul className="max-h-[55vh] overflow-y-auto scroll-thin py-2" role="listbox">
                    {items.length === 0 && <li className="px-4 py-8 text-center text-sm text-muted">{q.trim().length < 2 ? 'Escribe para buscar' : 'Sin resultados'}</li>}
                    {items.map((it, i) => {
                        const header = it.group !== lastGroup ? it.group : null;
                        lastGroup = it.group;
                        return (
                            <li key={i}>
                                {header && <div className="px-4 pt-2 pb-1 text-xs font-medium text-muted">{header}</div>}
                                <button type="button" role="option" aria-selected={i === active} onMouseMove={() => setActive(i)} onClick={() => run(it)}
                                        className={cx('w-full text-left flex items-center gap-3 px-4 py-2.5', i === active && 'bg-brand-soft')}>
                                    <Icon name={it.icon} className={cx('w-[18px] h-[18px] shrink-0', i === active ? 'text-brand' : 'text-muted')} />
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-medium truncate">{it.title}</span>
                                        {it.subtitle && <span className="block text-xs text-muted truncate">{it.subtitle}</span>}
                                    </span>
                                    {it.tag && <span className="text-[11px] text-muted border border-line rounded-full px-2 py-0.5">{it.tag}</span>}
                                </button>
                            </li>
                        );
                    })}
                </ul>
                <div className="px-4 py-2 border-t border-line bg-raised text-[11px] text-muted flex gap-4">
                    <span><kbd className="font-sans">↑ ↓</kbd> moverse</span><span><kbd className="font-sans">Enter</kbd> abrir</span><span className="ml-auto">Ctrl + K para abrir o cerrar</span>
                </div>
            </div>
        </div>
    );
}
