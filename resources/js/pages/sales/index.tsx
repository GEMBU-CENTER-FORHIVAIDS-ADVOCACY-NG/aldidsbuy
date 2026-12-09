import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Badge,
    Card,
    PageHeader,
    Pagination,
    btnPrimary,
    inputCls,
    money,
    statusTone,
    TotalsFooter,
} from '@/components/domain-ui';

export default function Index({ sales, totals, filters }: any) {
    const { currentShop } = usePage().props;
    const apply = (patch: any) =>
        router.get('/sales', { ...filters, ...patch }, { preserveState: true });

    return (
        <>
            <Head title="Sales" />
            <PageHeader
                title="Sales history"
                actions={
                    <Link href="/pos" className={btnPrimary}>
                        New sale (POS)
                    </Link>
                }
            />
            <Card className="p-4">
                <div className="flex flex-wrap items-end gap-3">
                    <label className="min-w-44 flex-1 text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Invoice search
                        </span>
                        <input
                            className={inputCls}
                            placeholder="INV-…"
                            defaultValue={filters.search || ''}
                            onKeyDown={(e) =>
                                e.key === 'Enter' &&
                                apply({
                                    search: (
                                        e.target as unknown as { value: string }
                                    ).value,
                                })
                            }
                        />
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Status
                        </span>
                        <select
                            className={inputCls}
                            value={filters.status || ''}
                            onChange={(e) =>
                                apply({
                                    status:
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value || undefined,
                                })
                            }
                        >
                            <option value="">All</option>
                            <option value="completed">Completed</option>
                            <option value="held">Held</option>
                            <option value="void">Void</option>
                            <option value="refunded">Refunded</option>
                        </select>
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            From
                        </span>
                        <input
                            type="date"
                            className={inputCls}
                            defaultValue={filters.from || ''}
                            onChange={(e) =>
                                apply({
                                    from:
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value || undefined,
                                })
                            }
                        />
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            To
                        </span>
                        <input
                            type="date"
                            className={inputCls}
                            defaultValue={filters.to || ''}
                            onChange={(e) =>
                                apply({
                                    to:
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value || undefined,
                                })
                            }
                        />
                    </label>
                </div>
            </Card>

            <Card className="mt-6 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3">Invoice</th>
                            <th className="px-4 py-3">When</th>
                            <th className="px-4 py-3">Customer</th>
                            <th className="px-4 py-3">Cashier</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Paid</th>
                            <th className="px-4 py-3 text-right">
                                Due (credit)
                            </th>
                            <th className="px-4 py-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {sales.data.map((s: any) => (
                            <tr key={s.id} className="border-b last:border-0">
                                <td className="px-4 py-3">
                                    <Link
                                        href={`/sales/${s.id}`}
                                        className="font-medium text-[var(--theme-brass-hover)] hover:underline"
                                    >
                                        {s.invoice_no || `#${s.id} (held)`}
                                    </Link>
                                </td>
                                <td className="px-4 py-3 text-gray-600">
                                    {s.sold_at
                                        ? new Date(s.sold_at).toLocaleString()
                                        : '—'}
                                </td>
                                <td className="px-4 py-3">
                                    {s.customer?.name || 'Walk-in'}
                                </td>
                                <td className="px-4 py-3">
                                    {s.cashier?.name || '—'}
                                </td>
                                <td className="px-4 py-3">
                                    <Badge tone={statusTone(s.status)}>
                                        {s.status}
                                    </Badge>
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(s.paid_amount, currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right text-red-600">
                                    {s.due_amount
                                        ? money(s.due_amount, currentShop)
                                        : '—'}
                                </td>
                                <td className="px-4 py-3 text-right font-semibold">
                                    {money(s.total, currentShop)}
                                </td>
                            </tr>
                        ))}
                    </tbody>

                    <TotalsFooter>
                        <td className="px-4 py-3" colSpan={5}>
                            Grand total — {totals.count} sale(s) in filter
                        </td>
                        <td className="px-4 py-3 text-right">
                            {money(totals.paid, currentShop)}
                        </td>
                        <td className="px-4 py-3 text-right">
                            {money(totals.due, currentShop)}
                        </td>
                        <td className="px-4 py-3 text-right">
                            {money(totals.total, currentShop)}
                        </td>
                    </TotalsFooter>
                </table>
                {sales.data.length === 0 && (
                    <p className="p-6 text-center text-gray-500">
                        No sales match.
                    </p>
                )}
            </Card>
            <Pagination links={sales.links} meta={sales} />
        </>
    );
}
