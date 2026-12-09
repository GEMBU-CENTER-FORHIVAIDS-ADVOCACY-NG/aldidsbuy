import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Card,
    EmptyState,
    Field,
    Modal,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSecondary,
    inputCls,
    money,
    TotalsFooter,
    ConfirmDialog,
} from '@/components/domain-ui';
import { usePage } from '@inertiajs/react';

export default function Index({ suppliers, totals, canManage }: any) {
    const { currentShop } = usePage().props;
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({
        name: '',
        phone: '',
        email: '',
        address: '',
        payment_terms_days: 30,
        notes: '',
    });
    const [editing, setEditing] = useState<any>(null);

    const startEdit = (s: any) => {
        setEditing(s);
        setForm({
            name: s.name,
            phone: s.phone || '',
            email: s.email || '',
            address: s.address || '',
            payment_terms_days: s.payment_terms_days,
            notes: s.notes || '',
        });
        setOpen(true);
    };
    const submit = (e: any) => {
        e.preventDefault();
        if (editing)
            router.put(`/suppliers/${editing.id}`, form, {
                onSuccess: () => setOpen(false),
            });
        else
            router.post('/suppliers', form, {
                onSuccess: () => setOpen(false),
            });
    };

    return (
        <>
            <Head title="Suppliers" />
            <PageHeader
                title="Suppliers"
                actions={
                    canManage && (
                        <button
                            className={btnPrimary}
                            onClick={() => {
                                setEditing(null);
                                setForm({
                                    name: '',
                                    phone: '',
                                    email: '',
                                    address: '',
                                    payment_terms_days: 30,
                                    notes: '',
                                });
                                setOpen(true);
                            }}
                        >
                            New supplier
                        </button>
                    )
                }
            />
            {suppliers.data.length === 0 ? (
                <EmptyState>No suppliers yet.</EmptyState>
            ) : (
                <Card className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-3">Supplier</th>
                                <th className="px-4 py-3">Contact</th>
                                <th className="px-4 py-3">Terms</th>
                                <th className="px-4 py-3 text-right">
                                    Outstanding
                                </th>
                                {canManage && (
                                    <th className="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {suppliers.data.map((s: any) => (
                                <tr
                                    key={s.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-4 py-3">
                                        <Link
                                            href={`/suppliers/${s.id}`}
                                            className="font-medium text-[var(--theme-brass-hover)] hover:underline"
                                        >
                                            {s.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-gray-600">
                                        {s.phone || ''}
                                        <span className="block text-xs">
                                            {s.email || ''}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        Net {s.payment_terms_days}d
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium">
                                        {money(s.outstanding || 0, currentShop)}
                                    </td>
                                    {canManage && (
                                        <td className="px-4 py-3 text-right">
                                            <button
                                                className="text-[var(--theme-brass-hover)] hover:underline"
                                                onClick={() => startEdit(s)}
                                            >
                                                Edit
                                            </button>
                                            {' · '}
                                            <button
                                                className="text-red-600 hover:underline"
                                                onClick={() => {
                                                    setConfirmAction({
                                                        title: 'Delete supplier',
                                                        message: `Delete ${s.name}?`,
                                                        confirmLabel: 'Delete',
                                                        action: () =>
                                                            router.delete(
                                                                `/suppliers/${s.id}`,
                                                            ),
                                                    });
                                                }}
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={3}>
                                Grand total — {totals.count} supplier(s)
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.outstanding, currentShop)}
                            </td>
                            {canManage && <td className="px-4 py-3" />}
                        </TotalsFooter>
                    </table>
                </Card>
            )}
            <Pagination links={suppliers.links} meta={suppliers} />

            <Modal
                open={open}
                title={editing ? 'Edit supplier' : 'New supplier'}
                onClose={() => setOpen(false)}
            >
                <form onSubmit={submit} className="space-y-3">
                    <Field label="Name">
                        <input
                            required
                            className={inputCls}
                            value={form.name}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    name: (
                                        e.target as unknown as { value: string }
                                    ).value,
                                })
                            }
                        />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Phone">
                            <input
                                className={inputCls}
                                value={form.phone}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        phone: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Email">
                            <input
                                type="email"
                                className={inputCls}
                                value={form.email}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        email: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Address">
                        <input
                            className={inputCls}
                            value={form.address}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    address: (
                                        e.target as unknown as { value: string }
                                    ).value,
                                })
                            }
                        />
                    </Field>
                    <Field label="Payment terms (days)">
                        <input
                            type="number"
                            min="0"
                            className={inputCls}
                            value={form.payment_terms_days}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    payment_terms_days: Number(
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    ),
                                })
                            }
                        />
                    </Field>
                    <Field label="Notes">
                        <textarea
                            className={inputCls}
                            value={form.notes}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    notes: (
                                        e.target as unknown as { value: string }
                                    ).value,
                                })
                            }
                        />
                    </Field>
                    <div className="flex gap-2">
                        <button className={btnPrimary}>Save</button>
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </Modal>

            <ConfirmDialog
                open={!!confirmAction}
                title={confirmAction?.title || 'Are you sure?'}
                message={confirmAction?.message}
                confirmLabel={confirmAction?.confirmLabel || 'Delete'}
                onClose={() => setConfirmAction(null)}
                onConfirm={() => {
                    confirmAction?.action();
                    setConfirmAction(null);
                }}
            />
        </>
    );
}
