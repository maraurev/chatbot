/**
 * route('leads.show', 5) -> /leads/5
 * route('leads.index', { linea: 2 }) -> /leads?linea=2
 * Las rutas vienen de Laravel (app.blade.php), así que siempre coinciden con routes/web.php.
 */
export function route(name, params = {}) {
    const uri = window.__ROUTES__?.[name];
    if (!uri) throw new Error(`Ruta desconocida: ${name}`);

    const rest = typeof params === 'object' && params !== null && !Array.isArray(params) ? { ...params } : {};
    const positional = Array.isArray(params) ? [...params] : typeof params === 'object' && params !== null ? [] : [params];

    let path = uri.replace(/\{(\w+)\??\}/g, (_, key) => {
        let value;
        if (key in rest) {
            value = rest[key];
            delete rest[key];
        } else {
            value = positional.shift();
        }
        if (value && typeof value === 'object') value = value.id;
        return value ?? '';
    });
    path = path.replace(/\/+$/, '') || '/';

    const query = new URLSearchParams();
    Object.entries(rest).forEach(([k, v]) => {
        if (v !== null && v !== undefined && v !== '') query.append(k, v);
    });
    const qs = query.toString();
    return qs ? `${path}?${qs}` : path;
}

export function current(pattern) {
    const path = window.location.pathname;
    const uri = window.__ROUTES__?.[pattern.replace(/\.\*$/, '.index')] ?? window.__ROUTES__?.[pattern];
    if (!uri) return false;
    const base = uri.replace(/\{.*$/, '').replace(/\/+$/, '') || '/';
    if (base === '/') return path === '/';
    return path === base || path.startsWith(base + '/');
}

/** Quita parámetros vacíos para que la URL quede limpia (?q=&status= …). */
export const clean = (params) => Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && !(Array.isArray(v) && v.length === 0)));
