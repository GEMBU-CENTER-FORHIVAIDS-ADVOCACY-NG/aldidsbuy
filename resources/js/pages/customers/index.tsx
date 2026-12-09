import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    EmptyState,
    Field,
    Modal,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSecondary,
    fromMinor,
    inputCls,
    money,
    toMinor,
    TotalsFooter,
    ConfirmDialog,
} from '@/components/domain-ui';

export default function Index({ customers, totals, filters, canManage }: any) {
    const { currentShop, errors } = usePage().props;
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const decimals = currentShop?.currency_decimals ?? 2;
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({
        name: '',
        phone: '',
        email: '',
        address: '',
        credit_limit_major: '0',
        whatsapp_opt_in: false,
        sms_opt_in: false,
        notes: '',
    });
    const [editing, setEditing] = useState<any>(null);

    const startEdit = (c: any) => {
        setEditing(c);
        setForm({
            name: c.name,
            phone: c.phone,
            email: c.email || '',
            address: c.address || '',
            credit_limit_major: fromMinor(c.credit_limit, decimals),
            whatsapp_opt_in: !!c.whatsapp_opt_in,
            sms_opt_in: !!c.sms_opt_in,
            notes: c.notes || '',
        });
        setOpen(true);
    };

    const submit = (e: any) => {
        e.preventDefault();
        const payload: any = {
            ...form,
            credit_limit: toMinor(form.credit_limit_major, decimals),
        };
        delete payload.credit_limit_major;
        const opts = { onSuccess: () => setOpen(false) };
        if (editing) router.put(`/customers/${editing.id}`, payload, opts);
        else router.post('/customers', payload, opts);
    };

    return (
        <>
            <Head title="Customers" />
            <PageHeader
                title="Customers"
                subtitle="Wallet balances are per shop. Negative = owes on credit."
                actions={
                    <button
                        className={btnPrimary}
                        onClick={() => {
                            setEditing(null);
                            setForm({
                                name: '',
                                phone: '',
                                email: '',
                                address: '',
                                credit_limit_major: '0',
                                whatsapp_opt_in: false,
                                sms_opt_in: false,
                                notes: '',
                            });
                            setOpen(true);
                        }}
                    >
                        New customer
                    </button>
                }
            />

            <Card className="p-4">
                <div className="flex flex-wrap items-end gap-3">
                    <label className="min-w-56 flex-1 text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Search
                        </span>
                        <input
                            className={inputCls}
                            placeholder="Name or phone…"
                            defaultValue={filters.search || ''}
                            onKeyDown={(e) =>
                                e.key === 'Enter' &&
                                router.get(
                                    '/customers',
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
                            defaultChecked={!!filters.debtors}
                            onChange={(e) =>
                                router.get(
                                    '/customers',
                                    {
                                        debtors: e.target.checked
                                            ? '1'
                                            : undefined,
                                    },
                                    { preserveState: true },
                                )
                            }
                        />{' '}
                        Debtors only
                    </label>
                </div>
            </Card>

            {customers.data.length === 0 ? (
                <div className="mt-6">
                    <EmptyState>No customers yet.</EmptyState>
                </div>
            ) : (
                <Card className="mt-6 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-3">Customer</th>
                                <th className="px-4 py-3">Phone</th>
                                <th className="px-4 py-3 text-right">
                                    Credit limit
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Wallet balance
                                </th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {customers.data.map((c: any) => (
                                <tr
                                    key={c.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-4 py-3">
                                        <Link
                                            href={`/customers/${c.id}`}
                                            className="font-medium text-[var(--theme-brass-hover)] hover:underline"
                                        >
                                            {c.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3">{c.phone}</td>
                                    <td className="px-4 py-3 text-right">
                                        {money(c.credit_limit, currentShop)}
                                    </td>
                                    <td
                                        className={`px-4 py-3 text-right font-medium ${c.balance < 0 ? 'text-red-600' : c.balance > 0 ? 'text-green-700' : ''}`}
                                    >
                                        {money(c.balance, currentShop)}
                                    </td>
                                    <td className="px-4 py-3">
                                        {c.is_active ? (
                                            <Badge tone="green">Active</Badge>
                                        ) : (
                                            <Badge>Inactive</Badge>
                                        )}
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-3 text-right">
                                        <Link
                                            href={`/customers/${c.id}`}
                                            className="text-[var(--theme-brass-hover)] hover:underline"
                                        >
                                            Wallet
                                        </Link>
                                        {' · '}
                                        <button
                                            className="text-[var(--theme-brass-hover)] hover:underline"
                                            onClick={() => startEdit(c)}
                                        >
                                            Edit
                                        </button>
                                        {canManage && (
                                            <>
                                                {' · '}
                                                <button
                                                    className="text-red-600 hover:underline"
                                                    onClick={() => {
                                                        setConfirmAction({
                                                            title: 'Delete customer',
                                                            message: `Delete ${c.name}?`,
                                                            confirmLabel:
                                                                'Delete',
                                                            action: () =>
                                                                router.delete(
                                                                    `/customers/${c.id}`,
                                                                ),
                                                        });
                                                    }}
                                                >
                                                    Delete
                                                </button>
                                            </>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={2}>
                                Grand total — {totals.count} customer(s) in
                                filter
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.credit_limit, currentShop)}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.balance, currentShop)}
                            </td>
                            <td
                                className="px-4 py-3 text-xs font-normal text-gray-600"
                                colSpan={2}
                            >
                                Owes {money(totals.debt, currentShop)} · Prepaid{' '}
                                {money(totals.prepaid, currentShop)}
                            </td>
                        </TotalsFooter>
                    </table>
                </Card>
            )}
            <Pagination links={customers.links} meta={customers} />

            <Modal
                open={open}
                title={editing ? 'Edit customer' : 'New customer'}
                onClose={() => setOpen(false)}
            >
                <form onSubmit={submit} className="space-y-3">
                    <Field label="Name" error={errors.name}>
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
                        <Field
                            label="Phone (E.164 preferred)"
                            error={errors.phone}
                        >
                            <input
                                required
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
                    <Field
                        label={`Credit limit (${currentShop?.currency_symbol || ''})`}
                        error={errors.credit_limit}
                    >
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            className={inputCls}
                            value={form.credit_limit_major}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    credit_limit_major: (
                                        e.target as unknown as { value: string }
                                    ).value,
                                })
                            }
                        />
                    </Field>
                    <div className="flex gap-4">
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.whatsapp_opt_in}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        whatsapp_opt_in: e.target.checked,
                                    })
                                }
                            />{' '}
                            WhatsApp opt-in
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.sms_opt_in}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        sms_opt_in: e.target.checked,
                                    })
                                }
                            />{' '}
                            SMS opt-in
                        </label>
                    </div>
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
