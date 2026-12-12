import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSmall,
    inputCls,
} from '@/components/domain-ui';

export default function Adjustments({ adjustments, products }: any) {
    const [reason, setReason] = useState('damage');
    const [note, setNote] = useState('');
    const [items, setItems] = useState([{ product_id: '', quantity: '' }]);
    const formErrors = usePage().props.errors || {};

    const submit = (e: any) => {
        e.preventDefault();
        router.post(
            '/inventory/adjustments',
            {
                reason,
                note,
                items: items.map((i) => ({
                    product_id: Number(i.product_id),
                    quantity: Number(i.quantity),
                })),
            },
            {
                onSuccess: () => {
                    setItems([{ product_id: '', quantity: '' }]);
                    setNote('');
                },
            },
        );
    };

    return (
        <>
            <Head title="Stock adjustments" />
            <PageHeader
                title="Stock adjustments"
                subtitle="Signed quantities: negative for damage/theft/expiry, positive for count corrections. Reason & note required."
            />
            <div className="grid gap-6 lg:grid-cols-5">
                <Card className="p-5 lg:col-span-2">
                    <h2 className="font-semibold">New adjustment</h2>
                    <form onSubmit={submit} className="mt-4 space-y-3">
                        <Field label="Reason">
                            <select
                                className={inputCls}
                                value={reason}
                                onChange={(e) =>
                                    setReason(
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            >
                                <option value="damage">Damage</option>
                                <option value="theft">Theft</option>
                                <option value="count_correction">
                                    Count correction
                                </option>
                                <option value="expiry">Expiry</option>
                                <option value="other">Other</option>
                            </select>
                        </Field>
                        <Field label="Note (required)" error={formErrors.note}>
                            <input
                                required
                                className={inputCls}
                                value={note}
                                onChange={(e) =>
                                    setNote(
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        {items.map((item, idx) => (
                            <div key={idx} className="flex gap-2">
                                <select
                                    required
                                    className={`${inputCls} flex-1`}
                                    value={item.product_id}
                                    onChange={(e) =>
                                        setItems(
                                            items.map((i, j) =>
                                                j === idx
                                                    ? {
                                                          ...i,
                                                          product_id: (
                                                              e.target as unknown as {
                                                                  value: string;
                                                              }
                                                          ).value,
                                                      }
                                                    : i,
                                            ),
                                        )
                                    }
                                >
                                    <option value="">Select product…</option>
                                    {products.map((p: any) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name} ({p.sku})
                                        </option>
                                    ))}
                                </select>
                                <input
                                    required
                                    type="number"
                                    step="0.001"
                                    className={`${inputCls} w-28!`}
                                    placeholder="± qty"
                                    value={item.quantity}
                                    onChange={(e) =>
                                        setItems(
                                            items.map((i, j) =>
                                                j === idx
                                                    ? {
                                                          ...i,
                                                          quantity: (
                                                              e.target as unknown as {
                                                                  value: string;
                                                              }
                                                          ).value,
                                                      }
                                                    : i,
                                            ),
                                        )
                                    }
                                />
                                <button
                                    type="button"
                                    className={btnSmall}
                                    aria-label="Remove item"
                                    onClick={() =>
                                        setItems(
                                            items.filter((_, j) => j !== idx),
                                        )
                                    }
                                >
                                    ✕
                                </button>
                            </div>
                        ))}
                        <button
                            type="button"
                            className={btnSmall}
                            onClick={() =>
                                setItems([
                                    ...items,
                                    { product_id: '', quantity: '' },
                                ])
                            }
                        >
                            + Add line
                        </button>
                        <div>
                            <button
                                className={btnPrimary}
                                disabled={items.length === 0}
                            >
                                Post adjustment
                            </button>
                        </div>
                    </form>
                </Card>
                <Card className="p-5 lg:col-span-3">
                    <h2 className="font-semibold">History</h2>
                    <div className="mt-3 space-y-3">
                        {adjustments.data.map((a: any) => (
                            <div
                                key={a.id}
                                className="rounded-lg border p-3 text-sm"
                            >
                                <p>
                                    <Badge>{a.reason}</Badge>{' '}
                                    <span className="text-gray-500">
                                        {new Date(
                                            a.created_at,
                                        ).toLocaleString()}
                                    </span>{' '}
                                    — {a.note}
                                </p>
                                <ul className="mt-2 text-gray-700">
                                    {(
                                        a.stock_adjustment_items ||
                                        a.stockAdjustmentItems ||
                                        []
                                    ).map((i: any) => (
                                        <li key={i.id}>
                                            {i.product?.name}:{' '}
                                            <span
                                                className={
                                                    Number(i.quantity) >= 0
                                                        ? 'text-green-700'
                                                        : 'text-red-700'
                                                }
                                            >
                                                {i.quantity}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                                <p className="mt-2 border-t pt-2 font-medium">
                                    Total quantity moved:{' '}
                                    {(
                                        a.stock_adjustment_items ||
                                        a.stockAdjustmentItems ||
                                        []
                                    ).reduce(
                                        (sum: any, i: any) =>
                                            sum +
                                            Math.abs(Number(i.quantity || 0)),
                                        0,
                                    )}{' '}
                                    (net{' '}
                                    {(
                                        a.stock_adjustment_items ||
                                        a.stockAdjustmentItems ||
                                        []
                                    ).reduce(
                                        (sum: any, i: any) =>
                                            sum + Number(i.quantity || 0),
                                        0,
                                    )}
                                    )
                                </p>
                            </div>
                        ))}
                        {adjustments.data.length === 0 && (
                            <p className="text-gray-500">No adjustments yet.</p>
                        )}
                    </div>
                    <Pagination links={adjustments.links} meta={adjustments} />
                </Card>
            </div>
        </>
    );
}
