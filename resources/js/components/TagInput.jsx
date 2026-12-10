import { useMemo, useRef, useState } from 'react';
import Icon from './Icon';
import { cx, TAG_COLORS } from './ui';

/** Etiquetas como chips: escribe y Enter (o coma) para agregar; sugiere las que ya existen. */
export default function TagInput({ value, onChange, suggestions = [], placeholder = 'Agregar etiqueta', id }) {
    const [text, setText] = useState('');
    const [open, setOpen] = useState(false);
    const inputRef = useRef(null);
    const lower = value.map((v) => v.toLowerCase());
    const colorOf = (name) => suggestions.find((s) => s.name.toLowerCase() === name.toLowerCase())?.color ?? 'slate';

    const matches = useMemo(() => {
        const t = text.trim().toLowerCase();
        return suggestions.filter((s) => !lower.includes(s.name.toLowerCase()) && (!t || s.name.toLowerCase().includes(t))).slice(0, 8);
    }, [text, suggestions, value]);

    const add = (name) => {
        const n = name.trim().replace(/,$/, '').slice(0, 40);
        if (n && !lower.includes(n.toLowerCase())) onChange([...value, n]);
        setText('');
    };

    return (
        <div className="relative">
            <div className="flex flex-wrap items-center gap-1.5 bg-surface border border-line rounded-control px-2 py-1.5 focus-within:border-brand focus-within:ring-2 focus-within:ring-brand/20" onClick={() => inputRef.current?.focus()}>
                {value.map((t) => (
                    <span key={t} className={cx('inline-flex items-center gap-1 rounded-full pl-2 pr-1 py-0.5 text-xs font-medium', TAG_COLORS[colorOf(t)])}>
                        {t}
                        <button type="button" onClick={() => onChange(value.filter((v) => v !== t))} className="opacity-60 hover:opacity-100" aria-label={`Quitar ${t}`}><Icon name="x" className="w-3 h-3" /></button>
                    </span>
                ))}
                <input ref={inputRef} id={id} value={text} placeholder={value.length ? '' : placeholder}
                       onChange={(e) => { const v = e.target.value; if (v.endsWith(',')) add(v); else { setText(v); setOpen(true); } }}
                       onFocus={() => setOpen(true)} onBlur={() => setTimeout(() => setOpen(false), 150)}
                       onKeyDown={(e) => {
                           if (e.key === 'Enter') { e.preventDefault(); if (text.trim()) add(text); }
                           if (e.key === 'Backspace' && !text && value.length) onChange(value.slice(0, -1));
                       }}
                       className="flex-1 min-w-[120px] border-0! ring-0! p-1! bg-transparent!" />
            </div>
            {open && (matches.length > 0 || text.trim()) && (
                <div className="absolute z-10 mt-1 w-full bg-surface border border-line rounded-control shadow-pop py-1 max-h-56 overflow-y-auto scroll-thin">
                    {matches.map((s) => (
                        <button key={s.id} type="button" onMouseDown={(e) => { e.preventDefault(); add(s.name); }} className="w-full text-left px-3 py-1.5 text-sm hover:bg-raised flex items-center gap-2">
                            <span className={cx('w-2.5 h-2.5 rounded-full', TAG_COLORS[s.color])} />{s.name}
                            {s.count !== undefined && <span className="ml-auto text-xs text-muted tabular-nums">{s.count}</span>}
                        </button>
                    ))}
                    {text.trim() && !suggestions.some((s) => s.name.toLowerCase() === text.trim().toLowerCase()) && (
                        <button type="button" onMouseDown={(e) => { e.preventDefault(); add(text); }} className="w-full text-left px-3 py-1.5 text-sm hover:bg-raised text-brand font-medium">
                            Crear «{text.trim()}»
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
