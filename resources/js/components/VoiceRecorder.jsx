import { useEffect, useRef, useState } from 'react';
import Icon from './Icon';
import { Button, cx } from './ui';

const MAX_SECONDS = 300; // 5 minutos
const TYPES = ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/mp4', 'audio/webm'];
const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;

export const canRecord = () => typeof window !== 'undefined' && !!navigator.mediaDevices?.getUserMedia && typeof window.MediaRecorder !== 'undefined';

/**
 * Graba una nota de voz con el micrófono (laptop o celular).
 * Estados: idle → recording → ready (escuchar, descartar o enviar).
 * onSend(file) recibe el audio como File; el servidor lo convierte a nota de voz de WhatsApp.
 */
export function useVoiceRecorder() {
    const [state, setState] = useState('idle');
    const [seconds, setSeconds] = useState(0);
    const [clip, setClip] = useState(null); // { file, url }
    const [error, setError] = useState('');
    const rec = useRef(null);
    const chunks = useRef([]);
    const stream = useRef(null);
    const timer = useRef(null);
    const cancelled = useRef(false);

    const cleanup = () => {
        clearInterval(timer.current);
        stream.current?.getTracks().forEach((t) => t.stop());
        stream.current = null;
    };
    useEffect(() => () => { cleanup(); if (clip?.url) URL.revokeObjectURL(clip.url); }, []);

    const start = async () => {
        setError('');
        if (!canRecord()) {
            setError(window.isSecureContext ? 'Este navegador no permite grabar audio.' : 'El micrófono solo funciona en conexiones seguras (https).');
            return;
        }
        try {
            stream.current = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
        } catch (e) {
            setError(e?.name === 'NotAllowedError' ? 'Permite el uso del micrófono en tu navegador para grabar.' : 'No se encontró un micrófono.');
            return;
        }
        const type = TYPES.find((t) => MediaRecorder.isTypeSupported?.(t));
        const recorder = new MediaRecorder(stream.current, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
        chunks.current = [];
        cancelled.current = false;
        recorder.ondataavailable = (e) => e.data.size && chunks.current.push(e.data);
        recorder.onstop = () => {
            cleanup();
            if (cancelled.current || !chunks.current.length) { setState('idle'); return; }
            const mime = (recorder.mimeType || type || 'audio/webm').split(';')[0];
            const ext = mime.includes('ogg') ? 'ogg' : mime.includes('mp4') ? 'm4a' : 'webm';
            const blob = new Blob(chunks.current, { type: mime });
            const file = new File([blob], `nota-de-voz.${ext}`, { type: mime });
            setClip({ file, url: URL.createObjectURL(blob) });
            setState('ready');
        };
        rec.current = recorder;
        recorder.start(250);
        setSeconds(0);
        setState('recording');
        const started = Date.now();
        timer.current = setInterval(() => {
            const s = (Date.now() - started) / 1000;
            setSeconds(s);
            if (s >= MAX_SECONDS) stop();
        }, 250);
    };

    const stop = () => rec.current?.state === 'recording' && rec.current.stop();
    const cancel = () => { cancelled.current = true; stop(); };
    const discard = () => { if (clip?.url) URL.revokeObjectURL(clip.url); setClip(null); setState('idle'); };

    return { state, seconds, clip, error, setError, start, stop, cancel, discard };
}

/** Barra de grabación / vista previa que reemplaza la caja de texto mientras se graba. */
export function RecorderBar({ voice, onSend, sending }) {
    if (voice.state === 'recording') {
        return (
            <div className="flex-1 flex items-center gap-3 rounded-control border border-danger/40 bg-danger-soft px-3 py-2" role="status" aria-live="polite">
                <span className="w-2.5 h-2.5 rounded-full bg-danger animate-pulse" aria-hidden="true" />
                <span className="text-sm font-medium text-danger tabular-nums">Grabando {fmt(voice.seconds)}</span>
                <span className="text-xs text-muted hidden sm:inline">máx. {fmt(MAX_SECONDS)}</span>
                <span className="flex-1" />
                <Button variant="ghost" size="sm" onClick={voice.cancel} aria-label="Cancelar grabación"><Icon name="trash" className="w-4 h-4" /><span className="hidden sm:inline">Cancelar</span></Button>
                <Button variant="danger" size="sm" onClick={voice.stop} aria-label="Detener grabación"><Icon name="stop" className="w-4 h-4" />Detener</Button>
            </div>
        );
    }
    if (voice.state === 'ready') {
        return (
            <div className="flex-1 flex flex-wrap items-center gap-2 rounded-control border border-line bg-raised px-2 py-1.5">
                <audio controls src={voice.clip.url} className="h-9 flex-1 min-w-[180px]" />
                <Button variant="ghost" size="sm" onClick={voice.discard} disabled={sending} aria-label="Descartar nota de voz"><Icon name="trash" className="w-4 h-4" /></Button>
                <Button size="sm" onClick={() => onSend(voice.clip.file)} loading={sending}><Icon name="send" className="w-4 h-4" />Enviar</Button>
            </div>
        );
    }
    return null;
}

/** Botón de micrófono. */
export function MicButton({ voice, className, disabled }) {
    return (
        <button type="button" onClick={voice.start} disabled={disabled}
                className={cx('inline-flex items-center justify-center rounded-control px-3 py-2.5 bg-brand text-brand-ink hover:bg-brand/90 disabled:opacity-50', className)}
                title="Grabar nota de voz" aria-label="Grabar nota de voz">
            <Icon name="mic" />
        </button>
    );
}
