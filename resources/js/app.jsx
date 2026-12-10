import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import AppLayout from './layouts/AppLayout';

// Cada pantalla se carga por separado (la primera visita descarga solo lo que necesita)
const pages = import.meta.glob('./pages/**/*.jsx');

createInertiaApp({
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
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: 'rgb(17 105 79)', delay: 200 },
});
