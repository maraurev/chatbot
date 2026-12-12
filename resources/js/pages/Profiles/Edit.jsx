import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import { flatten } from '../../components/CategoryTree';
import SaveBar from '../../components/SaveBar';
import { Button, Card, cx, Input, Modal, Page, Toggle } from '../../components/ui';
import { route } from '../../lib/route';
import { CatalogModeOptions, SourceOptions } from './Index';

export default function ProfileEdit({ profile, fields, categoryTree, knowledge, sources, catalogModes, knowledgeModes, fieldTypes }) {
    const form = useForm({
        name: profile.name ?? '', description: profile.description ?? '', tone: profile.tone ?? '', welcome: profile.welcome ?? '',
        instructions: profile.instructions ?? '', fallback_message: profile.fallback_message ?? '',
        catalog_mode: profile.catalog_mode, catalog_categories: profile.catalog_categories,
        knowledge_mode: profile.knowledge_mode, knowledge_ids: profile.knowledge_ids,
        use_client_profile: !!profile.use_client_profile,
    });
    const submit = (onSuccess) => form.put(route('profiles.update', profile.id), { preserveScroll: true, onSuccess });
    const toggle = (key, v) => form.setData(key, form.data[key].includes(v) ? form.data[key].filter((x) => x !== v) : [...form.data[key], v]);

    return (
        <Page title={`Perfil: ${profile.name}`} back={route('profiles.index')}>
            <Head title={profile.name} />
            <p className="text-sm text-muted mb-4">
                Usado por: {profile.lines.join(', ') || 'ninguna línea todavía'}.{' '}
                {profile.lines.length === 0 && <>Asígnalo en <Link href={route('lines.index')} className="link">Líneas WhatsApp</Link>. </>}
                Prueba los cambios en el <Link href={route('simulator.index')} className="link">Simulador</Link> eligiendo una línea con este perfil.
            </p>

            <div className="grid 2xl:grid-cols-2 gap-6 max-w-4xl 2xl:max-w-none">
                <Card className="p-6 h-fit">
                    <form onSubmit={(e) => { e.preventDefault(); submit(() => form.setDefaults()); }} className="space-y-4">
                        <div className="font-semibold">Cómo responde el bot</div>
                        <div className="grid md:grid-cols-2 gap-3">
                            <Input form={form} name="name" label="Nombre" required />
                            <Input form={form} name="description" label="Descripción" />
                        </div>
                        <Input form={form} name="tone" label="Tono" placeholder="amable, cercano y profesional" />
                        <Input form={form} name="welcome" label="Saludo de bienvenida" />
                        <Input form={form} name="instructions" as="textarea" rows={9} label="Instrucciones" inputClassName="font-mono text-xs!"
                               hint="Qué hace esta línea, cómo recomendar, qué preguntar, qué no prometer, cuándo derivar a un asesor. Una por línea." />
                        <Input form={form} name="fallback_message" label="Mensaje si falla la IA" placeholder="Disculpa, tuve un problema técnico. Un asesor te responderá en breve." />

                        <div className="border-t border-line pt-4 space-y-2">
                            <Input form={form} name="catalog_mode" as="select" label="Catálogo que usa" hint="Ej.: una línea de Reclamos no necesita precios → «No usa catálogo».">
                                {Object.entries(catalogModes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                            </Input>
                            {form.data.catalog_mode === 'categories' && (
                                <div className="rounded-control border border-line p-2 max-h-72 overflow-y-auto scroll-thin">
                                    {categoryTree.length === 0 && <p className="text-xs text-muted p-1">Tu catálogo aún no tiene categorías.</p>}
                                    {flatten(categoryTree).map((c) => {
                                        const parentChosen = flatten(categoryTree).some((p) => form.data.catalog_categories.includes(p.id) && c.path.startsWith(p.path + ' > '));
                                        return (
                                            <label key={c.id} className={cx('flex items-center gap-2 text-sm py-1 rounded hover:bg-raised', parentChosen && 'text-muted')} style={{ paddingLeft: 6 + c.depth * 18 }}>
                                                <input type="checkbox" checked={form.data.catalog_categories.includes(c.id) || parentChosen} disabled={parentChosen} onChange={() => toggle('catalog_categories', c.id)} />
                                                <span className="flex-1">{c.name}</span>
                                                <span className="text-xs text-muted tabular-nums pr-1">{c.count}</span>
                                            </label>
                                        );
                                    })}
                                    <p className="text-xs text-muted px-1 pt-2">Al marcar una categoría se incluyen todas sus subcategorías.</p>
                                </div>
                            )}
                        </div>
                        <div className="space-y-2">
                            <Input form={form} name="knowledge_mode" as="select" label="Información que usa">
                                {Object.entries(knowledgeModes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                            </Input>
                            {form.data.knowledge_mode === 'selected' && (
                                <div className="space-y-1">
                                    {knowledge.length === 0 && <p className="text-xs text-muted">Aún no hay entradas en Información.</p>}
                                    {knowledge.map((k) => <label key={k.id} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.knowledge_ids.includes(k.id)} onChange={() => toggle('knowledge_ids', k.id)} /> {k.title}</label>)}
                                </div>
                            )}
                        </div>
                        <div className="sm:col-span-2 rounded-control border border-line p-4">
                            <Toggle checked={form.data.use_client_profile} onChange={(v) => form.setData('use_client_profile', v)}
                                    label="Usar la ficha del cliente al atender"
                                    hint="Con clientes guardados, el bot ve sus datos (las columnas que el bot puede ver), cuántas atenciones tuvo, cuántas concretó, sus reclamos y su calificación. Nunca se lo menciona al cliente; las notas internas del equipo no se le envían." />
                        </div>
                    </form>
                    <SaveBar form={form} submit={submit} label="Cambios sin guardar en el perfil" />
                </Card>

                <div className="space-y-6">
                    <Fields profile={profile} fields={fields} fieldTypes={fieldTypes} />
                    <ApplyTemplate profile={profile} sources={sources} />
                </div>
            </div>
        </Page>
    );
}

function Fields({ profile, fields, fieldTypes }) {
    const add = useForm({ label: '', type: 'string', ai_hint: '', required: false, active: true });
    return (
        <Card className="p-6 text-sm">
            <div className="font-semibold mb-1">Datos que el bot pide en esta línea</div>
            <p className="text-xs text-muted mb-3">Son las columnas de la pestaña de este perfil en Leads. Además, el bot siempre captura <strong>nombre</strong>, <strong>interés/motivo</strong> y un <strong>resumen</strong>.</p>
            <div className="space-y-3">
                {fields.length === 0 && <p className="text-muted py-4 text-center">Este perfil todavía no pide datos adicionales. Agrega el primero abajo.</p>}
                {fields.map((f) => <FieldRow key={f.id} profile={profile} field={f} fieldTypes={fieldTypes} />)}
            </div>
            <form onSubmit={(e) => { e.preventDefault(); add.post(route('profiles.fields.store', profile.id), { preserveScroll: true, onSuccess: () => add.reset() }); }}
                  className="mt-4 grid sm:grid-cols-2 md:grid-cols-[1.4fr_0.8fr_1.4fr_auto] gap-2 items-end border-t border-line pt-4">
                <Input form={add} name="label" label="Nuevo campo" required placeholder="Ej. Número de pedido" />
                <Input form={add} name="type" as="select" label="Tipo">{Object.entries(fieldTypes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Input>
                <Input form={add} name="ai_hint" label="Indicación (opcional)" />
                <div className="flex items-center gap-2">
                    <label className="flex items-center gap-1 text-xs"><input type="checkbox" checked={add.data.required} onChange={(e) => add.setData('required', e.target.checked)} /> Oblig.</label>
                    <Button type="submit" loading={add.processing}><Icon name="plus" className="w-4 h-4" />Agregar</Button>
                </div>
            </form>
        </Card>
    );
}

function FieldRow({ profile, field, fieldTypes }) {
    const form = useForm({ label: field.label, type: field.type, ai_hint: field.ai_hint ?? '', required: field.required, active: field.active, sort: field.sort });
    const [confirm, setConfirm] = useState(false);
    return (
        <div className={cx('rounded-control border border-line p-3', !form.data.active && 'opacity-60')}>
            <div className="grid sm:grid-cols-[1.4fr_0.8fr] gap-2">
                <Input form={form} name="label" label={<>Etiqueta <span className="font-normal text-muted">({field.key})</span></>} />
                <Input form={form} name="type" as="select" label="Tipo">{Object.entries(fieldTypes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Input>
            </div>
            <Input form={form} name="ai_hint" label="Indicación para la IA" placeholder="Opcional. Ej.: contar adultos y niños" className="mt-2" />
            <div className="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.required} onChange={(e) => form.setData('required', e.target.checked)} /> Obligatorio</label>
                <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Activo</label>
                <label className="flex items-center gap-2">Orden <input type="number" value={form.data.sort} onChange={(e) => form.setData('sort', e.target.value)} className="w-16 py-1!" /></label>
                <span className="flex-1" />
                {confirm ? (
                    <span className="flex items-center gap-2 text-xs">
                        <button type="button" className="font-semibold text-danger" onClick={() => router.delete(route('profiles.fields.destroy', [profile.id, field.id]), { preserveScroll: true })}>Eliminar campo</button>
                        <button type="button" className="text-muted" onClick={() => setConfirm(false)}>No</button>
                    </span>
                ) : <button type="button" className="text-sm font-medium text-danger hover:underline" onClick={() => setConfirm(true)}>Eliminar</button>}
                <Button variant="quiet" size="sm" disabled={!form.isDirty} loading={form.processing} onClick={() => form.put(route('profiles.fields.update', [profile.id, field.id]), { preserveScroll: true })}>Guardar campo</Button>
            </div>
        </div>
    );
}

function ApplyTemplate({ profile, sources }) {
    const form = useForm({ source: sources.base[0]?.value ?? '', catalog_mode: 'none' });
    const [confirm, setConfirm] = useState(false);
    return (
        <Card className="p-6 text-sm space-y-3">
            <div className="font-semibold">Reemplazar con una plantilla</div>
            <div className="grid md:grid-cols-2 gap-3">
                <Input form={form} name="source" as="select" aria-label="Plantilla"><SourceOptions sources={sources} /></Input>
                <Input form={form} name="catalog_mode" as="select" aria-label="Catálogo"><CatalogModeOptions /></Input>
            </div>
            <Button variant="quiet" onClick={() => setConfirm(true)}>Aplicar a este perfil</Button>
            <Modal open={confirm} onClose={() => setConfirm(false)} title="Aplicar plantilla" size="sm"
                   footer={<><Button variant="quiet" onClick={() => setConfirm(false)}>Cancelar</Button><Button loading={form.processing} onClick={() => form.post(route('profiles.apply', profile.id), { preserveScroll: true, onSuccess: () => setConfirm(false) })}>Aplicar</Button></>}>
                <p className="text-sm">Se reemplazarán el tono, las instrucciones y los campos de este perfil. Sus líneas y leads se mantienen.</p>
            </Modal>
        </Card>
    );
}
