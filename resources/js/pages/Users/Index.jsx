import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Icon from '../../components/Icon';
import { Button, Card, Chip, cx, Input, Modal, Page, Toggle } from '../../components/ui';
import { route } from '../../lib/route';

export default function UsersIndex({ users, modules, lines }) {
    const [editing, setEditing] = useState(null);
    const [action, setAction] = useState(null); // { user, kind: 'delete' | 'disconnect' | 'block' | 'two-factor' }
    const blank = { id: null, name: '', email: '', role: 'usuario', active: true, permissions: ['leads', 'conversations'], lines: [] };

    return (
        <Page title="Usuarios" actions={<Button size="sm" onClick={() => setEditing(blank)}><Icon name="plus" className="w-4 h-4" />Nuevo usuario</Button>}>
            <Head title="Usuarios" />
            <p className="text-sm text-muted mb-4">Los <strong className="text-ink">administradores</strong> acceden a todo, incluido este módulo. A los <strong className="text-ink">usuarios</strong> les eliges a qué módulos pueden entrar. Todos pueden ver el Inicio y editar su propio perfil.</p>
            <Card className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="table-head"><tr><th>Usuario</th><th>Rol</th><th>Líneas</th><th>Módulos</th><th>Acceso</th><th>Sesiones</th><th /></tr></thead>
                    <tbody>
                        {users.map((u) => (
                            <tr key={u.id} className={cx('hover:bg-raised [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line', !u.active && 'opacity-60')}>
                                <td><div className="font-medium">{u.name} {u.me && <span className="text-xs text-muted">(tú)</span>}</div><div className="text-xs text-muted">{u.email}</div></td>
                                <td><span className={cx('text-xs rounded-full px-2 py-0.5', u.isAdmin ? 'bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300' : 'bg-raised text-ink')}>{u.roleLabel}</span></td>
                                <td className="text-xs text-muted">{u.lineNames.join(', ') || '—'}</td>
                                <td className="text-xs text-muted max-w-xs">{u.isAdmin ? 'Todos' : u.permissions.map((m) => modules[m] ?? m).join(', ') || 'Solo Inicio'}</td>
                                <td>
                                    <div className="flex flex-wrap gap-1">
                                        {u.active ? <Chip tone="brand">Activo</Chip> : <Chip tone="danger">Bloqueado</Chip>}
                                        {u.twoFactor ? <Chip tone="brand" title="Ingresa con contraseña y código de su celular"><Icon name="check" className="w-3 h-3" />Doble factor</Chip> : <Chip title="Ingresa solo con contraseña">Solo contraseña</Chip>}
                                    </div>
                                </td>
                                <td className="text-xs text-muted whitespace-nowrap">
                                    {u.sessions > 0 ? <><span className="text-ink font-medium">{u.sessions} abierta{u.sessions > 1 ? 's' : ''}</span><br />activo {u.lastSeen}</> : <>Sin sesiones<br />último ingreso: {u.lastLogin}</>}
                                </td>
                                <td className="text-right whitespace-nowrap">
                                    <button type="button" className="link mr-2" onClick={() => setEditing(u)}>Editar</button>
                                    {!u.me && <RowMenu user={u} onPick={(kind) => setAction({ user: u, kind })} />}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>

            {editing && <UserModal user={editing} modules={modules} lines={lines} onClose={() => setEditing(null)} />}
            {action && <ActionModal {...action} onClose={() => setAction(null)} />}
        </Page>
    );
}

function UserModal({ user, modules, lines, onClose }) {
    const form = useForm({ name: user.name, email: user.email, password: '', password_confirmation: '', role: user.role, permissions: user.permissions, lines: user.lines, active: user.active });
    const toggle = (key, v) => form.setData(key, form.data[key].includes(v) ? form.data[key].filter((x) => x !== v) : [...form.data[key], v]);
    const submit = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        user.id ? form.put(route('users.update', user.id), opts) : form.post(route('users.store'), opts);
    };

    return (
        <Modal open onClose={onClose} title={user.id ? `Editar ${user.name}` : 'Nuevo usuario'} size="lg"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button type="submit" form="user-form" loading={form.processing}>Guardar</Button></>}>
            <form id="user-form" onSubmit={submit} className="space-y-5">
                <div className="grid md:grid-cols-2 gap-4">
                    <Input form={form} name="name" label="Nombre" required />
                    <Input form={form} name="email" type="email" label="Correo (para ingresar)" required />
                    <Input form={form} name="password" type="password" autoComplete="new-password" minLength={8} label="Contraseña" required={!user.id}
                           placeholder={user.id ? 'Déjala vacía para no cambiarla' : 'Mínimo 8 caracteres'} />
                    <Input form={form} name="password_confirmation" type="password" autoComplete="new-password" label="Repetir contraseña" />
                </div>

                <div>
                    <div className="label">Rol</div>
                    <div className="grid md:grid-cols-2 gap-3">
                        {[['usuario', 'Usuario', 'Solo entra a los módulos que marques abajo.'], ['admin', 'Administrador', 'Acceso total, incluida la gestión de usuarios.']].map(([v, l, h]) => (
                            <label key={v} className={cx('border rounded-control p-3 cursor-pointer flex gap-3 text-sm', form.data.role === v ? 'border-brand bg-brand-soft' : 'border-line')}>
                                <input type="radio" name="role" value={v} checked={form.data.role === v} onChange={() => form.setData('role', v)} />
                                <span><span className="font-medium block">{l}</span><span className="text-xs text-muted">{h}</span></span>
                            </label>
                        ))}
                    </div>
                </div>

                {form.data.role === 'usuario' && (
                    <div>
                        <div className="flex items-center justify-between mb-2">
                            <span className="label mb-0!">Módulos permitidos</span>
                            <span className="text-xs space-x-3">
                                <button type="button" className="link" onClick={() => form.setData('permissions', Object.keys(modules))}>Marcar todos</button>
                                <button type="button" className="text-muted hover:underline" onClick={() => form.setData('permissions', [])}>Ninguno</button>
                            </span>
                        </div>
                        <div className="grid md:grid-cols-2 gap-2">
                            {Object.entries(modules).map(([k, l]) => (
                                <label key={k} className="flex items-center gap-2 border border-line rounded-control px-3 py-2 hover:bg-raised cursor-pointer text-sm">
                                    <input type="checkbox" checked={form.data.permissions.includes(k)} onChange={() => toggle('permissions', k)} /> {l}
                                </label>
                            ))}
                        </div>
                        <p className="text-xs text-muted mt-2">Ejemplo de vendedor: Leads y Conversaciones. «Configuración» da acceso a las API keys: dalo solo a personas de confianza.</p>
                    </div>
                )}

                <div>
                    <div className="label">Líneas de WhatsApp que atiende</div>
                    <p className="text-xs text-muted mb-2">Verá la bolsa de leads de estas líneas y podrá tomarlos. Los administradores ven todas las líneas igual.</p>
                    {lines.length === 0 ? <p className="text-xs text-muted">Aún no hay líneas. Créalas en <Link href={route('lines.index')} className="link">Líneas WhatsApp</Link>.</p> : (
                        <div className="grid md:grid-cols-2 gap-2">
                            {lines.map((l) => (
                                <label key={l.id} className="flex items-center gap-2 border border-line rounded-control px-3 py-2 hover:bg-raised cursor-pointer text-sm">
                                    <input type="checkbox" checked={form.data.lines.includes(l.id)} onChange={() => toggle('lines', l.id)} />
                                    {l.name} {l.display_phone && <span className="text-xs text-muted">{l.display_phone}</span>}
                                </label>
                            ))}
                        </div>
                    )}
                </div>

                <Toggle checked={form.data.active} onChange={(v) => form.setData('active', v)} label="Usuario activo" hint="Si lo desactivas no podrá ingresar." />
            </form>
        </Modal>
    );
}

/** Acciones de seguridad sobre un usuario. */
function RowMenu({ user, onPick }) {
    const [open, setOpen] = useState(null); // posición del menú (fijo, para que la tabla no lo recorte)
    const ref = useRef(null);
    useEffect(() => {
        if (!open) return;
        const close = (e) => !ref.current?.contains(e.target) && setOpen(null);
        const off = () => setOpen(null);
        document.addEventListener('mousedown', close);
        window.addEventListener('scroll', off, true);
        window.addEventListener('resize', off);
        return () => { document.removeEventListener('mousedown', close); window.removeEventListener('scroll', off, true); window.removeEventListener('resize', off); };
    }, [open]);
    const toggle = (e) => {
        if (open) return setOpen(null);
        const r = e.currentTarget.getBoundingClientRect();
        const below = window.innerHeight - r.bottom > 200;
        setOpen({ right: window.innerWidth - r.right, ...(below ? { top: r.bottom + 4 } : { bottom: window.innerHeight - r.top + 4 }) });
    };
    const items = [
        ['disconnect', 'Cerrar sus sesiones', 'logout'],
        ['block', user.active ? 'Bloquear acceso' : 'Desbloquear acceso', user.active ? 'pause' : 'play'],
        user.twoFactor && ['two-factor', 'Quitar doble factor', 'phone'],
        ['delete', 'Eliminar usuario', 'trash'],
    ].filter(Boolean);
    return (
        <span ref={ref} className="relative inline-block">
            <button type="button" onClick={toggle} className="p-1.5 rounded-control text-muted hover:text-ink hover:bg-raised align-middle" aria-haspopup="menu" aria-expanded={!!open} aria-label={`Más acciones para ${user.name}`}>
                <Icon name="more" className="w-4 h-4" />
            </button>
            {open && (
                <div role="menu" style={{ position: 'fixed', ...open }} className="z-50 w-56 bg-surface border border-line rounded-control shadow-pop py-1 text-left">
                    {items.map(([kind, label, icon]) => (
                        <button key={kind} type="button" role="menuitem" onClick={() => { setOpen(null); onPick(kind); }}
                                className={cx('w-full flex items-center gap-2.5 px-3 py-2 text-sm hover:bg-raised', kind === 'delete' && 'text-danger')}>
                            <Icon name={icon} className="w-4 h-4" />{label}
                        </button>
                    ))}
                </div>
            )}
        </span>
    );
}

const ACTIONS = {
    disconnect: {
        title: 'Cerrar sus sesiones',
        text: (u) => <>Se cerrará la sesión de <strong>{u.name}</strong> en todos sus dispositivos{u.sessions ? ` (${u.sessions} abierta${u.sessions > 1 ? 's' : ''})` : ''}. Podrá volver a ingresar con su contraseña.</>,
        button: 'Cerrar sesiones', variant: 'dark', method: 'post', route: 'users.disconnect',
    },
    block: {
        title: (u) => (u.active ? 'Bloquear acceso' : 'Desbloquear acceso'),
        text: (u) => (u.active
            ? <><strong>{u.name}</strong> saldrá del panel al instante y no podrá ingresar hasta que lo desbloquees. Sus leads y chats se mantienen.</>
            : <><strong>{u.name}</strong> podrá volver a ingresar con su contraseña.</>),
        button: (u) => (u.active ? 'Bloquear' : 'Desbloquear'), variant: (u) => (u.active ? 'danger' : 'primary'), method: 'post', route: 'users.block',
    },
    'two-factor': {
        title: 'Quitar doble factor',
        text: (u) => <>Úsalo si <strong>{u.name}</strong> perdió su celular o sus códigos. Podrá ingresar solo con su contraseña y luego volver a activarlo en «Mi perfil». También se cerrarán sus sesiones.</>,
        button: 'Quitar doble factor', variant: 'danger', method: 'delete', route: 'users.two-factor',
    },
    delete: {
        title: 'Eliminar usuario',
        text: (u) => <>¿Eliminar a <strong>{u.name}</strong>? Sus leads y conversaciones vuelven a la bolsa. No se puede deshacer.</>,
        button: 'Eliminar', variant: 'danger', method: 'delete', route: 'users.destroy',
    },
};

function ActionModal({ user, kind, onClose }) {
    const a = ACTIONS[kind];
    const val = (x) => (typeof x === 'function' ? x(user) : x);
    const [busy, setBusy] = useState(false);
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose };
    const run = () => (a.method === 'delete' ? router.delete(route(a.route, user.id), opts) : router.post(route(a.route, user.id), {}, opts));
    return (
        <Modal open onClose={onClose} title={val(a.title)} size="sm"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button variant={val(a.variant)} loading={busy} onClick={run}>{val(a.button)}</Button></>}>
            <p className="text-sm">{a.text(user)}</p>
        </Modal>
    );
}
