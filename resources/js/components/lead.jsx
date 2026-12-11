import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { cx } from './ui';
import { route } from '../lib/route';

export function StatusChip({ status, className }) {
    const s = usePage().props.statuses.find((x) => x.value === status);
    return <span className={cx('inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap', s?.color, className)}>{s?.label ?? status}</span>;
}

/** Selector de estado con el color del estado; guarda al cambiar, sin recargar. */
export function StatusSelect({ lead }) {
    const { statuses } = usePage().props;
    // Cambia al instante y se guarda en segundo plano; si falla, vuelve al estado anterior
    const [value, setValue] = useState(lead.status);
    useEffect(() => setValue(lead.status), [lead.status]);
    const s = statuses.find((x) => x.value === value);
    return (
        <select value={value} aria-label="Estado del lead"
                onClick={(e) => e.stopPropagation()}
                onChange={(e) => {
                    const prev = value;
                    setValue(e.target.value);
                    router.patch(route('leads.status', lead.id), { status: e.target.value }, { preserveScroll: true, preserveState: true, onError: () => setValue(prev) });
                }}
                className={cx('rounded-full! border-0! pl-2.5! pr-7! py-1! text-xs! font-medium cursor-pointer', s?.color)}>
            {statuses.map((x) => <option key={x.value} value={x.value}>{x.label}</option>)}
        </select>
    );
}

export const takeLead = (lead) => router.post(route('leads.take', lead.id), {}, { preserveScroll: true });
