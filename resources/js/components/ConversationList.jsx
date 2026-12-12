import { Link } from '@inertiajs/react';
import { Chip, cx, Empty } from './ui';
import { route } from '../lib/route';
import { ClientChip } from './client';

export default function ConversationList({ items, activeId }) {
    if (items.length === 0) return <Empty icon="chats" title="No hay conversaciones con estos filtros" />;
    return (
        <ul className="divide-y divide-line">
            {items.map((c) => {
                const on = activeId === c.id;
                return (
                    <li key={c.id} className={c.inPool && !c.personal ? 'is-pool' : ''}>
                        <Link href={route('conversations.show', c.id)} aria-current={on ? 'true' : undefined} preserveScroll
                              className={cx('flex items-start gap-3 px-4 py-3', on ? 'bg-brand-soft' : 'hover:bg-raised')}>
                            <span className="w-10 h-10 rounded-full bg-raised border border-line grid place-items-center font-bold shrink-0">{c.initial}</span>
                            <span className="min-w-0 flex-1">
                                <span className="flex items-baseline gap-2">
                                    <span className="font-semibold truncate flex-1">{c.name}</span>
                                    <span className="text-[11px] text-muted whitespace-nowrap">{c.when}</span>
                                </span>
                                <span className="block text-sm text-muted truncate">{c.preview}</span>
                                <span className="mt-1 flex flex-wrap gap-1">
                                    {c.line && <Chip className="py-0!">{c.line}</Chip>}
                                    {c.personal ? <Chip tone="bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300" className="py-0!">Personal{c.personalNote ? ` · ${c.personalNote}` : ''}</Chip> : (
                                        <>
                                            <ClientChip client={c.client} className="py-0!" />
                                            {c.assignee ? <Chip tone="brand" className="py-0!">{c.assignee}</Chip> : <Chip tone="pool" className="py-0!">Bolsa</Chip>}
                                            {!c.botActive && <Chip tone="bg-chat-agent text-ink" className="py-0!">Bot pausado</Chip>}
                                        </>
                                    )}
                                    {c.test && <Chip tone="bg-violet-100 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300" className="py-0!">Prueba</Chip>}
                                </span>
                            </span>
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}
