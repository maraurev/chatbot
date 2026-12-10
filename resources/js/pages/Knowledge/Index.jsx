import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import { Button, Card, cx, Empty, Input, Modal, Page } from '../../components/ui';
import { route } from '../../lib/route';

export default function KnowledgeIndex({ entries, chars, inlineLimit }) {
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const inline = chars <= inlineLimit;

    return (
        <Page title="Información para el bot" actions={<Button size="sm" onClick={() => setEditing({ id: null, title: '', content: '', active: true, sort: 0 })}><Icon name="plus" className="w-4 h-4" />Agregar</Button>}>
            <Head title="Información" />
            <p className="text-sm text-muted mb-2">Preguntas frecuentes, políticas, formas de pago, garantías, requisitos… todo lo que el bot debe saber además del catálogo.</p>
            {entries.length > 0 && (
                <p className="text-xs text-muted mb-4">
                    {chars.toLocaleString('es-PE')} caracteres activos. {inline
                        ? 'Es corta: va completa en cada respuesta del bot.'
                        : 'Es larga: el bot solo recibe los títulos y lee cada tema cuando la conversación lo necesita (ahorra tokens).'}
                </p>
            )}
            <div className="space-y-3">
                {entries.length === 0 && <Card><Empty icon="book" title="Aún no hay información cargada" action={<Button onClick={() => setEditing({ id: null, title: '', content: '', active: true, sort: 0 })}>Agregar información</Button>}>Por ejemplo: formas de pago, horarios, políticas de cancelación.</Empty></Card>}
                {entries.map((e) => (
                    <Card key={e.id} className={cx('p-5', !e.active && 'opacity-60')}>
                        <div className="flex items-start gap-4">
                            <div className="flex-1 min-w-0">
                                <div className="font-semibold">{e.title} {!e.active && <span className="text-xs text-muted">(inactivo)</span>}</div>
                                <div className="text-sm text-muted whitespace-pre-line mt-1 line-clamp-4">{e.content}</div>
                            </div>
                            <div className="flex gap-1 shrink-0">
                                <Button variant="ghost" size="icon" onClick={() => setEditing(e)} aria-label="Editar"><Icon name="edit" className="w-4 h-4" /></Button>
                                <Button variant="ghost" size="icon" onClick={() => setDeleting(e)} aria-label="Eliminar" className="hover:text-danger"><Icon name="trash" className="w-4 h-4" /></Button>
                            </div>
                        </div>
                    </Card>
                ))}
            </div>

            {editing && <EntryModal entry={editing} onClose={() => setEditing(null)} />}
            <Modal open={!!deleting} onClose={() => setDeleting(null)} title="Eliminar información" size="sm"
                   footer={<><Button variant="quiet" onClick={() => setDeleting(null)}>Cancelar</Button><Button variant="danger" onClick={() => router.delete(route('knowledge.destroy', deleting.id), { preserveScroll: true, onSuccess: () => setDeleting(null) })}>Eliminar</Button></>}>
                <p className="text-sm">¿Eliminar «{deleting?.title}»? El bot dejará de usarla.</p>
            </Modal>
        </Page>
    );
}

function EntryModal({ entry, onClose }) {
    const form = useForm({ title: entry.title, content: entry.content, active: entry.active, sort: entry.sort });
    const submit = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        entry.id ? form.put(route('knowledge.update', entry.id), opts) : form.post(route('knowledge.store'), opts);
    };
    return (
        <Modal open onClose={onClose} title={entry.id ? 'Editar información' : 'Nueva información'} size="lg"
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button type="submit" form="kn-form" loading={form.processing}>Guardar</Button></>}>
            <form id="kn-form" onSubmit={submit} className="space-y-4">
                <Input form={form} name="title" label="Título" required placeholder="Ej. Formas de pago" />
                <Input form={form} name="content" as="textarea" rows={9} label="Contenido" required placeholder="Ej. Aceptamos transferencia BCP, Yape y Plin. Se requiere 50% de adelanto." />
                <div className="flex items-center gap-6 text-sm">
                    <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> Activo</label>
                    <label className="flex items-center gap-2">Orden <input type="number" value={form.data.sort} onChange={(e) => form.setData('sort', e.target.value)} className="w-20 py-1!" /></label>
                </div>
            </form>
        </Modal>
    );
}
