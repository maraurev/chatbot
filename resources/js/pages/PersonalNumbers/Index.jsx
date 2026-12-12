import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import { Button, Card, Chip, cx, Empty, Field, Modal, Page } from '../../components/ui';
import { route } from '../../lib/route';

const blank = { phone: '', note: '', mode: 'silenciar', lines: [] };

export default function PersonalNumbers({ numbers, lines, modes, retentionDays }) {
    const [editing, setEditing] = useState(null); // null | 'new' | número
    const [removing, setRemoving] = useState(null);
    const lineName = (id) => lines.find((l) => l.id === id)?.name ?? `Línea ${id}`;

    return (
        <Page title="Números personales" actions={<Button onClick={() => setEditing('new')}><Icon name="plus" className="w-4 h-4" />Agregar número</Button>}>
            <Head title="Números personales" />
            <p className="text-sm text-muted max-w-3xl mb-5">
                Familiares, amigos y conocidos que escriben a tus líneas: el bot no los atiende, no se crean leads y no se gasta IA.
                Con <strong className="text-ink">Silenciar el bot</strong> sus mensajes llegan a Conversaciones › Personales y se borran solos a los {retentionDays} días.
                Con <strong className="text-ink">Ignorar por completo</strong> no se guarda nada (útil para spam).
            </p>

            <Card className="overflow-hidden">
                {numbers.length === 0 ? (
                    <Empty icon="bell-off" title="La lista está vacía" action={<Button variant="quiet" onClick={() => setEditing('new')}>Agregar el primero</Button>}>
                        También puedes agregar un número desde su conversación, con «Es un familiar o conocido».
                    </Empty>
                ) : (
                    <ul className="divide-y divide-line">
                        {numbers.map((n) => (
                            <li key={n.id} className="flex flex-wrap items-center gap-3 px-4 sm:px-5 py-3">
                                <div className="flex-1 min-w-[180px]">
                                    <div className="font-semibold">{n.note || n.name || 'Sin nombre'}</div>
                                    <div className="text-xs text-muted">{n.phone}{n.lastMessage && ` · último mensaje ${n.lastMessage}`}</div>
                                </div>
                                <div className="flex flex-wrap gap-1.5">
                                    <Chip tone={n.mode === 'ignorar' ? 'danger' : 'bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300'}>{modes.find((m) => m.value === n.mode)?.label}</Chip>
                                    <Chip>{n.lines.length ? n.lines.map(lineName).join(', ') : 'Todas las líneas'}</Chip>
                                </div>
                                <div className="flex gap-1">
                                    <Button variant="quiet" size="sm" onClick={() => setEditing(n)} aria-label={`Editar ${n.phone}`}><Icon name="edit" className="w-4 h-4" /></Button>
                                    <Button variant="quiet" size="sm" onClick={() => setRemoving(n)} aria-label={`Quitar ${n.phone}`}><Icon name="trash" className="w-4 h-4" /></Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            {editing && <NumberModal number={editing === 'new' ? null : editing} lines={lines} modes={modes} onClose={() => setEditing(null)} />}

            <Modal open={!!removing} onClose={() => setRemoving(null)} title="Quitar de la lista" size="sm"
                   footer={<><Button variant="quiet" onClick={() => setRemoving(null)}>Cancelar</Button>
                       <Button onClick={() => router.delete(route('personal.destroy', removing.id), { preserveScroll: true, onSuccess: () => setRemoving(null) })}>Quitar</Button></>}>
                <p className="text-sm">El bot volverá a atender a <strong>{removing?.note || removing?.phone}</strong> como a cualquier cliente.</p>
            </Modal>
        </Page>
    );
}

function NumberModal({ number, lines, modes, onClose }) {
    const form = useForm(number ? { phone: number.phone, note: number.note ?? '', mode: number.mode, lines: number.lines } : blank);
    const allLines = form.data.lines.length === 0;
    const toggleLine = (id) => form.setData('lines', form.data.lines.includes(id) ? form.data.lines.filter((x) => x !== id) : [...form.data.lines, id]);

    const save = (e) => {
        e?.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        number ? form.put(route('personal.update', number.id), opts) : form.post(route('personal.store'), opts);
    };

    return (
        <Modal open onClose={onClose} title={number ? 'Editar número' : 'Agregar número personal'}
               footer={<><Button variant="quiet" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={form.processing}>{number ? 'Guardar cambios' : 'Agregar'}</Button></>}>
            <form onSubmit={save} className="space-y-4">
                <Field label="Número de WhatsApp" hint="Con código de país, ej. 51 987 654 321. Un celular peruano de 9 dígitos se completa solo." error={form.errors.phone} required={!number}>
                    {(id) => <input id={id} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} disabled={!!number} inputMode="tel" className="w-full" placeholder="51 987 654 321" />}
                </Field>
                <Field label="¿Quién es?" hint="Para reconocerlo en la lista. Ej.: Mamá, primo Luis." error={form.errors.note}>
                    {(id) => <input id={id} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} className="w-full" />}
                </Field>
                <fieldset>
                    <legend className="text-sm font-medium mb-1.5">Qué hacer con sus mensajes</legend>
                    <div className="space-y-2">
                        {modes.map((m) => (
                            <label key={m.value} className={cx('flex gap-3 items-start rounded-control border px-3 py-2.5 cursor-pointer', form.data.mode === m.value ? 'border-brand bg-brand-soft' : 'border-line')}>
                                <input type="radio" name="mode" value={m.value} checked={form.data.mode === m.value} onChange={() => form.setData('mode', m.value)} className="mt-1" />
                                <span className="text-sm">
                                    <span className="font-medium block">{m.label}</span>
                                    <span className="text-muted">{m.value === 'silenciar' ? 'Los mensajes llegan a Conversaciones › Personales para que no se pierdan.' : 'No se guarda nada: ni el mensaje ni sus archivos.'}</span>
                                </span>
                            </label>
                        ))}
                    </div>
                </fieldset>
                {lines.length > 1 && (
                    <fieldset>
                        <legend className="text-sm font-medium mb-1.5">En qué líneas</legend>
                        <div className="flex flex-wrap gap-2">
                            <button type="button" onClick={() => form.setData('lines', [])} aria-pressed={allLines}
                                    className={cx('rounded-full px-3 py-1.5 text-sm border', allLines ? 'bg-brand text-brand-ink border-brand' : 'border-line text-muted hover:text-ink')}>Todas</button>
                            {lines.map((l) => (
                                <button key={l.id} type="button" onClick={() => toggleLine(l.id)} aria-pressed={form.data.lines.includes(l.id)}
                                        className={cx('rounded-full px-3 py-1.5 text-sm border', form.data.lines.includes(l.id) ? 'bg-brand text-brand-ink border-brand' : 'border-line text-muted hover:text-ink')}>{l.name}</button>
                            ))}
                        </div>
                    </fieldset>
                )}
            </form>
        </Modal>
    );
}
