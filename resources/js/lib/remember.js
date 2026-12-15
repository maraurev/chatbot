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

/** Página inicial que Inertia deja en el HTML (la propiedad del setup cambia entre versiones). */
function readInitialPage(fallback) {
    if (fallback?.url) return fallback;
    try {
        return JSON.parse(document.querySelector('script[data-page]')?.textContent ?? 'null') ?? {};
    } catch {
        return {};
    }
}

/**
 * Entrada directa (escribiendo la dirección o recargando) a una pantalla sin filtros: si hay filtros
 * guardados, ir a esa dirección antes de dibujar nada. Devuelve true si redirige.
 */
export function restoreBeforeStart() {
    const page = readInitialPage();
    userId = page?.props?.auth?.id ?? null;
    const url = new URL(page?.url ?? window.location.href, window.location.origin);
    const s = PATHS.includes(url.pathname) && !url.search ? saved(url.pathname) : null;
    if (s) {
        window.location.replace(`${url.pathname}?${s}`);
        return true;
    }
    return false;
}

export function setupRememberedFilters(initial) {
    const initialPage = readInitialPage(initial);
    userId = initialPage?.props?.auth?.id ?? userId;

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
        saveFilters(url.pathname, url.search);
    };
    router.on('success', remember);
    router.on('navigate', remember);
}
