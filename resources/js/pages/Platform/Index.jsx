import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../../components/Icon';
import Logo from '../../components/Logo';
import Toasts, { toast } from '../../components/Toasts';
import { Button, Card, Chip, cx, Empty, Input, Modal, Toggle } from '../../components/ui';

const fmt = (n) => Number(n ?? 0).toLocaleString('es-PE');
const slugify = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);

/** Panel de AndeanBot: todas las empresas, su consumo y su estado. */
export default function PlatformIndex({ tenants, presets, domain, created }) {
    const { platform, admin } = usePage().props;
    const [creating, setCreating] = useState(false);
    const [showCreated, setShowCreated] = useState(!!created);
    const [toggling, setToggling] = useState(null);
    useEffect(() => setShowCreated(!!created), [created]);

    const active = tenants.filter((t) => t.status === 'active').length;
    const tokens = tenants.reduce((a, t) => a + (t.stats?.tokens ?? 0), 0);
    const requests = tenants.reduce((a, t) => a + (t.stats?.requests ?? 0), 0);

    return (
        <div className="min-h-dvh">
            <Head title="Empresas" />
            <header className="bg-side text-side-ink [--logo-eye:rgb(var(--side))]">
                <div className="max-w-[1400px] mx-auto px-4 sm:px-8 h-16 flex items-center gap-4">
                    <Logo name={platform} markClassName="w-8 h-8 text-side-ink" />
                    <span className="text-side-muted text-sm hidden sm:inline">Panel de la plataforma</span>
                    <span className="flex-1" />
                    <span className="text-sm text-side-muted hidden sm:inline">{admin?.name}</span>
                    <Link href="/admin/logout" method="post" as="button" className="p-2 rounded-control text-side-muted hover:text-side-ink hover:bg-white/8" aria-label="Cerrar sesión" title="Cerrar sesión"><Icon name="logout" className="w-4 h-4" /></Link>
                </div>
            </header>

            <main className="max-w-[1400px] mx-auto px-4 sm:px-8 py-7">
                <div className="flex flex-wrap items-end gap-4 mb-6">
                    <div className="flex-1">
                        <h1 className="text-2xl font-extrabold tracking-tight">Empresas</h1>
                        <p className="text-sm text-muted mt-1">Cada empresa tiene su propia base de datos y entra por su subdominio de {domain}.</p>
                    </div>
                    <Button onClick={() => setCreating(true)}><Icon name="plus" className="w-4 h-4" />Nueva empresa</Button>
                </div>

                <Card className="grid grid-cols-2 md:grid-cols-4 mb-6 [&>div]:p-5 [&>div]:border-line [&>div:nth-child(odd)]:border-r md:[&>div]:border-r md:[&>div:last-child]:border-r-0 [&>div:nth-child(-n+2)]:border-b md:[&>div]:border-b-0">
                    <Stat label="Empresas activas" value={active} note={`${tenants.length} en total`} />
                    <Stat label="Llamadas a la IA este mes" value={fmt(requests)} />
                    <Stat label="Tokens este mes" value={fmt(tokens)} note="base para el cobro" />
                    <Stat label="Leads este mes" value={fmt(tenants.reduce((a, t) => a + (t.stats?.leadsMonth ?? 0), 0))} />
                </Card>

                <Card className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="table-head"><tr><th>Empresa</th><th>Estado</th><th className="text-right!">Usuarios</th><th className="text-right!">Líneas</th><th className="text-right!">Leads (mes)</th><th className="text-right!">IA este mes</th><th>Último mensaje</th><th /></tr></thead>
                        <tbody>
                            {tenants.length === 0 && <tr><td colSpan={8}><Empty icon="users" title="Aún no hay empresas" action={<Button onClick={() => setCreating(true)}>Crear la primera</Button>} /></td></tr>}
                            {tenants.map((t) => (
                                <tr key={t.id} className={cx('[&>td]:px-4 [&>td]:py-3 [&>td]:border-b [&>td]:border-line hover:bg-raised', t.status !== 'active' && 'opacity-60')}>
                                    <td>
                                        <div className="font-semibold">{t.name}</div>
                                        <a href={t.url} target="_blank" rel="noopener" className="text-xs text-muted hover:text-brand inline-flex items-center gap-1">{t.domain}<Icon name="external" className="w-3 h-3" /></a>
                                    </td>
                                    <td>{t.status === 'active' ? <Chip tone="brand">Activa</Chip> : <Chip tone="danger">Suspendida</Chip>}</td>
                                    {t.stats?.error ? <td colSpan={5} className="text-danger text-xs">{t.stats.error}</td> : <>
                                        <td className="text-right tabular-nums">{fmt(t.stats?.users)}</td>
                                        <td className="text-right tabular-nums">{fmt(t.stats?.lines)}</td>
                                        <td className="text-right tabular-nums">{fmt(t.stats?.leadsMonth)} <span className="text-muted">/ {fmt(t.stats?.leads)}</span></td>
                                        <td className="text-right tabular-nums whitespace-nowrap">{fmt(t.stats?.tokens)} tokens<div className="text-xs text-muted">{fmt(t.stats?.requests)} llamadas</div></td>
                                        <td className="text-xs text-muted whitespace-nowrap">{t.stats?.lastMessage ?? 'Sin mensajes'}</td>
                                    </>}
                                    <td className="text-right">
                                        <button type="button" className={cx('text-sm font-medium hover:underline', t.status === 'active' ? 'text-danger' : 'text-brand')} onClick={() => setToggling(t)}>
                                            {t.status === 'active' ? 'Suspender' : 'Reactivar'}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            </main>

            {creating && <CreateModal presets={presets} domain={domain} onClose={() => setCreating(false)} />}
            {showCreated && created && <CreatedModal created={created} onClose={() => setShowCreated(false)} />}
            <Modal open={!!toggling} onClose={() => setToggling(null)} size="sm" title={toggling?.status === 'active' ? 'Suspender empresa' : 'Reactivar empresa'}
                   footer={<><Button variant="quiet" onClick={() => setToggling(null)}>Cancelar</Button>
                       <Button variant={toggling?.status === 'active' ? 'danger' : 'primary'} onClick={() => router.post(`/admin/empresas/${toggling.id}/estado`, {}, { preserveScroll: true, onSuccess: () => setToggling(null) })}>
                           {toggling?.status === 'active' ? 'Suspender' : 'Reactivar'}
                       </Button></>}>
                <p className="text-sm">{toggling?.status === 'active'
                    ? <>El panel de <strong>{toggling?.name}</strong> mostrará «cuenta suspendida» y su bot dejará de responder. Sus datos se conservan.</>
                    : <><strong>{toggling?.name}</strong> vuelve a funcionar con todos sus datos.</>}</p>
            </Modal>
            <Toasts />
        </div>
    );
}
PlatformIndex.layout = null;

function Stat({ label, value, note }) {
    return (
        <div>
            <div className="text-sm text-muted">{label}</div>
            <div className="text-3xl font-extrabold tabular-nums mt-1">{value}</div>
            {note && <div className="text-xs text-muted mt-1">{note}</div>}
        </div>
    );
}

function CreateModal({ presets, domain, onClose }) {
    const form = useForm({ name: '', slug: '', admin_name: '', admin_email: '', preset: presets[0]?.value ?? '', samples: false });
    const [slugTouched, setSlugTouched] = useState(false);
    return (
        <Modal open onClose={onClose} title="Nueva empresa" size="lg"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button type="submit" form="tenant-form" loading={form.processing}>Crear empresa</Button></>}>
            <form id="tenant-form" onSubmit={(e) => { e.preventDefault(); form.post('/admin/empresas', { preserveScroll: true, onSuccess: onClose }); }} className="space-y-4">
                <div className="grid md:grid-cols-2 gap-4">
                    <Input form={form} name="name" label="Nombre de la empresa" required placeholder="PDMaquinaria"
                           onChange={(e) => form.setData((d) => ({ ...d, name: e.target.value, slug: slugTouched ? d.slug : slugify(e.target.value) }))} />
                    <div>
                        <Input form={form} name="slug" label="Subdominio" required placeholder="pdmaquinaria"
                               onChange={(e) => { setSlugTouched(true); form.setData('slug', slugify(e.target.value)); }} />
                        <p className="hint">Entrará por <strong className="text-ink">{form.data.slug || 'subdominio'}.{domain}</strong></p>
                    </div>
                    <Input form={form} name="admin_name" label="Nombre del administrador" required />
                    <Input form={form} name="admin_email" type="email" label="Correo del administrador" required hint="Con este correo ingresará a su panel." />
                </div>
                <Input form={form} name="preset" as="select" label="Rubro" hint="Define el perfil inicial del bot: tono, instrucciones y qué datos pide.">
                    <option value="">Genérico (sin plantilla)</option>
                    {presets.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
                </Input>
                {form.data.preset && <Toggle checked={form.data.samples} onChange={(v) => form.setData('samples', v)} label="Cargar catálogo e información de ejemplo" hint="Útil para una demo; la empresa luego los reemplaza con sus datos." />}
                <p className="text-xs text-muted">Se crea su base de datos, sus tablas, una línea de WhatsApp sin conectar y el administrador con una contraseña aleatoria que verás al terminar.</p>
            </form>
        </Modal>
    );
}

function CreatedModal({ created, onClose }) {
    const text = `Panel de ${created.name}\n${created.url}\nUsuario: ${created.email}\nContraseña: ${created.password}`;
    return (
        <Modal open onClose={onClose} title="Empresa creada" size="md"
               footer={<><Button variant="quiet" onClick={() => { navigator.clipboard?.writeText(text); toast('Datos copiados'); }}><Icon name="copy" className="w-4 h-4" />Copiar</Button><Button onClick={onClose}>Listo</Button></>}>
            <div className="space-y-3 text-sm">
                <p>Envía estos datos al administrador de <strong>{created.name}</strong>. La contraseña no se volverá a mostrar; al entrar debe cambiarla y activar el doble factor.</p>
                <dl className="rounded-panel border border-line bg-raised p-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                    <dt className="text-muted">Panel</dt><dd><a href={created.url} target="_blank" rel="noopener" className="link break-all">{created.url}</a></dd>
                    <dt className="text-muted">Usuario</dt><dd className="font-mono">{created.email}</dd>
                    <dt className="text-muted">Contraseña</dt><dd className="font-mono select-all">{created.password}</dd>
                </dl>
            </div>
        </Modal>
    );
}
