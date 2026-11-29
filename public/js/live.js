/*
 * Capa "en vivo" del panel.
 * - Navegación y formularios sin recargar la página: se pide el HTML por fetch y se reemplaza solo el contenido.
 * - Regiones que se actualizan solas: cualquier elemento con data-live="milisegundos".
 *   Si además tiene data-live-keyed, sus hijos con data-key se agregan/actualizan uno por uno
 *   (así un audio que estás escuchando no se corta cuando llega un mensaje nuevo).
 * - Avisos (toasts), barra de progreso y modo claro/oscuro.
 * Funciona con el HTML que ya genera Laravel: no requiere instalar nada.
 */
(() => {
    const PAGE = '#page';
        const SKIP_PATHS = [/^\/media\//, /^\/catalogo-archivos\/\d+$/, /\/exportar/, /^\/logout/];
    const state = { busy: false, controller: null, timers: new Map() };

    // ------------------------------------------------------------ progreso y avisos
    const progress = document.createElement('div');
    progress.id = 'live-progress';
    document.addEventListener('DOMContentLoaded', () => document.body.appendChild(progress));

    let progressTimer;
    function startProgress() {
        clearTimeout(progressTimer);
        progress.classList.add('on');
        progress.style.width = '30%';
        progressTimer = setTimeout(() => (progress.style.width = '70%'), 300);
    }
    function endProgress() {
        clearTimeout(progressTimer);
        progress.style.width = '100%';
        setTimeout(() => { progress.classList.remove('on'); progress.style.width = '0'; }, 250);
    }

    function toast(message, type = 'ok') {
        if (!message) return;
        let box = document.getElementById('toasts');
        if (!box) {
            box = document.createElement('div');
            box.id = 'toasts';
            box.setAttribute('aria-live', 'polite');
            box.className = 'fixed z-50 inset-x-3 bottom-20 md:bottom-6 md:right-6 md:left-auto md:w-96 flex flex-col gap-2 pointer-events-none';
            document.body.appendChild(box);
        }
        const el = document.createElement('div');
        const tone = type === 'error'
            ? 'bg-danger text-white'
            : 'bg-ink text-canvas';
        el.className = `toast-enter pointer-events-auto rounded-control shadow-pop px-4 py-3 text-sm flex items-start gap-3 ${tone}`;
        el.innerHTML = `<span class="flex-1"></span><button type="button" class="opacity-70 hover:opacity-100" aria-label="Cerrar">✕</button>`;
        el.querySelector('span').textContent = message;
        el.querySelector('button').onclick = () => el.remove();
        box.appendChild(el);
        setTimeout(() => el.remove(), type === 'error' ? 8000 : 4000);
    }

    /** Lee los mensajes flash que dejó Laravel en la página recibida. */
    function showFlash(root) {
        const flash = root.querySelector('#flash');
        if (!flash) return;
        if (flash.dataset.ok) toast(flash.dataset.ok, 'ok');
        if (flash.dataset.error) toast(flash.dataset.error, 'error');
        flash.dataset.ok = ''; flash.dataset.error = '';
    }

    // ------------------------------------------------------------ tema claro / oscuro
    function applyTheme(theme) {
        const dark = theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
    }
    function setTheme(theme) {
        try { localStorage.setItem('theme', theme); } catch (e) {}
        applyTheme(theme);
    }
    function currentTheme() {
        try { return localStorage.getItem('theme') || 'system'; } catch (e) { return 'system'; }
    }
    matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', () => applyTheme(currentTheme()));

    // ------------------------------------------------------------ navegación
    function liveable(url) {
        if (url.origin !== location.origin) return false;
        return !SKIP_PATHS.some((re) => re.test(url.pathname));
    }

    /** Reejecuta los <script> de un fragmento insertado (innerHTML no los ejecuta). */
    function runScripts(root) {
        root.querySelectorAll('script').forEach((old) => {
            const s = document.createElement('script');
            [...old.attributes].forEach((a) => s.setAttribute(a.name, a.value));
            s.textContent = old.textContent;
            old.replaceWith(s);
        });
    }

    function swap(doc) {
        const newPage = doc.querySelector(PAGE);
        const page = document.querySelector(PAGE);
        document.title = doc.title;
        // Menú lateral y barra inferior (activo, contadores)
        document.querySelectorAll('[data-swap][id]').forEach((el) => {
            const fresh = doc.getElementById(el.id);
            if (fresh) el.innerHTML = fresh.innerHTML;
        });
        page.innerHTML = newPage.innerHTML;
        runScripts(page);
        showFlash(page);
        scheduleLive();
        document.dispatchEvent(new CustomEvent('live-load'));
    }

    async function visit(url, { method = 'GET', body = null, push = true, scroll = true } = {}) {
        url = new URL(url, location.href);
        if (state.controller) state.controller.abort();
        state.controller = new AbortController();
        state.busy = true;
        startProgress();
        try {
            const res = await fetch(url, {
                method,
                body,
                credentials: 'same-origin',
                headers: { 'X-Live': '1', Accept: 'text/html' },
                signal: state.controller.signal,
            });

            if (res.status === 419) { toast('La sesión expiró. Recargando…', 'error'); location.reload(); return; }
            const type = res.headers.get('Content-Type') || '';
            if (!type.includes('text/html')) { location.href = res.url; return; }

            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (!doc.querySelector(PAGE)) {
                // Página sin el layout del panel (login, error): carga normal
                if (res.ok) { location.href = res.url; } else { toast('Ocurrió un error en el servidor (' + res.status + ').', 'error'); }
                return;
            }

            const finalUrl = res.url;
            const sameUrl = finalUrl === location.href;
            swap(doc);
            if (push && !sameUrl) history.pushState({ live: true }, '', finalUrl);
            else if (!sameUrl) history.replaceState({ live: true }, '', finalUrl);

            if (scroll && !(method !== 'GET' && sameUrl)) window.scrollTo({ top: 0 });
            if (!res.ok) toast('Ocurrió un error en el servidor (' + res.status + ').', 'error');
            // Errores de validación: mostrarlos
            const errors = document.querySelector('[data-errors]');
            if (errors) errors.scrollIntoView({ block: 'center', behavior: 'smooth' });
        } catch (e) {
            if (e.name !== 'AbortError') toast('No hay conexión con el servidor. Revisa tu internet.', 'error');
        } finally {
            state.busy = false;
            endProgress();
        }
    }

    /** Vuelve a cargar la página actual en segundo plano (después de una acción hecha con fetch). */
    function refresh() {
        return visit(location.href, { push: false, scroll: false });
    }

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!a || a.target || a.hasAttribute('download') || a.closest('[data-no-live]')) return;
        const url = new URL(a.href, location.href);
        if (!liveable(url) || (url.hash && url.pathname === location.pathname && url.search === location.search)) return;
        e.preventDefault();
        visit(url);
    });

    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const form = e.target;
        if (form.closest('[data-no-live]')) return;
        const url = new URL(form.action || location.href, location.href);
        if (!liveable(url)) return;
        e.preventDefault();

        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET') {
            const params = new URLSearchParams(new FormData(form));
            [...params.keys()].forEach((k) => { if (params.get(k) === '') params.delete(k); });
            url.search = params.toString();
            visit(url);
            return;
        }

        const submitter = e.submitter;
        const data = submitter ? new FormData(form, submitter) : new FormData(form);
        if (submitter) submitter.disabled = true;
        visit(url, { method: 'POST', body: data }).finally(() => { if (submitter && submitter.isConnected) submitter.disabled = false; });
    });

    addEventListener('popstate', () => visit(location.href, { push: false, scroll: false }));

    // ------------------------------------------------------------ regiones en vivo
    function nearBottom(el) {
        return el.scrollHeight - el.scrollTop - el.clientHeight < 120;
    }

    function mergeKeyed(region, fresh) {
        const stickToBottom = nearBottom(region);
        const freshChildren = [...fresh.children];

        // Sin elementos con clave (por ejemplo "Sin mensajes"): reemplazo simple
        if (!freshChildren.some((c) => c.dataset.key)) {
            if (region.innerHTML !== fresh.innerHTML) { region.innerHTML = fresh.innerHTML; runScripts(region); }
            return;
        }
        [...region.children].filter((c) => !c.dataset.key).forEach((c) => c.remove());

        const current = new Map([...region.children].map((c) => [c.dataset.key, c]));
        let changed = false;
        let previous = null;
        freshChildren.forEach((node) => {
            const key = node.dataset.key;
            const existing = key ? current.get(key) : null;
            const signature = node.outerHTML;
            let el = existing;
            const same = existing && (existing._liveSig ?? existing.outerHTML) === signature;
            if (!same && !(existing && existing.contains(document.activeElement))) {
                el = document.importNode(node, true);
                el._liveSig = signature;
                if (existing) existing.replaceWith(el); else el.classList.add('flash-new');
                changed = true;
            }
            const expectedNext = previous ? previous.nextElementSibling : region.firstElementChild;
            if (expectedNext !== el) region.insertBefore(el, expectedNext);
            previous = el;
            if (key) current.delete(key);
        });
        current.forEach((el) => { el.remove(); changed = true; });
        if (changed) runScripts(region);
        if (changed && stickToBottom) region.scrollTop = region.scrollHeight;
    }

    async function pollRegions(regions) {
        if (state.busy || document.hidden) return;
        try {
            const res = await fetch(location.href, { credentials: 'same-origin', headers: { 'X-Live': '1', 'X-Live-Poll': '1', Accept: 'text/html' } });
            if (!res.ok || res.redirected || !(res.headers.get('Content-Type') || '').includes('text/html')) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            if (state.busy) return;
            regions.forEach((region) => {
                const fresh = doc.getElementById(region.id);
                if (!fresh) return;
                if (region.hasAttribute('data-live-keyed')) {
                    mergeKeyed(region, fresh);
                } else if (!region.contains(document.activeElement) && region.innerHTML !== fresh.innerHTML) {
                    region.innerHTML = fresh.innerHTML;
                    runScripts(region);
                }
            });
        } catch (e) { /* sin conexión: se reintenta en el siguiente ciclo */ }
    }

    function scheduleLive() {
        state.timers.forEach((t) => clearInterval(t));
        state.timers.clear();
        const groups = new Map();
        document.querySelectorAll('[data-live][id]').forEach((el) => {
            const ms = Math.max(2000, parseInt(el.dataset.live, 10) || 10000);
            if (!groups.has(ms)) groups.set(ms, []);
            groups.get(ms).push(el.id);
        });
        groups.forEach((ids, ms) => {
            state.timers.set(ms, setInterval(() => {
                const regions = ids.map((id) => document.getElementById(id)).filter(Boolean);
                if (regions.length) pollRegions(regions);
            }, ms));
        });
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden) scheduleLive(); });
    document.addEventListener('DOMContentLoaded', () => {
        history.replaceState({ live: true }, '', location.href);
        showFlash(document);
        scheduleLive();
    });

    window.Live = { visit, refresh, toast, setTheme, currentTheme, applyTheme };
})();
