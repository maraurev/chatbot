import { Head, Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Icon from '../../components/Icon';
import { Button, Card, cx, Empty, Input, Modal, Page } from '../../components/ui';
import { route } from '../../lib/route';

export function SourceOptions({ sources, blank }) {
    return (
        <>
            {blank && <option value="blank">Empezar en blanco</option>}
            <optgroup label="Plantillas base">{sources.base.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}</optgroup>
            {sources.mine.length > 0 && <optgroup label="Mis plantillas">{sources.mine.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}</optgroup>}
        </>
    );
}

export function CatalogModeOptions() {
    return (
        <>
            <option value="none">No tocar mi catálogo e información</option>
            <option value="add">Agregar el catálogo e información de la plantilla</option>
            <option value="replace">Reemplazar mi catálogo e información por los de la plantilla</option>
        </>
    );
}

export default function ProfilesIndex({ profiles, sources, templates }) {
    const [deleting, setDeleting] = useState(null);
    const create = useForm({ name: '', description: '', source: 'blank', catalog_mode: 'none' });
    const save = useForm({ bot_profile_id: profiles[0]?.id ?? '', name: '', description: '', include_catalog: false });
    const imp = useForm({ file: null });

    return (
        <Page title="Perfiles de bot">
            <Head title="Perfiles de bot" />
            <p className="text-sm text-muted mb-4 max-w-4xl">
                Un perfil define cómo responde el bot: tono, saludo, instrucciones, <strong className="text-ink">qué datos del lead pide</strong> y qué parte del catálogo usa.
                Cada línea de WhatsApp usa un perfil y varias líneas pueden compartir el mismo. En <Link href={route('leads.index')} className="link">Leads</Link> hay una pestaña por perfil, con sus propias columnas.
            </p>

            <div className="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
                {profiles.map((p) => (
                    <Card key={p.id} className="p-5 text-sm flex flex-col">
                        <Link href={route('profiles.edit', p.id)} className="font-semibold hover:underline">{p.name}</Link>
                        {p.description && <div className="text-xs text-muted mt-1">{p.description}</div>}
                        <dl className="mt-3 space-y-1 text-xs text-muted">
                            <div>Líneas: {p.lines.join(', ') || 'ninguna'}</div>
                            <div>{p.fields} campos del lead · {p.leads} leads</div>
                            <div>{p.catalog}</div>
                        </dl>
                        <div className="flex flex-wrap gap-3 items-center text-xs mt-auto pt-3 border-t border-line mt-4">
                            <Link href={route('profiles.edit', p.id)} className="link">Configurar</Link>
                            <button type="button" className="text-muted hover:text-ink" onClick={() => router.post(route('profiles.duplicate', p.id))}>Duplicar</button>
                            <button type="button" className="ml-auto font-medium text-danger hover:underline" onClick={() => setDeleting(p)}>Eliminar</button>
                        </div>
                    </Card>
                ))}

                <Card className="p-5 text-sm border-2 border-dashed border-brand/30">
                    <form onSubmit={(e) => { e.preventDefault(); create.post(route('profiles.store')); }} className="space-y-3">
                        <div className="font-semibold">Nuevo perfil</div>
                        <Input form={create} name="name" required maxLength={100} placeholder="Nombre. Ej: Ventas, Soporte, Reclamos" aria-label="Nombre" />
                        <Input form={create} name="description" maxLength={500} placeholder="Descripción (opcional)" aria-label="Descripción" />
                        <Input form={create} name="source" as="select" aria-label="Punto de partida"><SourceOptions sources={sources} blank /></Input>
                        {create.data.source !== 'blank' && <Input form={create} name="catalog_mode" as="select" aria-label="Catálogo de la plantilla"><CatalogModeOptions /></Input>}
                        <Button type="submit" className="w-full" loading={create.processing}>Crear perfil</Button>
                    </form>
                </Card>
            </div>

            <h2 className="font-semibold mb-1 mt-10">Mis plantillas</h2>
            <p className="text-sm text-muted mb-4">Copias guardadas de perfiles. Sirven para crear perfiles nuevos o para llevarlos a otra empresa (exportar / importar).</p>
            <div className="grid lg:grid-cols-3 gap-4 mb-6">
                <Card className="lg:col-span-2 p-5 text-sm">
                    <form onSubmit={(e) => { e.preventDefault(); save.post(route('templates.store'), { preserveScroll: true, onSuccess: () => save.reset('name', 'description') }); }} className="space-y-3">
                        <div className="font-semibold">Guardar un perfil como plantilla</div>
                        <div className="grid md:grid-cols-3 gap-3">
                            <Input form={save} name="bot_profile_id" as="select" aria-label="Perfil">{profiles.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</Input>
                            <Input form={save} name="name" required maxLength={120} placeholder="Nombre de la plantilla" aria-label="Nombre" />
                            <Input form={save} name="description" maxLength={500} placeholder="Descripción (opcional)" aria-label="Descripción" />
                        </div>
                        <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={save.data.include_catalog} onChange={(e) => save.setData('include_catalog', e.target.checked)} /> Incluir el catálogo y la información que usa ese perfil</label>
                        <Button type="submit" loading={save.processing}>Guardar plantilla</Button>
                    </form>
                </Card>
                <Card className="p-5 text-sm">
                    <form onSubmit={(e) => { e.preventDefault(); imp.post(route('templates.import'), { preserveScroll: true, forceFormData: true, onSuccess: () => imp.reset() }); }} className="space-y-3 flex flex-col h-full">
                        <div className="font-semibold">Importar plantilla</div>
                        <p className="text-xs text-muted">Archivo <code>.json</code> exportado desde este sistema.</p>
                        <FilePicker file={imp.data.file} onChange={(f) => imp.setData('file', f)} accept=".json,application/json" />
                        {imp.errors.file && <p className="text-xs text-danger">{imp.errors.file}</p>}
                        <Button type="submit" variant="quiet" className="mt-auto" loading={imp.processing} disabled={!imp.data.file}>Importar</Button>
                    </form>
                </Card>
            </div>

            {templates.length === 0 ? <Card><Empty icon="copy" title="Aún no has guardado plantillas" /></Card> : (
                <div className="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
                    {templates.map((t) => <TemplateCard key={t.id} tpl={t} profiles={profiles} />)}
                </div>
            )}

            {deleting && <DeleteProfileModal profile={deleting} profiles={profiles} onClose={() => setDeleting(null)} />}
        </Page>
    );
}

function TemplateCard({ tpl, profiles }) {
    const [edit, setEdit] = useState(false);
    const [confirm, setConfirm] = useState(null);
    const form = useForm({ name: tpl.name, description: tpl.description ?? '', bot_profile_id: profiles[0]?.id ?? '', include_catalog: tpl.hasCatalog, refresh: false });
    const submit = (refresh) => form.transform((d) => ({ ...d, refresh: refresh ? 1 : 0 })).put(route('templates.update', tpl.id), { preserveScroll: true, onSuccess: () => { setEdit(false); setConfirm(null); } });

    return (
        <Card className="p-5 text-sm flex flex-col">
            {!edit ? (
                <div>
                    <div className="flex items-start gap-2">
                        <div className="font-semibold flex-1">{tpl.name}</div>
                        <Button variant="ghost" size="icon" onClick={() => setEdit(true)} aria-label="Editar plantilla" className="-mt-1 -mr-1"><Icon name="edit" className="w-4 h-4" /></Button>
                    </div>
                    {tpl.description && <div className="text-xs text-muted mt-1">{tpl.description}</div>}
                    <div className="text-xs text-muted mt-2">Campos: {tpl.fields || '—'}</div>
                    <div className="text-xs text-muted">{tpl.hasCatalog ? `Incluye ${tpl.items} ítems y ${tpl.knowledge} entradas de información` : 'Sin catálogo'}</div>
                    <div className="text-[11px] text-muted mt-1">{tpl.updated}{tpl.author && ` · ${tpl.author}`}</div>
                </div>
            ) : (
                <div className="space-y-2">
                    <Input form={form} name="name" required maxLength={120} aria-label="Nombre" />
                    <Input form={form} name="description" as="textarea" rows={2} maxLength={500} placeholder="Descripción" aria-label="Descripción" />
                    <div className="flex gap-2">
                        <Button variant="dark" size="sm" onClick={() => submit(false)} loading={form.processing}>Guardar</Button>
                        <Button variant="quiet" size="sm" onClick={() => setEdit(false)}>Cancelar</Button>
                    </div>
                    <div className="border-t border-line pt-2 mt-2 space-y-2">
                        <div className="text-xs text-muted">¿Reemplazar su contenido con un perfil actual?</div>
                        <Input form={form} name="bot_profile_id" as="select" aria-label="Perfil">{profiles.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</Input>
                        <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={form.data.include_catalog} onChange={(e) => form.setData('include_catalog', e.target.checked)} /> Incluir catálogo e información</label>
                        {confirm ? (
                            <div className="flex items-center gap-2 text-xs">
                                <span>Se sobrescribirá esta plantilla.</span>
                                <Button variant="pool" size="sm" onClick={() => submit(true)}>Sí, actualizar</Button>
                                <button type="button" className="text-muted" onClick={() => setConfirm(null)}>No</button>
                            </div>
                        ) : <Button variant="quiet" size="sm" onClick={() => setConfirm(true)}>Actualizar con ese perfil</Button>}
                    </div>
                </div>
            )}
            <div className="flex justify-between text-xs mt-auto pt-3 border-t border-line mt-4">
                <a href={route('templates.export', tpl.id)} className="link">Exportar</a>
                {confirm === 'delete' ? (
                    <span className="flex gap-2"><button type="button" className="font-semibold text-danger" onClick={() => router.delete(route('templates.destroy', tpl.id), { preserveScroll: true })}>Eliminar</button><button type="button" className="text-muted" onClick={() => setConfirm(null)}>No</button></span>
                ) : <button type="button" className="font-medium text-danger hover:underline" onClick={() => setConfirm('delete')}>Eliminar</button>}
            </div>
        </Card>
    );
}

/** Antes de eliminar, se elige a qué perfil pasan sus líneas y leads. */
function DeleteProfileModal({ profile, profiles, onClose }) {
    const others = profiles.filter((p) => p.id !== profile.id);
    const form = useForm({ target_id: others[0]?.id ?? '' });
    return (
        <Modal open onClose={onClose} title={`Eliminar ${profile.name}`}
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button>
                   <Button variant="danger" disabled={!others.length} loading={form.processing} onClick={() => form.delete(route('profiles.destroy', profile.id), { onSuccess: onClose })}>Eliminar perfil</Button></>}>
            <div className="space-y-4 text-sm">
                {!others.length ? <p>Es el único perfil. Crea otro antes de eliminarlo.</p> : (
                    <>
                        <p>
                            {profile.linesCount > 0 || profile.leads > 0
                                ? <>Lo usan <strong>{profile.linesCount} {profile.linesCount === 1 ? 'línea' : 'líneas'}</strong> y tiene <strong>{profile.leads} leads</strong>. Pasarán al perfil que elijas.</>
                                : 'No lo usa ninguna línea ni tiene leads.'}
                        </p>
                        <Input form={form} name="target_id" as="select" label="Pasar al perfil">
                            {others.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </Input>
                        <p className="text-xs text-muted">Los datos ya capturados en los leads se conservan. Si el otro perfil pide campos distintos, esos datos aparecen en el lead como «otro perfil». El catálogo y la información son de la empresa y no se tocan.</p>
                    </>
                )}
            </div>
        </Modal>
    );
}

/**
 * Selector de archivo propio: botón + arrastrar y soltar. Más confiable que el selector nativo,
 * que en algunos navegadores (o con ciertas extensiones) no abre la ventana al hacer clic.
 */
function FilePicker({ file, onChange, accept }) {
    const ref = useRef(null);
    const [over, setOver] = useState(false);
    const pick = (f) => { if (f) onChange(f); };
    return (
        <div onDragOver={(e) => { e.preventDefault(); setOver(true); }} onDragLeave={() => setOver(false)}
             onDrop={(e) => { e.preventDefault(); setOver(false); pick(e.dataTransfer.files?.[0]); }}
             className={cx('rounded-control border border-dashed px-3 py-3 text-center transition-colors', over ? 'border-brand bg-brand-soft' : 'border-line')}>
            <input ref={ref} type="file" accept={accept} className="sr-only" tabIndex={-1} onChange={(e) => { pick(e.target.files?.[0]); e.target.value = ''; }} />
            <Button variant="quiet" size="sm" onClick={() => ref.current?.click()}><Icon name="upload" className="w-4 h-4" />Elegir archivo</Button>
            <p className="text-xs text-muted mt-1.5 truncate">{file ? file.name : 'o arrástralo aquí'}</p>
        </div>
    );
}
