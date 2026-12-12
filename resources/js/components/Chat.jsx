import { useEffect, useLayoutEffect, useRef } from 'react';
import { cx } from './ui';

/** Hilo de mensajes estilo WhatsApp. Baja al final al abrir y cuando llegan mensajes nuevos (si ya estabas abajo). */
export default function ChatThread({ messages, className = 'h-[60vh]' }) {
    const ref = useRef(null);
    const atBottom = useRef(true);
    const lastId = useRef(null);

    useLayoutEffect(() => {
        const el = ref.current;
        if (!el) return;
        const newest = messages.at(-1)?.id;
        if (lastId.current === null || (newest !== lastId.current && atBottom.current)) el.scrollTop = el.scrollHeight;
        lastId.current = newest ?? 0;
    }, [messages]);

    useEffect(() => {
        const el = ref.current;
        const onScroll = () => { atBottom.current = el.scrollHeight - el.scrollTop - el.clientHeight < 80; };
        el?.addEventListener('scroll', onScroll);
        return () => el?.removeEventListener('scroll', onScroll);
    }, []);

    return (
        <div ref={ref} className={cx('overflow-y-auto scroll-thin bg-chat px-3 sm:px-5 py-4 space-y-1.5', className)}>
            {messages.length === 0 && <div className="h-full grid place-items-center text-sm text-muted">Aún no hay mensajes.</div>}
            {messages.map((m) => <Bubble key={m.id} m={m} />)}
        </div>
    );
}

function Bubble({ m }) {
    const bubble = !m.out ? 'bg-chat-in rounded-tl-sm' : m.sender === 'agente' ? 'bg-chat-agent rounded-tr-sm' : 'bg-chat-out rounded-tr-sm';
    return (
        <div className={cx('flex', m.out ? 'justify-end' : 'justify-start')}>
            <div className={cx('max-w-[85%] sm:max-w-[75%] rounded-2xl px-3.5 py-2 text-[15px] leading-snug shadow-sm', bubble)}>
                {m.type !== 'text' && <Media m={m} />}
                {m.body?.trim() && <div className="whitespace-pre-line break-words">{m.body}</div>}
                <div className="text-[11px] text-muted mt-1 flex justify-end gap-1.5">
                    {m.sender === 'agente' ? <span>{m.userName ?? 'Asesor'}</span> : m.sender === 'bot' ? <span>Bot</span> : null}
                    <span className="tabular-nums">{m.time}</span>
                    {m.error && <span className="text-danger font-semibold">no enviado</span>}
                </div>
                {m.error && <p className="text-[11px] leading-snug text-danger mt-0.5 text-right max-w-sm ml-auto">{m.error}</p>}
            </div>
        </div>
    );
}

function Media({ m }) {
    return (
        <div className="mb-1">
            {!m.url ? (
                <div className="text-xs text-muted italic">{m.mediaError ? 'No se pudo descargar el archivo.' : 'Descargando archivo…'}</div>
            ) : m.type === 'image' || m.type === 'sticker' ? (
                <a href={m.url} target="_blank" rel="noopener"><img src={m.url} alt={m.mediaName ?? ''} loading="lazy" className="rounded-lg max-h-64 max-w-full" /></a>
            ) : m.type === 'audio' ? (
                <audio controls preload="none" src={m.url} className="max-w-full h-10" />
            ) : m.type === 'video' ? (
                <video controls preload="none" src={m.url} className="rounded-lg max-h-64 max-w-full" />
            ) : (
                <a href={m.url} target="_blank" rel="noopener" className="flex items-center gap-3 rounded-lg bg-surface/70 border border-line px-3 py-2 hover:bg-surface">
                    <span className="w-9 h-9 rounded-control bg-brand-soft text-brand grid place-items-center text-[10px] font-bold uppercase shrink-0">{m.mediaExt || 'doc'}</span>
                    <span className="min-w-0">
                        <span className="block truncate text-sm font-medium">{m.mediaName}</span>
                        <span className="block text-[11px] text-muted">{m.mediaSize}</span>
                    </span>
                </a>
            )}
            {m.transcript ? (
                <div className="mt-1.5 text-[13px] text-muted italic border-l-2 border-line pl-2">{m.type === 'audio' ? 'Transcripción:' : 'La IA vio:'} {m.transcript}</div>
            ) : m.mediaError && m.url ? (
                <div className="mt-1 text-[11px] text-pool" title={m.mediaError}>La IA no pudo procesar este archivo.</div>
            ) : null}
        </div>
    );
}
