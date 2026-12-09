import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSecondary,
    btnSmall,
    inputCls,
    statusTone,
    TotalsFooter,
} from '@/components/domain-ui';

export default function StockTakes({ stockTakes }: any) {
    const [selectedId, setSelectedId] = useState<any>(null);
    const [counts, setCounts] = useState<any>({});
    const selected =
        stockTakes.data.find((t: any) => t.id === selectedId) ||
        stockTakes.data[0];
    const items = selected
        ? selected.stock_take_items || selected.stockTakeItems || []
        : [];

    const openTake = (take: any) => {
        setSelectedId(take.id);
        const c: any = {};
        (take.stock_take_items || take.stockTakeItems || []).forEach(
            (i: any) => {
                c[i.id] = i.counted_quantity ?? '';
            },
        );
        setCounts(c);
    };

    const saveCounts = (e: any) => {
        e.preventDefault();
        router.put(`/inventory/stock-takes/${selected.id}`, {
            counts: Object.entries(counts)
                .filter(([, v]) => v !== '')
                .map(([id, v]) => ({
                    stock_take_item_id: Number(id),
                    counted_quantity: Number(v),
                })),
        });
    };

    return (
        <>
            <Head title="Stock takes" />
            <PageHeader
                title="Stock takes"
                subtitle="Create a count sheet, enter physical counts, review variances, then approve to post corrections."
                actions={
                    <button
                        className={btnPrimary}
                        onClick={() => router.post('/inventory/stock-takes')}
                    >
                        Start stock take
                    </button>
                }
            />

            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="p-4">
                    <h2 className="font-semibold">Stock takes</h2>
                    <ul className="mt-3 space-y-2 text-sm">
                        {stockTakes.data.map((t: any) => (
                            <li
                                key={t.id}
                                className="flex items-center justify-between"
                            >
                                <button
                                    className="text-[var(--theme-brass-hover)] hover:underline"
                                    onClick={() => openTake(t)}
                                >
                                    Take #{t.id} ·{' '}
                                    {new Date(
                                        t.created_at,
                                    ).toLocaleDateString()}
                                </button>
                                <Badge tone={statusTone(t.status)}>
                                    {t.status}
                                </Badge>
                            </li>
                        ))}
                        {stockTakes.data.length === 0 && (
                            <li className="text-gray-500">None yet.</li>
                        )}
                    </ul>
                    <Pagination links={stockTakes.links} />
                </Card>

                <Card className="p-4 lg:col-span-2">
                    {selected ? (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">
                                    Take #{selected.id} — count sheet
                                </h2>
                                {selected.status !== 'approved' && (
                                    <span className="flex gap-2">
                                        <button
                                            className={btnSmall}
                                            onClick={() =>
                                                router.post(
                                                    `/inventory/stock-takes/${selected.id}/approve`,
                                                )
                                            }
                                        >
                                            Approve & post variances
                                        </button>
                                    </span>
                                )}
                            </div>
                            <form onSubmit={saveCounts} className="mt-3">
                                <div className="max-h-[60vh] overflow-y-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead className="sticky top-0 bg-white text-gray-500">
                                            <tr>
                                                <th className="py-2 pr-3">
                                                    Product
                                                </th>
                                                <th className="pr-3 text-right">
                                                    System
                                                </th>
                                                <th className="pr-3 text-right">
                                                    Counted
                                                </th>
                                                <th className="text-right">
                                                    Variance
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {items.map((i: any) => {
                                                const counted = counts[i.id];
                                                const variance =
                                                    counted === '' ||
                                                    counted === undefined
                                                        ? null
                                                        : Number(counted) -
                                                          Number(
                                                              i.system_quantity,
                                                          );
                                                return (
                                                    <tr
                                                        key={i.id}
                                                        className="border-t"
                                                    >
                                                        <td className="py-1.5 pr-3">
                                                            {i.product?.name}
                                                        </td>
                                                        <td className="pr-3 text-right">
                                                            {Number(
                                                                i.system_quantity,
                                                            )}
                                                        </td>
                                                        <td className="pr-3 text-right">
                                                            <input
                                                                type="number"
                                                                step="0.001"
                                                                min="0"
                                                                className={`${inputCls} w-28! text-right`}
                                                                disabled={
                                                                    selected.status ===
                                                                    'approved'
                                                                }
                                                                value={
                                                                    counted ??
                                                                    ''
                                                                }
                                                                onChange={(e) =>
                                                                    setCounts({
                                                                        ...counts,
                                                                        [i.id]:
                                                                            (
                                                                                e.target as unknown as {
                                                                                    value: string;
                                                                                }
                                                                            )
                                                                                .value,
                                                                    })
                                                                }
                                                            />
                                                        </td>
                                                        <td
                                                            className={`text-right ${variance === null ? '' : variance < 0 ? 'text-red-600' : variance > 0 ? 'text-green-600' : ''}`}
                                                        >
                                                            {variance === null
                                                                ? '—'
                                                                : variance}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>

                                        <TotalsFooter>
                                            <td className="py-2 pr-3">
                                                Grand total
                                            </td>
                                            <td className="py-2 pr-3 text-right">
                                                {items.reduce(
                                                    (sum: any, i: any) =>
                                                        sum +
                                                        Number(
                                                            i.system_quantity ||
                                                                0,
                                                        ),
                                                    0,
                                                )}
                                            </td>
                                            <td className="py-2 pr-3 text-right">
                                                {items
                                                    .filter(
                                                        (i: any) =>
                                                            i.counted_quantity !==
                                                                null &&
                                                            i.counted_quantity !==
                                                                undefined,
                                                    )
                                                    .reduce(
                                                        (sum: any, i: any) =>
                                                            sum +
                                                            Number(
                                                                i.counted_quantity ||
                                                                    0,
                                                            ),
                                                        0,
                                                    )}
                                            </td>
                                            <td className="py-2 text-right">
                                                {items
                                                    .filter(
                                                        (i: any) =>
                                                            i.counted_quantity !==
                                                                null &&
                                                            i.counted_quantity !==
                                                                undefined,
                                                    )
                                                    .reduce(
                                                        (sum: any, i: any) =>
                                                            sum +
                                                            (Number(
                                                                i.counted_quantity ||
                                                                    0,
                                                            ) -
                                                                Number(
                                                                    i.system_quantity ||
                                                                        0,
                                                                )),
                                                        0,
                                                    )}
                                            </td>
                                        </TotalsFooter>
                                    </table>
                                </div>
                                {selected.status !== 'approved' && (
                                    <button className={`${btnSecondary} mt-3`}>
                                        Save counts for review
                                    </button>
                                )}
                            </form>
                        </>
                    ) : (
                        <p className="text-gray-500">
                            Start a stock take to see its count sheet here.
                        </p>
                    )}
                </Card>
            </div>
        </>
    );
}
