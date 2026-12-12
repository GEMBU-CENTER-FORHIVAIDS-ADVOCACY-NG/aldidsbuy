import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    Card,
    MessageStatusChip,
    PageHeader,
    StatCard,
    btnPrimary,
    money,
} from '@/components/domain-ui';
import { usePolling } from '@/hooks/use-polling';

export default function Debtors({ debtors, totals, latestReminders }: any) {
    const { currentShop, permissions } = usePage().props;
    const canSend =
        permissions.includes('*') || permissions.includes('messages.send');
    const [selected, setSelected] = useState<any[]>([]);
    const [polledReminders, setPolledReminders] = useState<any>({});
    const reminderStatusRef = useRef<Record<string, string>>(
        Object.fromEntries(
            Object.entries(latestReminders ?? {}).map(([id, log]: any) => [
                id,
                log.status,
            ]),
        ),
    );

    // Track freshly queued reminders (arriving via Inertia props) for toasts.
    useEffect(() => {
        Object.entries(latestReminders ?? {}).forEach(([id, log]: any) => {
            reminderStatusRef.current[id] = log.status;
        });
    }, [latestReminders]);

    // Polled entries win over props only when they are the same/newer log.
    const reminders = useMemo(() => {
        const merged: any = { ...(latestReminders ?? {}) };
        Object.entries(polledReminders).forEach(([id, log]: any) => {
            if (!merged[id] || log.id >= merged[id].id) {
                merged[id] = log;
            }
        });
        return merged;
    }, [latestReminders, polledReminders]);

    const debtorIds = useMemo(
        () => debtors.map((d: any) => d.customer_id),
        [debtors],
    );
    const namesById = useMemo(
        () =>
            Object.fromEntries(
                debtors.map((d: any) => [d.customer_id, d.name]),
            ),
        [debtors],
    );
    const queuedCount = Object.values(reminders).filter(
        (log: any) => log?.status === 'queued',
    ).length;

    // React polls the reminder queue while any reminder is in flight.
    usePolling<any>({
        url: debtorIds.length
            ? `/customers/reminders/status?ids=${debtorIds.join(',')}`
            : null,
        enabled: queuedCount > 0,
        intervalMs: 2000,
        stopWhen: (json) =>
            !Object.values(json.reminders ?? {}).some(
                (log: any) => log?.status === 'queued',
            ),
        onData: (json) => {
            const next = json.reminders ?? {};
            Object.entries(next).forEach(([id, log]: any) => {
                const previous = reminderStatusRef.current[id];
                if (previous === 'queued' && log.status !== 'queued') {
                    const name = namesById[id] || 'Customer';
                    if (log.status === 'sent') {
                        toast.success(`Reminder sent to ${name}.`);
                    } else if (log.status === 'failed') {
                        toast.error(
                            `Reminder to ${name} failed: ${log.error || 'unknown error'}`,
                        );
                    } else if (log.status === 'skipped') {
                        toast.warning(
                            `Reminder to ${name} skipped: ${log.error || ''}`,
                        );
                    }
                }
                reminderStatusRef.current[id] = log.status;
            });
            setPolledReminders((prev: any) => ({ ...prev, ...next }));
        },
    });

    const toggle = (id: any) =>
        setSelected((s) =>
            s.includes(id) ? s.filter((x) => x !== id) : [...s, id],
        );

    return (
        <>
            <Head title="Debtors" />
            <PageHeader
                title="Outstanding debts"
                subtitle="Balances below zero, aged FIFO against credit sales."
                actions={
                    canSend &&
                    debtors.length > 0 && (
                        <button
                            className={btnPrimary}
                            onClick={() =>
                                router.post('/customers/reminders', {
                                    customer_ids: selected.length
                                        ? selected
                                        : debtors.map(
                                              (d: any) => d.customer_id,
                                          ),
                                    channel: 'sms',
                                })
                            }
                        >
                            Send reminders ({selected.length || debtors.length})
                        </button>
                    )
                }
            />
            {queuedCount > 0 && (
                <div
                    role="status"
                    className="mb-4 rounded-[3px] border border-[var(--theme-brass-ring)] bg-[var(--theme-brass-dim)] px-4 py-3 text-sm"
                >
                    <span className="animate-pulse font-medium">
                        {queuedCount} reminder(s) queued
                    </span>{' '}
                    — sending in the background; this page updates live.
                </div>
            )}
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <StatCard
                    label="0–30 days"
                    value={money(totals['0-30'], currentShop)}
                />
                <StatCard
                    label="31–60 days"
                    value={money(totals['31-60'], currentShop)}
                />
                <StatCard
                    label="61–90 days"
                    value={money(totals['61-90'], currentShop)}
                />
                <StatCard
                    label="90+ days"
                    value={money(totals['90+'], currentShop)}
                />
                <StatCard
                    label="Total owed"
                    value={money(totals.total, currentShop)}
                />
            </div>
            <Card className="mt-6 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3"></th>
                            <th className="px-4 py-3">Customer</th>
                            <th className="px-4 py-3 text-right">Owes</th>
                            <th className="px-4 py-3 text-right">0–30</th>
                            <th className="px-4 py-3 text-right">31–60</th>
                            <th className="px-4 py-3 text-right">61–90</th>
                            <th className="px-4 py-3 text-right">90+</th>
                            <th className="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        {debtors.map((d: any) => (
                            <tr
                                key={d.customer_id}
                                className="border-b last:border-0"
                            >
                                <td className="px-4 py-3">
                                    <input
                                        type="checkbox"
                                        checked={selected.includes(
                                            d.customer_id,
                                        )}
                                        onChange={() => toggle(d.customer_id)}
                                    />
                                </td>
                                <td className="px-4 py-3">
                                    <Link
                                        href={`/customers/${d.customer_id}`}
                                        className="font-medium text-[var(--theme-brass-hover)] hover:underline"
                                    >
                                        {d.name}
                                    </Link>
                                    <span className="block text-xs text-gray-400">
                                        {d.phone} · limit{' '}
                                        {money(d.credit_limit, currentShop)}
                                    </span>
                                </td>
                                <td className="px-4 py-3 text-right font-semibold text-red-600">
                                    {money(Math.abs(d.balance), currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(d.aging['0-30'], currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(d.aging['31-60'], currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(d.aging['61-90'], currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(d.aging['90+'], currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {(() => {
                                        const log = reminders[d.customer_id];
                                        const recent =
                                            log &&
                                            Date.now() -
                                                new Date(
                                                    log.created_at,
                                                ).getTime() <
                                                10 * 60 * 1000;
                                        return log &&
                                            (log.status === 'queued' ||
                                                log.status === 'failed' ||
                                                recent) ? (
                                            <span className="mr-2 align-middle">
                                                <MessageStatusChip log={log} />
                                            </span>
                                        ) : null;
                                    })()}
                                    {canSend && (
                                        <button
                                            className="text-[var(--theme-brass-hover)] hover:underline"
                                            onClick={() =>
                                                router.post(
                                                    `/customers/${d.customer_id}/reminder`,
                                                    { channel: 'sms' },
                                                )
                                            }
                                        >
                                            Remind
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {debtors.length === 0 && (
                    <p className="p-6 text-center text-gray-500">
                        No outstanding debts.
                    </p>
                )}
            </Card>
        </>
    );
}
