import { Link, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../components/Icon';
import Toasts from '../components/Toasts';
import { cx } from '../components/ui';
import { current, route } from '../lib/route';
import { currentTheme, setTheme } from '../lib/theme';

const NAV = [
    ['dashboard', 'Inicio', 'home', null],
    ['leads.index', 'Leads', 'leads', 'leads'],
    ['conversations.index', 'Conversaciones', 'chats', 'conversations'],
    ['simulator.index', 'Simulador', 'flask', 'simulator'],
    ['catalog.index', 'Catálogo', 'box', 'catalog'],
    ['knowledge.index', 'Información', 'book', 'knowledge'],
    ['profiles.index', 'Perfiles de bot', 'bot', 'profiles'],
    ['lines.index', 'Líneas WhatsApp', 'phone', 'lines'],
    ['settings.index', 'Configuración', 'gear', 'settings'],
    ['users.index', 'Usuarios', 'users', 'users'],
];

export default function AppLayout({ children }) {
    const { auth, company, waiting } = usePage().props;
    const [menu, setMenu] = useState(false);
    const [theme, setThemeState] = useState(currentTheme());
    usePoll(20000, { only: ['waiting'] }, { keepAlive: false });

    useEffect(() => {
        const open = () => setMenu(true);
        window.addEventListener('menu:open', open);
        const off = router.on('navigate', () => setMenu(false));
        return () => { window.removeEventListener('menu:open', open); off(); };
    }, []);

    if (!auth) return children;
    const nav = NAV.filter(([, , , m]) => m === null || auth.modules.includes(m));
    const isOn = (name) => (name === 'dashboard' ? current('dashboard') : current(name));

    return (
        <>
            {menu && <div className="fixed inset-0 z-30 bg-ink/40 lg:hidden" onClick={() => setMenu(false)} />}

            <aside className={cx('fixed inset-y-0 left-0 z-40 w-72 lg:w-64 flex flex-col bg-surface border-r border-line transition-transform duration-200 lg:translate-x-0', menu ? 'translate-x-0' : '-translate-x-full')} aria-label="Menú principal">
                <div className="px-5 pt-5 pb-4 flex items-center gap-3">
                    <div className="w-9 h-9 rounded-control bg-brand text-brand-ink grid place-items-center font-extrabold text-sm shrink-0">{company.slice(0, 2).toUpperCase()}</div>
                    <div className="min-w-0 flex-1">
                        <div className="font-bold leading-tight truncate">{company}</div>
                        <div className="text-xs text-muted">Atención por WhatsApp</div>
                    </div>
                    <button type="button" className="lg:hidden text-muted hover:text-ink" onClick={() => setMenu(false)} aria-label="Cerrar menú"><Icon name="x" /></button>
                </div>

                <nav className="flex-1 overflow-y-auto scroll-thin px-3 pb-3 space-y-0.5">
                    {nav.map(([name, label, icon]) => {
                        const on = isOn(name);
                        return (
                            <Link key={name} href={route(name)} aria-current={on ? 'page' : undefined}
                                  className={cx('flex items-center gap-3 px-3 py-2 rounded-control text-sm transition-colors', on ? 'bg-brand-soft text-brand font-semibold' : 'text-muted hover:text-ink hover:bg-raised')}>
                                <Icon name={icon} className="w-[18px] h-[18px] shrink-0" />
                                <span className="flex-1">{label}</span>
                                {name === 'leads.index' && waiting > 0 && (
                                    <span className="rounded-full px-2 py-0.5 text-xs font-medium bg-pool-soft text-pool tabular-nums" title="Leads esperando en la bolsa o que requieren atención">{waiting}</span>
                                )}
                            </Link>
                        );
                    })}
                </nav>

                <div className="border-t border-line p-3 space-y-1">
                    <Link href={route('profile.edit')} className="flex items-center gap-3 px-2 py-2 rounded-control hover:bg-raised">
                        <span className="w-8 h-8 rounded-full bg-raised border border-line grid place-items-center text-sm font-bold shrink-0">{auth.name.slice(0, 1).toUpperCase()}</span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-medium truncate">{auth.name}</span>
                            <span className="block text-xs text-muted truncate">{auth.roleLabel}</span>
                        </span>
                    </Link>
                    <div className="flex items-center gap-1 px-1">
                        {[['light', 'sun', 'Claro'], ['dark', 'moon', 'Oscuro'], ['system', 'monitor', 'Automático']].map(([mode, ico, txt]) => (
                            <button key={mode} type="button" onClick={() => { setThemeState(mode); setTheme(mode); }} title={`Tema: ${txt}`} aria-label={`Tema ${txt}`} aria-pressed={theme === mode}
                                    className={cx('flex-1 grid place-items-center py-1.5 rounded-control hover:text-ink', theme === mode ? 'bg-raised text-ink' : 'text-muted')}>
                                <Icon name={ico} className="w-4 h-4" />
                            </button>
                        ))}
                        <Link href={route('logout')} method="post" as="button" className="flex-1 grid place-items-center py-1.5 rounded-control text-muted hover:text-danger" title="Cerrar sesión" aria-label="Cerrar sesión">
                            <Icon name="logout" className="w-4 h-4" />
                        </Link>
                    </div>
                </div>
            </aside>

            <div className="lg:pl-64 min-h-dvh pb-20 lg:pb-0">{children}</div>

            <nav className="lg:hidden fixed bottom-0 inset-x-0 z-20 bg-surface/95 backdrop-blur border-t border-line pb-[env(safe-area-inset-bottom)]" aria-label="Accesos rápidos">
                <div className="grid grid-cols-4">
                    {nav.filter(([n]) => ['dashboard', 'leads.index', 'conversations.index'].includes(n)).map(([name, label, icon]) => (
                        <Link key={name} href={route(name)} className={cx('relative flex flex-col items-center gap-0.5 py-2 text-[11px]', isOn(name) ? 'text-brand font-semibold' : 'text-muted')}>
                            <Icon name={icon} className="w-5 h-5" />
                            {name === 'conversations.index' ? 'Chats' : label}
                            {name === 'leads.index' && waiting > 0 && <span className="absolute top-1 left-1/2 ml-2 rounded-full px-1.5 text-[10px] bg-pool-soft text-pool">{waiting}</span>}
                        </Link>
                    ))}
                    <button type="button" onClick={() => setMenu(true)} className="flex flex-col items-center gap-0.5 py-2 text-[11px] text-muted"><Icon name="more" className="w-5 h-5" /> Más</button>
                </div>
            </nav>

            <Toasts />
        </>
    );
}
