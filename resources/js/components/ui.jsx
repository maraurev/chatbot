import { Link } from '@inertiajs/react';
import { useEffect, useId, useRef } from 'react';
import Icon from './Icon';

export const cx = (...c) => c.filter(Boolean).join(' ');

const BTN = {
    base: 'inline-flex items-center justify-center gap-2 rounded-control font-semibold transition-colors disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap',
    primary: 'bg-brand text-brand-ink hover:bg-brand/90',
    quiet: 'bg-surface text-ink border border-line hover:bg-raised',
    dark: 'bg-ink text-canvas hover:bg-ink/90',
    pool: 'bg-pool text-white hover:bg-pool/90 dark:text-[rgb(30_20_0)]',
    danger: 'bg-danger text-white hover:bg-danger/90 dark:text-[rgb(40_8_4)]',
    ghost: 'text-muted hover:text-ink hover:bg-raised',
    md: 'px-4 py-2 text-sm',
    sm: 'px-3 py-1.5 text-xs',
    icon: 'p-2',
};

/** Botón. Con href se vuelve un enlace de Inertia (navega sin recargar). */
export function Button({ variant = 'primary', size = 'md', href, className, children, loading, ...props }) {
    const cls = cx(BTN.base, BTN[variant], BTN[size], className);
    if (href) return <Link href={href} className={cls} {...props}>{children}</Link>;
    return (
        <button type="button" className={cls} disabled={loading || props.disabled} {...props}>
            {loading && <span className="w-3.5 h-3.5 rounded-full border-2 border-current border-r-transparent animate-spin" aria-hidden="true" />}
            {children}
        </button>
    );
}

export function Card({ className, children, ...props }) {
    return <div className={cx('panel', className)} {...props}>{children}</div>;
}

export function Chip({ tone = 'quiet', className, children, ...props }) {
    const tones = {
        quiet: 'bg-raised text-muted border border-line',
        brand: 'bg-brand-soft text-brand',
        pool: 'bg-pool-soft text-pool',
        danger: 'bg-danger-soft text-danger',
    };
    return <span className={cx('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap', tones[tone] ?? tone, className)} {...props}>{children}</span>;
}

/** Etiqueta del catálogo con su color. */
export const TAG_COLORS = {
    slate: 'bg-raised text-muted border border-line',
    green: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    blue: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    red: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
    violet: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-300',
    pink: 'bg-pink-100 text-pink-800 dark:bg-pink-950 dark:text-pink-300',
    teal: 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300',
};
export function TagChip({ tag, active, onClick, className }) {
    const cls = cx('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap', TAG_COLORS[tag.color] ?? TAG_COLORS.slate,
        onClick && 'transition-shadow', active && 'ring-2 ring-brand ring-offset-1 ring-offset-surface', className);
    return onClick
        ? <button type="button" onClick={onClick} aria-pressed={!!active} className={cls}>{tag.name}{tag.count !== undefined && <span className="opacity-60 tabular-nums">{tag.count}</span>}</button>
        : <span className={cls}>{tag.name}</span>;
}

/** Campo con etiqueta, ayuda y error. El hijo es el control (input, select...). */
export function Field({ label, hint, error, className, children, required }) {
    const id = useId();
    const child = typeof children === 'function' ? children(id) : children;
    return (
        <div className={className}>
            {label && <label htmlFor={id} className="label">{label}{required && <span className="text-danger"> *</span>}</label>}
            {typeof children === 'function' ? child : <div>{child}</div>}
            {error ? <p className="text-xs text-danger mt-1" role="alert">{error}</p> : hint && <p className="hint">{hint}</p>}
        </div>
    );
}

/** Input enlazado a un useForm de Inertia: <Input form={form} name="email" label="Correo" /> */
export function Input({ form, name, label, hint, className, inputClassName, required, as = 'input', children, ...props }) {
    const Tag = as;
    const value = form.data[name] ?? '';
    const onChange = (e) => form.setData(name, props.type === 'checkbox' ? e.target.checked : e.target.value);
    return (
        <Field label={label} hint={hint} error={form.errors[name]} className={className} required={required}>
            {(id) => (
                <Tag id={id} name={name} value={props.type === 'checkbox' ? undefined : value} checked={props.type === 'checkbox' ? !!value : undefined}
                     onChange={onChange} required={required} aria-invalid={!!form.errors[name]}
                     className={cx(props.type === 'checkbox' ? '' : 'w-full', form.errors[name] && 'border-danger!', inputClassName)} {...props}>
                    {children}
                </Tag>
            )}
        </Field>
    );
}

export function Toggle({ checked, onChange, label, hint, disabled }) {
    return (
        <label className={cx('flex items-start gap-3', disabled ? 'opacity-60' : 'cursor-pointer')}>
            <span className="relative mt-0.5 shrink-0">
                <input type="checkbox" className="peer sr-only" checked={!!checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
                <span className="block w-9 h-5 rounded-full bg-line peer-checked:bg-brand transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-brand/40" />
                <span className="absolute top-0.5 left-0.5 w-4 h-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4" />
            </span>
            {(label || hint) && (
                <span className="text-sm">
                    <span className="font-medium">{label}</span>
                    {hint && <span className="block text-xs text-muted mt-0.5">{hint}</span>}
                </span>
            )}
        </label>
    );
}

export function Modal({ open, onClose, title, children, footer, size = 'md' }) {
    const ref = useRef(null);
    useEffect(() => {
        if (!open) return;
        const onKey = (e) => e.key === 'Escape' && onClose?.();
        document.addEventListener('keydown', onKey);
        ref.current?.querySelector('input,select,textarea,button')?.focus();
        return () => document.removeEventListener('keydown', onKey);
    }, [open]);
    if (!open) return null;
    const widths = { sm: 'max-w-md', md: 'max-w-lg', lg: 'max-w-2xl', xl: 'max-w-4xl' };
    return (
        <div className="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-label={title}>
            <div className="absolute inset-0 bg-ink/40" onClick={onClose} />
            <div ref={ref} className={cx('modal-enter relative w-full bg-surface border border-line rounded-t-panel sm:rounded-panel shadow-pop max-h-[92dvh] flex flex-col', widths[size])}>
                <div className="flex items-center gap-3 px-5 pt-4 pb-3 border-b border-line">
                    <h2 className="font-bold flex-1">{title}</h2>
                    <button type="button" onClick={onClose} className="text-muted hover:text-ink p-1 -mr-1" aria-label="Cerrar"><Icon name="x" /></button>
                </div>
                <div className="px-5 py-4 overflow-y-auto scroll-thin">{children}</div>
                {footer && <div className="px-5 py-3 border-t border-line flex justify-end gap-2 bg-raised rounded-b-panel">{footer}</div>}
            </div>
        </div>
    );
}

/** Encabezado de pantalla con título y acciones. */
export function PageHeader({ title, actions, back }) {
    return (
        <header className="sticky top-0 z-20 bg-canvas/85 backdrop-blur border-b border-line">
            <div className="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center gap-3">
                <MenuButton />
                {back && <Link href={back} className="-ml-1 p-1.5 rounded-control text-muted hover:text-ink hover:bg-raised" aria-label="Volver"><Icon name="back" /></Link>}
                <h1 className="text-lg sm:text-xl font-bold truncate flex-1">{title}</h1>
                <div className="flex items-center gap-2">{actions}</div>
            </div>
        </header>
    );
}

export function MenuButton() {
    return (
        <button type="button" className="lg:hidden -ml-1 p-1.5 rounded-control text-muted hover:text-ink hover:bg-raised"
                onClick={() => window.dispatchEvent(new CustomEvent('menu:open'))} aria-label="Abrir menú">
            <Icon name="menu" />
        </button>
    );
}

export function Page({ title, actions, back, children, wide, className }) {
    return (
        <>
            <PageHeader title={title} actions={actions} back={back} />
            <main className={cx('mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-7', wide ? 'max-w-[1600px]' : 'max-w-[1400px]', className)}>{children}</main>
        </>
    );
}

export function Empty({ icon = 'inbox', title, children, action }) {
    return (
        <div className="text-center py-12 px-4">
            <div className="w-11 h-11 mx-auto rounded-full bg-raised border border-line grid place-items-center text-muted mb-3"><Icon name={icon} /></div>
            <div className="font-semibold">{title}</div>
            {children && <p className="text-sm text-muted mt-1 max-w-md mx-auto">{children}</p>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}

/** Paginación de Laravel (paginate()->toArray()). */
export function Pagination({ meta, only }) {
    if (!meta || meta.last_page <= 1) return null;
    return (
        <nav className="flex items-center justify-between gap-3 text-sm px-4 py-3" aria-label="Paginación">
            <span className="text-muted tabular-nums">{meta.from}–{meta.to} de {meta.total}</span>
            <div className="flex gap-1">
                {meta.links.filter((l) => l.url || l.active).map((l, i) => (
                    <Link key={i} href={l.url ?? '#'} only={only} preserveScroll preserveState
                          className={cx('min-w-8 px-2 py-1 rounded-control text-center tabular-nums', l.active ? 'bg-brand text-brand-ink font-semibold' : 'text-muted hover:bg-raised hover:text-ink', !l.url && 'pointer-events-none opacity-40')}
                          dangerouslySetInnerHTML={{ __html: l.label.replace('&laquo; Anterior', '‹').replace('Siguiente &raquo;', '›').replace('&laquo; Previous', '‹').replace('Next &raquo;', '›') }} />
                ))}
            </div>
        </nav>
    );
}

export function Segmented({ value, onChange, options, className }) {
    return (
        <div className={cx('inline-flex p-0.5 rounded-control bg-raised border border-line', className)} role="tablist">
            {options.map((o) => (
                <button key={o.value} type="button" role="tab" aria-selected={value === o.value} onClick={() => onChange(o.value)}
                        className={cx('px-3 py-1.5 text-sm rounded-[8px] whitespace-nowrap transition-colors', value === o.value ? 'bg-surface text-ink font-semibold shadow-sm' : 'text-muted hover:text-ink')}>
                    {o.label}{o.count !== undefined && <span className="ml-1.5 text-xs tabular-nums opacity-70">{o.count}</span>}
                </button>
            ))}
        </div>
    );
}

export const humanSize = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB');
