import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from './Icon';
import { Button, cx, Field, Modal, Toggle } from './ui';
import { route } from '../lib/route';

const SOURCES = {
    manual: 'Escrito por tu equipo',
    lead: 'Tomado de sus pedidos',
    chat: 'Detectado en sus mensajes',
    ia: 'Detectado por la IA: revísalo',
};

/** Valor de una columna; lo detectado lleva un punto para saber que no lo escribió una persona. */
export function FieldValue({ field, entry }) {
    if (!entry) return <span className="text-muted">—</span>;
    const v = field.type === 'date' ? new Date(entry.value + 'T00:00').toLocaleDateString('es-PE') : entry.value;
    return (
        <span className="inline-flex items-center gap-1.5 max-w-full" title={SOURCES[entry.src]}>
            <span className="truncate">{v}</span>
            {entry.src !== 'manual' && <span className={cx('w-1.5 h-1.5 rounded-full shrink-0', entry.src === 'ia' ? 'bg-violet-500' : 'bg-sky-500')} aria-label={SOURCES[entry.src]} />}
        </span>
    );
}

const inputType = { number: 'number', date: 'date', email: 'email', phone: 'tel' };

/** Ficha editable de un contacto en una pestaña, con "Detectar con IA". */
export function ClientDataCard({ contactId, typeId, data, fields, title = 'Ficha' }) {
    const client = { id: contactId, data };
    const initial = () => Object.fromEntries(fields.map((f) => [f.key, client.data[f.key]?.value ?? '']));
    const form = useForm({ data: initial() });
    const [detecting, setDetecting] = useState(false);
    useEffect(() => { if (!form.isDirty) form.setData('data', initial()); }, [JSON.stringify(client.data)]);

    const set = (k, v) => form.setData('data', { ...form.data.data, [k]: v });
    const save = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, type_id: typeId }));
        form.put(route('clients.data', client.id), { preserveScroll: true, onSuccess: () => form.setDefaults() });
    };
    const detect = () => {
        setDetecting(true);
        router.post(route('clients.detect', client.id), { type_id: typeId }, { preserveScroll: true, onFinish: () => setDetecting(false) });
    };
    const empty = fields.some((f) => !client.data[f.key]);

    if (!fields.length) return <p className="text-sm text-muted">Esta pestaña aún no tiene columnas. Un administrador puede agregarlas con el botón Columnas.</p>;
    return (
        <form onSubmit={save} className="space-y-3">
            <div className="flex items-center gap-2">
                <h3 className="font-semibold flex-1">{title}</h3>
                {empty && <Button variant="quiet" size="sm" onClick={detect} loading={detecting} title="La IA lee la conversación y completa las columnas vacías"><Icon name="sparkles" className="w-3.5 h-3.5" />Detectar con IA</Button>}
            </div>
            {fields.map((f) => {
                const entry = client.data[f.key];
                return (
                    <Field key={f.id} label={f.label} error={form.errors[`data.${f.key}`]}
                           hint={entry && entry.src !== 'manual' && form.data.data[f.key] === entry.value ? SOURCES[entry.src] : null}>
                        {(id) => f.type === 'select' ? (
                            <select id={id} value={form.data.data[f.key]} onChange={(e) => set(f.key, e.target.value)} className="w-full">
                                <option value="">—</option>
                                {(f.options ?? []).map((o) => <option key={o}>{o}</option>)}
                            </select>
                        ) : (
                            <input id={id} type={inputType[f.type] ?? 'text'} inputMode={f.type === 'document' ? 'numeric' : undefined}
                                   value={form.data.data[f.key]} onChange={(e) => set(f.key, e.target.value)} className="w-full"
                                   placeholder={f.type === 'document' ? 'RUC (11) o DNI (8)' : ''} />
                        )}
                    </Field>
                );
            })}
            {form.isDirty && (
                <div className="flex justify-end gap-2">
                    <Button variant="quiet" size="sm" onClick={() => form.setData('data', initial())}>Descartar</Button>
                    <Button size="sm" type="submit" loading={form.processing}>Guardar ficha</Button>
                </div>
            )}
        </form>
    );
}

/** Clientes › Columnas (solo administradores): crear, renombrar, ordenar y borrar columnas de la ficha. */
export default function ColumnsModal({ open, onClose, fields, types, typeId, typeName }) {
    const [editing, setEditing] = useState(null); // null | 'new' | campo
    const [removing, setRemoving] = useState(null);
    useEffect(() => { if (!open) { setEditing(null); setRemoving(null); } }, [open]);

    const move = (f, dir) => router.post(route('client-fields.move', f.id), { dir }, { preserveScroll: true, preserveState: true });

    return (
        <Modal open={open} onClose={onClose} title={`Columnas de ${typeName}`}
               footer={<Button variant="quiet" onClick={onClose}>Listo</Button>}>
            <div className="space-y-4 text-sm">
                <p className="text-muted">Cada pestaña tiene sus propias columnas. Correo, RUC/DNI y teléfono se completan solos desde sus pedidos y mensajes; las demás, a mano o con «Detectar con IA» en la ficha.</p>
                {editing ? (
                    <ColumnForm field={editing === 'new' ? null : editing} types={types} typeId={typeId} onDone={() => setEditing(null)} />
                ) : (
                    <>
                        <ul className="divide-y divide-line border border-line rounded-control">
                            {fields.length === 0 && <li className="px-3 py-4 text-muted text-center">Aún no hay columnas.</li>}
                            {fields.map((f, i) => (
                                <li key={f.id} className="flex items-center gap-2 px-3 py-2">
                                    <div className="flex-1 min-w-0">
                                        <div className="font-medium truncate">{f.label}</div>
                                        <div className="text-xs text-muted">{types[f.type]}{f.visible_to_bot ? ' · el bot la ve' : ' · solo el equipo'}</div>
                                    </div>
                                    <button type="button" disabled={i === 0} onClick={() => move(f, 'up')} className="p-1 text-muted hover:text-ink disabled:opacity-30" aria-label={`Subir ${f.label}`}><Icon name="chevron" className="w-4 h-4 rotate-180" /></button>
                                    <button type="button" disabled={i === fields.length - 1} onClick={() => move(f, 'down')} className="p-1 text-muted hover:text-ink disabled:opacity-30" aria-label={`Bajar ${f.label}`}><Icon name="chevron" className="w-4 h-4" /></button>
                                    <button type="button" onClick={() => setEditing(f)} className="p-1 text-muted hover:text-ink" aria-label={`Editar ${f.label}`}><Icon name="edit" className="w-4 h-4" /></button>
                                    <button type="button" onClick={() => setRemoving(f)} className="p-1 text-muted hover:text-danger" aria-label={`Eliminar ${f.label}`}><Icon name="trash" className="w-4 h-4" /></button>
                                </li>
                            ))}
                        </ul>
                        {removing && (
                            <div className="rounded-panel border border-danger/30 bg-danger-soft px-3 py-2.5 space-y-2">
                                <p>Se eliminará la columna <strong>{removing.label}</strong> y ese dato de todas las fichas.</p>
                                <div className="flex justify-end gap-2">
                                    <Button variant="quiet" size="sm" onClick={() => setRemoving(null)}>Cancelar</Button>
                                    <Button variant="danger" size="sm" onClick={() => router.delete(route('client-fields.destroy', removing.id), { preserveScroll: true, preserveState: true, onSuccess: () => setRemoving(null) })}>Eliminar</Button>
                                </div>
                            </div>
                        )}
                        <Button variant="quiet" onClick={() => setEditing('new')}><Icon name="plus" className="w-4 h-4" />Agregar columna</Button>
                    </>
                )}
            </div>
        </Modal>
    );
}

function ColumnForm({ field, types, typeId, onDone }) {
    const form = useForm({ label: field?.label ?? '', type: field?.type ?? 'text', options: field?.options ?? [], visible_to_bot: field?.visible_to_bot ?? true });
    const [optionsText, setOptionsText] = useState((field?.options ?? []).join('\n'));
    const submit = (e) => {
        e?.preventDefault();
        form.transform((d) => ({ ...d, type_id: typeId, options: optionsText.split('\n').map((o) => o.trim()).filter(Boolean) }));
        const opts = { preserveScroll: true, preserveState: true, onSuccess: onDone };
        field ? form.put(route('client-fields.update', field.id), opts) : form.post(route('client-fields.store'), opts);
    };
    return (
        <form onSubmit={submit} className="space-y-4 rounded-control border border-line p-4">
            <Field label="Nombre de la columna" error={form.errors.label} required>
                {(id) => <input id={id} autoFocus value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} className="w-full" placeholder="Ej.: Dirección de obra, Rubro, Cumpleaños" />}
            </Field>
            <Field label="Tipo de dato" hint="Sirve para validar lo que se escribe. Correo, RUC/DNI y teléfono se detectan solos en los mensajes.">
                {(id) => (
                    <select id={id} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)} className="w-full">
                        {Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                    </select>
                )}
            </Field>
            {form.data.type === 'select' && (
                <Field label="Opciones" hint="Una por línea." error={form.errors.options} required>
                    {(id) => <textarea id={id} rows={4} value={optionsText} onChange={(e) => setOptionsText(e.target.value)} className="w-full" />}
                </Field>
            )}
            <Toggle checked={form.data.visible_to_bot} onChange={(v) => form.setData('visible_to_bot', v)} label="El bot puede verla"
                    hint="Solo en perfiles con «Usar la ficha del cliente» activado. Desactívalo para datos internos." />
            <div className="flex justify-end gap-2">
                <Button variant="quiet" onClick={onDone}>Cancelar</Button>
                <Button type="submit" loading={form.processing}>{field ? 'Guardar' : 'Crear columna'}</Button>
            </div>
        </form>
    );
}
