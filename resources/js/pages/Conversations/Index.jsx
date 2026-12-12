import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ConversationList from '../../components/ConversationList';
import Icon from '../../components/Icon';
import { Button, Card, Page, Pagination } from '../../components/ui';
import { clean, route } from '../../lib/route';

export default function ConversationsIndex({ conversations, lines, sellers, filters, personalCount }) {
    const { auth } = usePage().props;
    usePoll(6000, { only: ['conversations'] });
    const [q, setQ] = useState(filters.q ?? '');
    const go = (patch) => router.get(route('conversations.index'), clean({ ...filters, ...patch }), { preserveState: true, preserveScroll: true, replace: true });

    // Busca mientras escribes (con una pausa corta)
    useEffect(() => {
        if (q === (filters.q ?? '')) return;
        const t = setTimeout(() => go({ q, page: undefined }), 350);
        return () => clearTimeout(t);
    }, [q]);

    return (
        <Page title="Conversaciones" actions={auth.isAdmin && <Button variant="quiet" size="sm" href={route('conversations.deleted')}><Icon name="trash" className="w-4 h-4" />Eliminadas</Button>}>
            <Head title="Conversaciones" />
            <div className="grid lg:grid-cols-[380px_1fr] gap-6">
                <Card className="overflow-hidden">
                    <div className="p-3 border-b border-line grid grid-cols-2 gap-2">
                        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nombre o teléfono" className="col-span-2" aria-label="Buscar" />
                        <select value={filters.filtro ?? ''} onChange={(e) => go({ filtro: e.target.value, page: undefined })} aria-label="Mostrar">
                            <option value="">Todas</option>
                            <option value="mios">Mías</option>
                            <option value="bolsa">En la bolsa</option>
                            <option value="humano">Bot pausado</option>
                            <option value="clientes">Clientes</option>
                            {auth.isAdmin && <option value="personales">Personales{personalCount ? ` (${personalCount})` : ''}</option>}
                        </select>
                        {lines.length > 1 && (
                            <select value={filters.linea ?? ''} onChange={(e) => go({ linea: e.target.value, page: undefined })} aria-label="Línea">
                                <option value="">Todas las líneas</option>
                                {lines.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
                            </select>
                        )}
                        {auth.isAdmin && (
                            <select value={filters.vendedor ?? ''} onChange={(e) => go({ vendedor: e.target.value, page: undefined })} className={lines.length > 1 ? 'col-span-2' : ''} aria-label="Asesor">
                                <option value="">Todos los asesores</option>
                                {sellers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </select>
                        )}
                        {['q', 'linea', 'vendedor', 'filtro'].some((k) => filters[k]) && (
                            <button type="button" className="col-span-2 text-xs text-muted hover:text-ink text-right" onClick={() => { setQ(''); router.get(route('conversations.index'), {}, { preserveState: true, replace: true }); }}>Limpiar filtros</button>
                        )}
                    </div>
                    {filters.filtro === 'personales' && <p className="px-4 py-2 text-xs text-muted border-b border-line bg-raised">Familiares y conocidos: el bot no los atiende. Administra la lista en Números personales.</p>}
                    <ConversationList items={conversations.data} />
                    <div className="border-t border-line"><Pagination meta={conversations} /></div>
                </Card>

                <Card className="hidden lg:grid bg-chat place-items-center min-h-[60vh]">
                    <div className="text-center max-w-xs">
                        <Icon name="chats" className="w-10 h-10 mx-auto text-muted" />
                        <p className="mt-3 font-semibold">Elige una conversación</p>
                        <p className="text-sm text-muted mt-1">Las nuevas aparecen arriba solas; las de la bolsa llevan la marca ámbar.</p>
                    </div>
                </Card>
            </div>
        </Page>
    );
}
