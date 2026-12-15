import '../css/app.css';
import { createInertiaApp, router } from '@inertiajs/react';
import { toast } from './components/Toasts';
import { restoreBeforeStart, setupRememberedFilters } from './lib/remember';
import { createRoot } from 'react-dom/client';
import AppLayout from './layouts/AppLayout';

// Cada pantalla se carga por separado (la primera visita descarga solo lo que necesita)
const pages = import.meta.glob('./pages/**/*.jsx');

// Red de seguridad: nunca mostrar la ventana con la página de error técnica (404, 500, 502 durante un deploy…).
// El servidor ya responde con un aviso amable; si algo se escapa, aquí se convierte en un aviso simple.
const ERRORS = {
    403: 'No tienes permiso para hacer eso.',
    404: 'Eso ya no existe: pudo haber sido eliminado.',
    419: 'La sesión expiró. Recarga la página.',
    429: 'Demasiados intentos seguidos. Espera un momento.',
};
// Sin repetir el mismo aviso cada pocos segundos (las pantallas se actualizan solas)
let last = { text: '', at: 0 };
const warn = (text) => {
    if (text === last.text && Date.now() - last.at < 15000) return;
    last = { text, at: Date.now() };
    toast(text, 'error');
};
router.on('httpException', (event) => {
    const status = event.detail.response?.status;
    if (import.meta.env.DEV && status >= 500) return; // en desarrollo se ve el error completo
    event.preventDefault();
    warn(ERRORS[status] ?? 'Algo salió mal. Vuelve a intentarlo en un momento.');
});
router.on('networkError', (event) => {
    event.preventDefault();
    warn('No hay conexión con el servidor. Revisa tu internet e inténtalo de nuevo.');
});

// Si la pantalla tenía filtros o pestaña guardados, ir directo a ellos (sin dibujar la vista vacía)
if (!restoreBeforeStart()) createInertiaApp({
    title: (title) => (title ? `${title} · AndeanBot` : 'AndeanBot'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.jsx`];
        if (!load) throw new Error(`Pantalla no encontrada: ${name}`);
        const component = (await load()).default;
        // Las pantallas del panel usan el layout con menú, salvo que digan lo contrario
        if (component.layout === undefined) component.layout = (p) => <AppLayout>{p}</AppLayout>;
        return component;
    },
    setup({ el, App, props }) {
        setupRememberedFilters(props.initialPage); // pestañas, filtros y fechas recordados
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: 'rgb(17 105 79)', delay: 200 },
});
