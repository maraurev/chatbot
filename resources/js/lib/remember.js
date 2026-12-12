import { router } from '@inertiajs/react';

/**
 * Recordar pestañas, filtros y fechas por pantalla (en este navegador, por empresa y usuario).
 * - Al cambiar un filtro o pestaña, se guarda lo que queda en la dirección (?perfil=…&desde=…).
 * - Al volver a la pantalla desde el menú (sin filtros en la dirección), se restauran.
 * - Un enlace que ya trae filtros manda; "Limpiar filtros" borra lo guardado.
 */
const PATHS = ['/leads', '/conversaciones', '/clientes', '/catalogo', '/conversaciones/eliminadas', '/configuracion'];
const SKIP = ['page']; // la página de la paginación no se recuerda
let userId = null;

const key = (path) => `andeanbot:filtros:${window.location.host}:${userId ?? 'x'}:${path}`;
const storage = () => {
    try { return window.localStorage; } catch { return null; }
};

function clean(search) {
    const params = new URLSearchParams(search);
    SKIP.forEach((k) => params.delete(k));
    return params.toString();
}

export function saveFilters(path, search) {
    if (!PATHS.includes(path)) return;
    try {
        const s = clean(search);
        s ? storage()?.setItem(key(path), s) : storage()?.removeItem(key(path));
    } catch { /* navegador sin almacenamiento: no pasa nada */ }
}

function saved(path) {
    try { return storage()?.getItem(key(path)) || null; } catch { return null; }
}

export function setupRememberedFilters(initialPage) {
    userId = initialPage?.props?.auth?.id ?? null;

    // Entrada directa a la pantalla sin filtros (escribiendo la dirección o recargando): restaurar
    const first = new URL(initialPage?.url ?? '/', window.location.origin);
    let restoring = false;
    if (PATHS.includes(first.pathname) && !first.search && saved(first.pathname)) {
        restoring = true;
        setTimeout(() => router.visit(`${first.pathname}?${saved(first.pathname)}`, { replace: true, preserveScroll: true }), 0);
    }

    // Desde el menú (visita normal, sin filtros en la dirección): ir directo a lo guardado
    router.on('before', (event) => {
        const visit = event.detail.visit;
        if (visit.method !== 'get' || visit.preserveState || visit.async) return;
        const url = visit.url instanceof URL ? visit.url : new URL(visit.url, window.location.origin);
        const s = !url.search && PATHS.includes(url.pathname) ? saved(url.pathname) : null;
        if (s) {
            event.preventDefault();
            router.visit(`${url.pathname}?${s}`, { preserveScroll: visit.preserveScroll });
        }
    });

    // Cada vez que cambia la pantalla o sus filtros, guardar
    // ("success" cubre también los filtros, que reemplazan la dirección; "navigate" el botón atrás)
    const remember = (event) => {
        const page = event.detail.page;
        if (!page?.url) return;
        userId = page?.props?.auth?.id ?? userId;
        const url = new URL(page.url, window.location.origin);
        if (restoring && url.pathname === first.pathname && !url.search) return; // aún restaurando
        restoring = false;
        saveFilters(url.pathname, url.search);
    };
    router.on('success', remember);
    router.on('navigate', remember);
}
