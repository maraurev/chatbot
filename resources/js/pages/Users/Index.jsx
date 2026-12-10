import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import { Button, Card, cx, Input, Modal, Page, Toggle } from '../../components/ui';
import { route } from '../../lib/route';

export default function UsersIndex({ users, modules, lines }) {
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const blank = { id: null, name: '', email: '', role: 'usuario', active: true, permissions: ['leads', 'conversations'], lines: [] };

    return (
        <Page title="Usuarios" actions={<Button size="sm" onClick={() => setEditing(blank)}><Icon name="plus" className="w-4 h-4" />Nuevo usuario</Button>}>
            <Head title="Usuarios" />
            <p className="text-sm text-muted mb-4">Los <strong className="text-ink">administradores</strong> acceden a todo, incluido este módulo. A los <strong className="text-ink">usuarios</strong> les eliges a qué módulos pueden entrar. Todos pueden ver el Inicio y editar su propio perfil.</p>
            <Card className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="table-head"><tr><th>Usuario</th><th>Rol</th><th>Líneas</th><th>Módulos</th><th>Estado</th><th>Último ingreso</th><th /></tr></thead>
                    <tbody>
                        {users.map((u) => (
                            <tr key={u.id} className={cx('hover:bg-raised [&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line', !u.active && 'opacity-60')}>
                                <td><div className="font-medium">{u.name} {u.me && <span className="text-xs text-muted">(tú)</span>}</div><div className="text-xs text-muted">{u.email}</div></td>
                                <td><span className={cx('text-xs rounded-full px-2 py-0.5', u.isAdmin ? 'bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300' : 'bg-raised text-ink')}>{u.roleLabel}</span></td>
                                <td className="text-xs text-muted">{u.lineNames.join(', ') || '—'}</td>
                                <td className="text-xs text-muted max-w-xs">{u.isAdmin ? 'Todos' : u.permissions.map((m) => modules[m] ?? m).join(', ') || 'Solo Inicio'}</td>
                                <td>{u.active ? <span className="text-brand">Activo</span> : <span className="text-muted">Desactivado</span>}</td>
                                <td className="text-xs text-muted">{u.lastLogin}</td>
                                <td className="text-right whitespace-nowrap">
                                    <button type="button" className="link" onClick={() => setEditing(u)}>Editar</button>
                                    {!u.me && <button type="button" className="ml-3 font-medium text-danger hover:underline" onClick={() => setDeleting(u)}>Eliminar</button>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>

            {editing && <UserModal user={editing} modules={modules} lines={lines} onClose={() => setEditing(null)} />}
            <Modal open={!!deleting} onClose={() => setDeleting(null)} title="Eliminar usuario" size="sm"
                   footer={<><Button variant="quiet" onClick={() => setDeleting(null)}>Cancelar</Button><Button variant="danger" onClick={() => router.delete(route('users.destroy', deleting.id), { preserveScroll: true, onSuccess: () => setDeleting(null) })}>Eliminar</Button></>}>
                <p className="text-sm">¿Eliminar a <strong>{deleting?.name}</strong>? Sus leads y conversaciones vuelven a la bolsa.</p>
            </Modal>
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
