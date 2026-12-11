/** Marca de AndeanBot: un globo de chat cuyo borde superior son dos cumbres. */
export function LogoMark({ className = 'w-9 h-9' }) {
    return (
        <svg className={className} viewBox="0 0 32 32" aria-hidden="true">
            <path d="M3.5 13.2 10 5.5l4.6 5.3L20.4 4l8.1 9.2V22a3 3 0 0 1-3 3H13.4l-5.1 4.2a.6.6 0 0 1-1-.5V25H6.5a3 3 0 0 1-3-3z" fill="currentColor" />
            <circle cx="12.2" cy="17.6" r="1.7" fill="var(--logo-eye, #fff)" />
            <circle cx="19.8" cy="17.6" r="1.7" fill="var(--logo-eye, #fff)" />
        </svg>
    );
}

export default function Logo({ name = 'AndeanBot', className = '', markClassName = 'w-9 h-9 text-brand' }) {
    return (
        <span className={`inline-flex items-center gap-2.5 ${className}`}>
            <LogoMark className={markClassName} />
            <span className="font-extrabold text-xl tracking-tight">{name}</span>
        </span>
    );
}
