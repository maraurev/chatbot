import { Link, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import CommandPalette from '../components/CommandPalette';
import Icon from '../components/Icon';
import { LogoMark } from '../components/Logo';
import Toasts from '../components/Toasts';
import { cx } from '../components/ui';
import { current, route } from '../lib/route';
import { currentTheme, setTheme } from '../lib/theme';

/** [ruta, texto, icono, permiso] agrupados por para qué sirven. */
const GROUPS = [
    ['Atención', [
        ['dashboard', 'Inicio', 'home', null],
        ['leads.index', 'Leads', 'leads', 'leads'],
        ['conversations.index', 'Conversaciones', 'chats', 'conversations'],
        ['clients.index', 'Contactos', 'star', 'leads'],
    ]],
    ['Tu bot', [
        ['simulator.index', 'Simulador', 'flask', 'simulator'],
        ['catalog.index', 'Catálogo', 'box', 'catalog'],
        ['knowledge.index', 'Información', 'book', 'knowledge'],
        ['profiles.index', 'Perfiles de bot', 'bot', 'profiles'],
    ]],
    ['Administración', [
        ['lines.index', 'Líneas WhatsApp', 'phone', 'lines'],
        ['personal.index', 'Números personales', 'bell-off', 'settings'],
        ['settings.index', 'Configuración', 'gear', 'settings'],
        ['users.index', 'Usuarios', 'users', 'users'],
    ]],
];

const readCollapsed = () => { try { return localStorage.getItem('sidebar') === 'mini'; } catch { return false; } };

export default function AppLayout({ children }) {
    const { auth, company, platform, waiting } = usePage().props;
    const [menu, setMenu] = useState(false);
    const [mini, setMini] = useState(readCollapsed);
    const [theme, setThemeState] = useState(currentTheme());
    usePoll(20000, { only: ['waiting'] }, { keepAlive: false });

    useEffect(() => {
        const open = () => setMenu(true);
        const sync = () => setThemeState(currentTheme());
        window.addEventListener('menu:open', open);
        window.addEventListener('theme:change', sync);
        const off = router.on('navigate', () => setMenu(false));
        return () => { window.removeEventListener('menu:open', open); window.removeEventListener('theme:change', sync); off(); };
    }, []);

    if (!auth) return children;
    const groups = GROUPS.map(([g, items]) => [g, items.filter(([, , , m]) => m === null || auth.modules.includes(m))]).filter(([, items]) => items.length);
    const flat = groups.flatMap(([, items]) => items);
    const isOn = (name) => current(name);
    const toggleMini = () => { const v = !mini; setMini(v); try { localStorage.setItem('sidebar', v ? 'mini' : 'full'); } catch {} };
    const collapsed = mini && !menu; // en celular el menú siempre se abre completo

    return (
        <div className={cx('min-h-dvh', mini ? 'lg:[--side-w:76px]' : 'lg:[--side-w:256px]')}>
            {menu && <div className="fixed inset-0 z-30 bg-ink/50 lg:hidden" onClick={() => setMenu(false)} />}

            <aside aria-label="Menú principal"
                   className={cx('fixed inset-y-0 left-0 z-40 flex flex-col bg-side text-side-ink transition-[transform,width] duration-200 w-72 lg:w-[var(--side-w)] lg:translate-x-0 [--logo-eye:rgb(var(--side))]', menu ? 'translate-x-0' : '-translate-x-full')}>
                <div className={cx('h-16 flex items-center gap-3 shrink-0', collapsed ? 'lg:justify-center lg:px-0 px-5' : 'px-5')}>
                    <LogoMark className="w-8 h-8 text-side-ink shrink-0" />
                    <div className={cx('min-w-0 flex-1', collapsed && 'lg:hidden')}>
                        <div className="font-bold leading-tight truncate">{company}</div>
                        <div className="text-[11px] text-side-muted">{platform}</div>
                    </div>
                    <button type="button" className="lg:hidden text-side-muted hover:text-side-ink" onClick={() => setMenu(false)} aria-label="Cerrar menú"><Icon name="x" /></button>
                </div>

                <div className={cx('px-3 pb-2', collapsed && 'lg:px-2')}>
                    <button type="button" onClick={() => window.dispatchEvent(new Event('palette:open'))} title="Buscar (Ctrl + K)"
                            className={cx('w-full flex items-center gap-2.5 rounded-control bg-white/8 hover:bg-white/12 text-side-muted text-sm py-2', collapsed ? 'lg:justify-center px-3 lg:px-0' : 'px-3')}>
                        <Icon name="search" className="w-4 h-4 shrink-0" />
                        <span className={cx('flex-1 text-left', collapsed && 'lg:hidden')}>Buscar</span>
                        <kbd className={cx('text-[10px] border border-white/15 rounded px-1.5 py-0.5 font-sans', collapsed && 'lg:hidden')}>Ctrl K</kbd>
                    </button>
                </div>

                <nav className="flex-1 overflow-y-auto scroll-thin px-3 pb-3">
                    {groups.map(([group, items]) => (
                        <div key={group} className="mt-3 first:mt-1">
                            <div className={cx('px-3 pb-1 text-[11px] font-medium text-side-muted/80', collapsed && 'lg:hidden')}>{group}</div>
                            {collapsed && <div className="hidden lg:block mx-3 mb-2 border-t border-side-line" />}
                            <div className="space-y-0.5">
                                {items.map(([name, label, icon]) => {
                                    const on = isOn(name);
                                    const badge = name === 'leads.index' && waiting > 0;
                                    return (
                                        <Link key={name} href={route(name)} aria-current={on ? 'page' : undefined} title={collapsed ? label : undefined}
                                              className={cx('relative flex items-center gap-3 rounded-control text-sm transition-colors py-2', collapsed ? 'lg:justify-center px-3 lg:px-0' : 'px-3',
                                                  on ? 'bg-white/12 text-side-ink font-semibold' : 'text-side-muted hover:text-side-ink hover:bg-white/6')}>
                                            {on && <span className="absolute left-0 top-2 bottom-2 w-[3px] rounded-r bg-pool" aria-hidden="true" />}
                                            <Icon name={icon} className="w-[18px] h-[18px] shrink-0" />
                                            <span className={cx('flex-1', collapsed && 'lg:hidden')}>{label}</span>
                                            {badge && (collapsed
                                                ? <span className="hidden lg:block absolute top-1.5 right-3 w-2 h-2 rounded-full bg-pool" aria-label={`${waiting} esperando`} />
                                                : null)}
                                            {badge && <span className={cx('rounded-full px-2 py-0.5 text-[11px] font-semibold bg-pool text-[rgb(40_26_0)] tabular-nums', collapsed && 'lg:hidden')} title="Esperando en la bolsa o que requieren atención">{waiting}</span>}
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                <div className="border-t border-side-line p-3 space-y-2">
                    <Link href={route('profile.edit')} title={collapsed ? auth.name : undefined}
                          className={cx('flex items-center gap-3 rounded-control hover:bg-white/6 py-1.5', collapsed ? 'lg:justify-center px-2 lg:px-0' : 'px-2')}>
                        <span className="w-8 h-8 rounded-full bg-white/12 grid place-items-center text-sm font-bold shrink-0">{auth.name.slice(0, 1).toUpperCase()}</span>
                        <span className={cx('min-w-0 flex-1', collapsed && 'lg:hidden')}>
                            <span className="block text-sm font-medium truncate">{auth.name}</span>
                            <span className="block text-xs text-side-muted truncate">{auth.roleLabel}</span>
                        </span>
                    </Link>
                    <div className={cx('flex items-center gap-1', collapsed && 'lg:flex-col')}>
                        <div className={cx('flex flex-1 rounded-control bg-white/8 p-0.5', collapsed && 'lg:flex-col lg:w-full')} role="group" aria-label="Tema">
                            {[['light', 'sun', 'Claro'], ['dark', 'moon', 'Oscuro'], ['system', 'monitor', 'Automático']].map(([mode, ico, txt]) => (
                                <button key={mode} type="button" onClick={() => { setThemeState(mode); setTheme(mode); }} title={`Tema: ${txt}`} aria-label={`Tema ${txt}`} aria-pressed={theme === mode}
                                        className={cx('flex-1 grid place-items-center py-1.5 rounded-[8px] transition-colors', theme === mode ? 'bg-white/15 text-side-ink' : 'text-side-muted hover:text-side-ink')}>
                                    <Icon name={ico} className="w-4 h-4" />
                                </button>
                            ))}
                        </div>
                        <Link href={route('logout')} method="post" as="button" className="grid place-items-center p-2 rounded-control text-side-muted hover:text-side-ink hover:bg-white/6" title="Cerrar sesión" aria-label="Cerrar sesión">
                            <Icon name="logout" className="w-4 h-4" />
                        </Link>
                    </div>
                    <button type="button" onClick={toggleMini} className="hidden lg:flex w-full items-center justify-center gap-2 py-1.5 rounded-control text-xs text-side-muted hover:text-side-ink hover:bg-white/6"
                            aria-label={mini ? 'Expandir menú' : 'Contraer menú'} title={mini ? 'Expandir menú' : 'Contraer menú'}>
                        <Icon name="chevron" className={cx('w-4 h-4 transition-transform', !mini && 'rotate-180')} />
                        {!mini && 'Contraer menú'}
                    </button>
                </div>
            </aside>

            <div className="lg:pl-[var(--side-w)] min-h-dvh pb-20 lg:pb-0 transition-[padding] duration-200">{children}</div>

            <nav className="lg:hidden fixed bottom-0 inset-x-0 z-20 bg-surface/95 backdrop-blur border-t border-line pb-[env(safe-area-inset-bottom)]" aria-label="Accesos rápidos">
                <div className="grid grid-cols-4">
                    {flat.filter(([n]) => ['dashboard', 'leads.index', 'conversations.index'].includes(n)).map(([name, label, icon]) => (
                        <Link key={name} href={route(name)} className={cx('relative flex flex-col items-center gap-0.5 py-2 text-[11px]', isOn(name) ? 'text-brand font-semibold' : 'text-muted')}>
                            <Icon name={icon} className="w-5 h-5" />
                            {name === 'conversations.index' ? 'Chats' : label}
                            {name === 'leads.index' && waiting > 0 && <span className="absolute top-1 left-1/2 ml-2 rounded-full px-1.5 text-[10px] font-semibold bg-pool text-[rgb(40_26_0)]">{waiting}</span>}
                        </Link>
                    ))}
                    <button type="button" onClick={() => setMenu(true)} className="flex flex-col items-center gap-0.5 py-2 text-[11px] text-muted"><Icon name="more" className="w-5 h-5" /> Más</button>
                </div>
            </nav>

            <CommandPalette nav={flat} />
            <Toasts />
        </div>
    );
}
