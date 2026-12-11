import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Button } from './ui';

/** Avisa al salir de la pantalla (o cerrar la pestaña) si hay cambios sin guardar. */
export function useLeaveGuard(dirty) {
    useEffect(() => {
        if (!dirty) return;
        const off = router.on('before', (event) => {
            const visit = event.detail.visit;
            // Las actualizaciones en vivo (recargas parciales) y los envíos de formularios no cuentan
            if (visit.method !== 'get' || visit.only?.length) return;
            if (!window.confirm('Tienes cambios sin guardar. ¿Salir sin guardarlos?')) event.preventDefault();
        });
        const unload = (e) => { e.preventDefault(); e.returnValue = ''; };
        window.addEventListener('beforeunload', unload);
        return () => { off(); window.removeEventListener('beforeunload', unload); };
    }, [dirty]);
}

/**
 * Barra flotante "Cambios sin guardar" para formularios largos.
 * submit(onSuccess) debe enviar el formulario; al guardar, los valores actuales pasan a ser los nuevos originales.
 */
export default function SaveBar({ form, submit, label = 'Tienes cambios sin guardar' }) {
    useLeaveGuard(form.isDirty);
    if (!form.isDirty && !form.processing) return null;
    const save = () => submit(() => form.setDefaults());
    return (
        <div className="savebar-enter fixed z-30 bottom-20 lg:bottom-6 left-1/2 -translate-x-1/2 lg:ml-[calc(var(--side-w,0px)/2)] w-[calc(100%-2rem)] max-w-xl" role="region" aria-label="Cambios sin guardar">
            <div className="flex items-center gap-3 rounded-panel bg-ink text-canvas pl-4 pr-2 py-2 shadow-pop">
                <span className="w-2 h-2 rounded-full bg-pool shrink-0" aria-hidden="true" />
                <span className="text-sm flex-1">{Object.keys(form.errors).length ? 'Revisa los campos marcados' : label}</span>
                <button type="button" onClick={() => form.reset()} disabled={form.processing} className="text-sm px-3 py-1.5 rounded-control text-canvas/70 hover:text-canvas">Descartar</button>
                <Button onClick={save} loading={form.processing} size="sm" className="py-2!">Guardar cambios</Button>
            </div>
        </div>
    );
}
