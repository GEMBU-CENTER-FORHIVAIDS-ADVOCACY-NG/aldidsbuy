import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    PageHeader,
    Pagination,
    StatCard,
    btnPrimary,
    inputCls,
    TotalsFooter,
} from '@/components/domain-ui';

/** Days from today until the given date (negative when already past). */
function daysUntil(date: any): number | null {
    return date
        ? Math.ceil((new Date(date).getTime() - Date.now()) / 86400000)
        : null;
}

export default function Batches({
    batches,
    totals,
    nearExpiry,
    products,
}: any) {
    const [form, setForm] = useState({
        product_id: '',
        batch_no: '',
        expiry_date: '',
        quantity: '',
    });
    const submit = (e: any) => {
        e.preventDefault();
        router.post(
            '/inventory/batches',
            {
                ...form,
                product_id: Number(form.product_id),
                quantity: Number(form.quantity),
            },
            {
                onSuccess: () =>
                    setForm({
                        product_id: '',
                        batch_no: '',
                        expiry_date: '',
                        quantity: '',
                    }),
            },
        );
    };
    const days = daysUntil;

    return (
        <>
            <Head title="Batches & expiry" />
            <PageHeader
                title="Batches & expiry"
                subtitle="Perishable batches. Creating a batch with a quantity adds opening stock."
            />
            <StatCard label="Expiring within 30 days" value={nearExpiry} />
            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <Card className="h-fit p-5">
                    <h2 className="font-semibold">Add batch</h2>
                    <form onSubmit={submit} className="mt-3 space-y-3">
                        <Field label="Product">
                            <select
                                required
                                className={inputCls}
                                value={form.product_id}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        product_id: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            >
                                <option value="">Select…</option>
                                {products.map((p: any) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Batch no">
                            <input
                                className={inputCls}
                                value={form.batch_no}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        batch_no: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Expiry date">
                            <input
                                type="date"
                                className={inputCls}
                                value={form.expiry_date}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        expiry_date: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Quantity">
                            <input
                                required
                                type="number"
                                step="0.001"
                                min="0"
                                className={inputCls}
                                value={form.quantity}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        quantity: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </Field>
                        <button className={btnPrimary}>Add batch</button>
                    </form>
                </Card>
                <Card className="overflow-x-auto lg:col-span-2">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-3">Product</th>
                                <th className="px-4 py-3">Batch</th>
                                <th className="px-4 py-3">Expiry</th>
                                <th className="px-4 py-3 text-right">Qty</th>
                                <th className="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {batches.data.map((b: any) => {
                                const d = days(b.expiry_date);
                                return (
                                    <tr
                                        key={b.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            {b.product?.name}
                                        </td>
                                        <td className="px-4 py-3">
                                            {b.batch_no || '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {b.expiry_date || '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {Number(b.quantity)}
                                        </td>
                                        <td className="px-4 py-3">
                                            {d === null ? (
                                                <Badge>no expiry</Badge>
                                            ) : d < 0 ? (
                                                <Badge tone="red">
                                                    expired {Math.abs(d)}d ago
                                                </Badge>
                                            ) : d <= 30 ? (
                                                <Badge tone="amber">
                                                    {d}d left
                                                </Badge>
                                            ) : (
                                                <Badge tone="green">
                                                    {d}d left
                                                </Badge>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={3}>
                                Grand total — {totals.batches} batch(es)
                            </td>
                            <td className="px-4 py-3 text-right">
                                {totals.quantity}
                            </td>
                            <td className="px-4 py-3" />
                        </TotalsFooter>
                    </table>
                    <div className="p-4">
                        <Pagination links={batches.links} meta={batches} />
                    </div>
                </Card>
            </div>
        </>
    );
}
