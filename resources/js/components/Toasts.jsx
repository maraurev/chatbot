import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from './Icon';

/** Avisos de éxito o error que manda Laravel con ->with('ok') / ->with('error'). */
export default function Toasts() {
    const { flash } = usePage().props;
    const [items, setItems] = useState([]);

    useEffect(() => {
        if (!flash?.id) return;
        const add = [];
        if (flash.ok) add.push({ id: flash.id + 'ok', tone: 'ok', text: flash.ok });
        if (flash.error) add.push({ id: flash.id + 'err', tone: 'error', text: flash.error });
        setItems((cur) => [...cur.filter((c) => !add.some((a) => a.id === c.id)), ...add]);
        const t = setTimeout(() => setItems((cur) => cur.filter((c) => !add.some((a) => a.id === c.id))), 5000);
        return () => clearTimeout(t);
    }, [flash?.id]);

    useEffect(() => {
        const onToast = (e) => {
            const item = { id: Math.random().toString(36), ...e.detail };
            setItems((cur) => [...cur, item]);
            setTimeout(() => setItems((cur) => cur.filter((c) => c.id !== item.id)), 5000);
        };
        window.addEventListener('toast', onToast);
        return () => window.removeEventListener('toast', onToast);
    }, []);

    return (
        <div className="fixed z-[60] bottom-20 lg:bottom-auto lg:top-4 right-4 left-4 sm:left-auto sm:w-96 space-y-2 pointer-events-none" aria-live="polite">
            {items.map((t) => (
                <div key={t.id} className={`toast-enter pointer-events-auto flex items-start gap-3 rounded-panel border px-4 py-3 text-sm shadow-pop ${t.tone === 'error' ? 'bg-danger-soft border-danger/30 text-danger' : 'bg-surface border-line'}`}>
                    <Icon name={t.tone === 'error' ? 'alert' : 'check'} className={`w-5 h-5 shrink-0 ${t.tone === 'error' ? '' : 'text-brand'}`} />
                    <div className="flex-1">{t.text}</div>
                    <button type="button" onClick={() => setItems((cur) => cur.filter((c) => c.id !== t.id))} className="opacity-60 hover:opacity-100" aria-label="Cerrar"><Icon name="x" className="w-4 h-4" /></button>
                </div>
            ))}
        </div>
    );
}

export const toast = (text, tone = 'ok') => window.dispatchEvent(new CustomEvent('toast', { detail: { text, tone } }));
