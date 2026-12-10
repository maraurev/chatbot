import { router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Icon from './Icon';
import TagInput from './TagInput';
import { Button, cx, TagChip } from './ui';
import { route } from '../lib/route';

const KIND_ICON = { image: 'image', audio: 'mic', video: 'video', sticker: 'image', document: 'file' };

/** Archivos que el bot puede enviar (de un ítem o generales), con subida de hasta 30 MB y etiquetas. */
export default function CatalogFiles({ files, uploadUrl, tags, media, title, hint, only }) {
    const [editing, setEditing] = useState(null);
    const [confirmDel, setConfirmDel] = useState(null);
    const fileRef = useRef(null);
    const form = useForm({ title: '', file: null, tags: [] });
    const tooBig = form.data.file && form.data.file.size > media.maxMb * 1048576;

    const upload = (e) => {
        e.preventDefault();
        form.post(uploadUrl, {
            forceFormData: true, preserveScroll: true, preserveState: true, only,
            onSuccess: () => { form.reset(); if (fileRef.current) fileRef.current.value = ''; },
        });
    };

    return (
        <div className="space-y-4">
            {title && (
                <div>
                    <div className="font-semibold">{title}</div>
                    {hint && <p className="text-xs text-muted">{hint}</p>}
                </div>
            )}

            {files.length > 0 && (
                <ul className="divide-y divide-line border border-line rounded-control">
                    {files.map((f) => editing?.id === f.id ? (
                        <FileEditor key={f.id} file={f} tags={tags} only={only} onDone={() => setEditing(null)} />
                    ) : (
                        <li key={f.id} className={cx('flex flex-wrap items-center gap-3 px-3 py-2.5', !f.active && 'opacity-55')}>
                            <span className="w-8 h-8 rounded-control bg-raised border border-line grid place-items-center text-muted shrink-0"><Icon name={KIND_ICON[f.kind] ?? 'file'} className="w-4 h-4" /></span>
                            <div className="min-w-0 flex-1">
                                <div className="font-medium text-sm truncate">{f.title}{!f.active && <span className="text-xs text-muted font-normal"> · inactivo</span>}</div>
                                <a href={f.url} target="_blank" rel="noopener" className="text-xs text-muted hover:underline">{f.name} · {f.size}</a>
                                {f.note && <div className="text-[11px] text-pool mt-0.5">{f.note}</div>}
                                {f.tags.length > 0 && <div className="flex flex-wrap gap-1 mt-1">{f.tags.map((t) => <TagChip key={t} tag={tags.find((x) => x.name === t) ?? { name: t }} />)}</div>}
                            </div>
                            {confirmDel === f.id ? (
                                <span className="flex items-center gap-2 text-xs">
                                    ¿Eliminar?
                                    <button type="button" className="font-semibold text-danger" onClick={() => router.delete(route('catalog.files.destroy', f.id), { preserveScroll: true, preserveState: true, only })}>Sí, eliminar</button>
                                    <button type="button" className="text-muted" onClick={() => setConfirmDel(null)}>No</button>
                                </span>
                            ) : (
                                <span className="flex items-center gap-1">
                                    <Button variant="ghost" size="icon" onClick={() => setEditing(f)} aria-label="Editar archivo"><Icon name="edit" className="w-4 h-4" /></Button>
                                    <Button variant="ghost" size="icon" onClick={() => setConfirmDel(f.id)} aria-label="Eliminar archivo" className="hover:text-danger"><Icon name="trash" className="w-4 h-4" /></Button>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            <form onSubmit={upload} className="rounded-control border border-dashed border-line p-3 space-y-2 bg-raised/50">
                <div className="grid sm:grid-cols-2 gap-2">
                    <input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required maxLength={150} placeholder="Título (así lo verá el bot). Ej. Ficha técnica" aria-label="Título del archivo" className="w-full" />
                    <label className="flex items-center gap-2 rounded-control border border-line bg-surface px-3 py-2 text-sm cursor-pointer hover:bg-raised min-w-0">
                        <Icon name="upload" className="w-4 h-4 text-muted shrink-0" />
                        <span className={cx('truncate', !form.data.file && 'text-muted')}>{form.data.file ? form.data.file.name : `Elegir archivo (máx. ${media.maxMb} MB)`}</span>
                        <input ref={fileRef} type="file" required accept={media.accept} className="sr-only" onChange={(e) => {
                            const f = e.target.files[0] ?? null;
                            form.setData((d) => ({ ...d, file: f, title: d.title || (f ? f.name.replace(/\.[^.]+$/, '') : '') }));
                        }} />
                    </label>
                </div>
                <TagInput value={form.data.tags} onChange={(v) => form.setData('tags', v)} suggestions={tags} placeholder="Etiquetas del archivo (opcional)" />
                {tooBig && <p className="text-xs text-danger">Este archivo pesa más de {media.maxMb} MB.</p>}
                {(form.errors.file || form.errors.title) && <p className="text-xs text-danger" role="alert">{form.errors.file || form.errors.title}</p>}
                {form.progress && (
                    <div className="h-1.5 rounded-full bg-line overflow-hidden" role="progressbar" aria-valuenow={form.progress.percentage}>
                        <div className="h-full bg-brand transition-[width]" style={{ width: `${form.progress.percentage}%` }} />
                    </div>
                )}
                <div className="flex items-center justify-between gap-2">
                    <p className="text-[11px] text-muted">PDF, Word, Excel, PowerPoint, JPG, PNG, MP3, MP4. Imágenes hasta 5 MB; audio y video de más de 16 MB llegan como documento.</p>
                    <Button type="submit" size="sm" loading={form.processing} disabled={tooBig}><Icon name="upload" className="w-4 h-4" />Subir</Button>
                </div>
            </form>
        </div>
    );
}

function FileEditor({ file, tags, only, onDone }) {
    const form = useForm({ title: file.title, active: file.active, tags: file.tags });
    return (
        <li className="px-3 py-3 space-y-2 bg-raised/60">
            <input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} className="w-full" aria-label="Título" />
            <TagInput value={form.data.tags} onChange={(v) => form.setData('tags', v)} suggestions={tags} />
            <div className="flex items-center gap-3">
                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Activo (el bot puede enviarlo)</label>
                <span className="flex-1" />
                <Button variant="quiet" size="sm" onClick={onDone}>Cancelar</Button>
                <Button size="sm" loading={form.processing} onClick={() => form.put(route('catalog.files.update', file.id), { preserveScroll: true, preserveState: true, only, onSuccess: onDone })}>Guardar</Button>
            </div>
        </li>
    );
}
