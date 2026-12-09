import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Badge,
    Card,
    PageHeader,
    Pagination,
    StatCard,
    btnSecondary,
    inputCls,
    money,
    TotalsFooter,
} from '@/components/domain-ui';

export default function Index({ levels, stats, filteredTotals, recentMovements }: any) {
    const { currentShop } = usePage().props;
    return (
        <>
            <Head title="Stock overview" />
            <PageHeader
                title="Stock"
                subtitle="Current quantities are reconciled against the movement ledger."
                actions={
                    <>
                        <Link
                            href="/inventory/adjustments"
                            className={btnSecondary}
                        >
                            Adjustments
                        </Link>
                        <Link
                            href="/inventory/purchases"
                            className={btnSecondary}
                        >
                            Purchase orders
                        </Link>
                        <Link
                            href="/inventory/batches"
                            className={btnSecondary}
                        >
                            Batches & expiry
                        </Link>
                    </>
                }
            />
            <div className="grid grid-cols-3 gap-4">
                <StatCard
                    label="Stock value"
                    value={money(stats.value, currentShop)}
                />
                <StatCard
                    label="Low stock"
                    value={stats.low_stock}
                    hint="At/below reorder level"
                />
                <StatCard
                    label="Tracked products"
                    value={stats.products_tracked}
                />
            </div>

            <Card className="mt-6 p-4">
                <div className="flex flex-wrap items-end gap-3">
                    <label className="min-w-56 flex-1 text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Search
                        </span>
                        <input
                            className={inputCls}
                            placeholder="Name, SKU or barcode…"
                            onKeyDown={(e) =>
                                e.key === 'Enter' &&
                                router.get(
                                    '/inventory',
                                    {
                                        search: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    },
                                    { preserveState: true },
                                )
                            }
                        />
                    </label>
                    <label className="flex items-center gap-2 pb-2 text-sm">
                        <input
                            type="checkbox"
                            onChange={(e) =>
                                router.get(
                                    '/inventory',
                                    {
                                        low_stock: e.target.checked
                                            ? '1'
                                            : undefined,
                                    },
                                    { preserveState: true },
                                )
                            }
                        />{' '}
                        Low stock only
                    </label>
                </div>
            </Card>

            <Card className="mt-6 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3">Product</th>
                            <th className="px-4 py-3">SKU</th>
                            <th className="px-4 py-3 text-right">Quantity</th>
                            <th className="px-4 py-3 text-right">Avg cost</th>
                            <th className="px-4 py-3 text-right">Value</th>
                            <th className="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {levels.data.map((l: any) => {
                            const low =
                                l.product?.track_stock &&
                                Number(l.quantity) <=
                                    Number(l.product.reorder_level);
                            return (
                                <tr
                                    key={l.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {l.product?.name}
                                    </td>
                                    <td className="px-4 py-3 text-gray-600">
                                        {l.product?.sku}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {Number(l.quantity)}{' '}
                                        {low && <Badge tone="amber">low</Badge>}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {money(l.avg_cost, currentShop)}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium">
                                        {money(
                                            Math.round(
                                                Number(l.quantity) * l.avg_cost,
                                            ),
                                            currentShop,
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Link
                                            href={`/inventory/products/${l.product_id}`}
                                            className="text-[var(--theme-brass-hover)] hover:underline"
                                        >
                                            History
                                        </Link>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>

                    <TotalsFooter>
                        <td className="px-4 py-3" colSpan={2}>
                            Grand total — {filteredTotals.lines} product(s) in
                            filter
                        </td>
                        <td className="px-4 py-3 text-right">
                            {filteredTotals.quantity}
                        </td>
                        <td className="px-4 py-3" />
                        <td className="px-4 py-3 text-right">
                            {money(filteredTotals.value, currentShop)}
                        </td>
                        <td className="px-4 py-3" />
                    </TotalsFooter>
                </table>
            </Card>
            <Pagination links={levels.links} meta={levels} />

            <Card className="mt-6 p-5">
                <h2 className="font-semibold">Recent movements</h2>
                <ul className="mt-3 divide-y text-sm">
                    {recentMovements.map((m: any) => (
                        <li
                            key={m.id}
                            className="flex flex-wrap justify-between gap-2 py-2"
                        >
                            <span>
                                {m.product?.name} ·{' '}
                                <Badge
                                    tone={
                                        Number(m.quantity) >= 0
                                            ? 'green'
                                            : 'red'
                                    }
                                >
                                    {m.type} {Number(m.quantity) > 0 ? '+' : ''}
                                    {m.quantity}
                                </Badge>
                            </span>
                            <span className="text-gray-500">
                                {new Date(m.created_at).toLocaleString()}{' '}
                                {m.note ? `· ${m.note}` : ''}
                            </span>
                        </li>
                    ))}
                    {recentMovements.length === 0 && (
                        <li className="py-2 text-gray-500">
                            No movements yet.
                        </li>
                    )}
                </ul>
            </Card>
        </>
    );
}
