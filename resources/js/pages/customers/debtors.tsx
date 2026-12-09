import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Card,
    PageHeader,
    StatCard,
    btnPrimary,
    money,
} from '@/components/domain-ui';

export default function Debtors({ debtors, totals }: any) {
    const { currentShop, permissions } = usePage().props;
    const canSend =
        permissions.includes('*') || permissions.includes('messages.send');
    const [selected, setSelected] = useState<any[]>([]);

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
