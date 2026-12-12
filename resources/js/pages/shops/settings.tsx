import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Card,
    Field,
    PageHeader,
    btnDanger,
    btnPrimary,
    btnSecondary,
    btnSmall,
    inputCls,
    ConfirmDialog,
} from '@/components/domain-ui';

export default function Settings({
    shop,
    members,
    invitations,
    roles,
    allPaymentMethods,
    invitationUrl,
}: any) {
    const { permissions } = usePage().props;
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const canManageMembers =
        permissions.includes('*') ||
        permissions.includes('shop.members.manage');
    const form = useForm({
        name: shop.name || '',
        address: shop.address || '',
        phone: shop.phone || '',
        email: shop.email || '',
        currency_code: shop.currency_code,
        currency_symbol: shop.currency_symbol,
        currency_decimals: shop.currency_decimals,
        tax_inclusive: !!shop.tax_inclusive,
        tax_rate_bps: shop.tax_rate_bps,
        allow_negative_stock: !!shop.allow_negative_stock,
        receipt_header: shop.receipt_header || '',
        receipt_footer: shop.receipt_footer || '',
        receipt_paper: shop.receipt_paper || '80mm',
        enabled_payment_methods:
            shop.enabled_payment_methods || allPaymentMethods,
        logo: null as any,
    });
    const [invite, setInvite] = useState({ email: '', role: 'cashier' });
    const [newShop, setNewShop] = useState('');

    const toggleMethod = (method: any) => {
        const current = form.data.enabled_payment_methods;
        form.setData(
            'enabled_payment_methods',
            current.includes(method)
                ? current.filter((m: any) => m !== method)
                : [...current, method],
        );
    };

    return (
        <>
            <Head title="Shop settings" />
            <PageHeader
                title="Shop settings"
                subtitle="Profile, tax, currency, receipt and payment methods for this shop."
            />

            {invitationUrl && (
                <div className="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm">
                    <p className="font-medium">
                        Email delivery failed — share this invitation link
                        manually (it expires in 7 days):
                    </p>
                    <p className="mt-1 break-all text-[var(--theme-brass-hover)]">
                        {invitationUrl}
                    </p>
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="font-semibold">Shop profile & tax</h2>
                    <form
                        className="mt-4 space-y-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.transform((d) => ({ ...d, _method: 'put' }));
                            form.post(`/shops/settings`, {
                                forceFormData: true,
                            });
                        }}
                    >
                        <Field label="Shop name" error={form.errors.name}>
                            <input
                                className={inputCls}
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData(
                                        'name',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Phone">
                                <input
                                    className={inputCls}
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData(
                                            'phone',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                />
                            </Field>
                            <Field label="Email" error={form.errors.email}>
                                <input
                                    type="email"
                                    className={inputCls}
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData(
                                            'email',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <Field label="Address">
                            <input
                                className={inputCls}
                                value={form.data.address}
                                onChange={(e) =>
                                    form.setData(
                                        'address',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Logo" error={form.errors.logo}>
                            <input
                                type="file"
                                accept="image/*"
                                onChange={(e) =>
                                    form.setData('logo', e.target.files?.[0])
                                }
                            />
                        </Field>
                        <div className="grid grid-cols-3 gap-3">
                            <Field label="Currency code">
                                <input
                                    className={inputCls}
                                    maxLength={3}
                                    value={form.data.currency_code}
                                    onChange={(e) =>
                                        form.setData(
                                            'currency_code',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value.toUpperCase(),
                                        )
                                    }
                                />
                            </Field>
                            <Field label="Symbol">
                                <input
                                    className={inputCls}
                                    value={form.data.currency_symbol}
                                    onChange={(e) =>
                                        form.setData(
                                            'currency_symbol',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                />
                            </Field>
                            <Field label="Decimals">
                                <input
                                    type="number"
                                    min="0"
                                    max="3"
                                    className={inputCls}
                                    value={form.data.currency_decimals}
                                    onChange={(e) =>
                                        form.setData(
                                            'currency_decimals',
                                            Number(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            ),
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <Field
                                label="Tax rate (basis points)"
                                error={form.errors.tax_rate_bps}
                            >
                                <input
                                    type="number"
                                    min="0"
                                    max="10000"
                                    className={inputCls}
                                    value={form.data.tax_rate_bps}
                                    onChange={(e) =>
                                        form.setData(
                                            'tax_rate_bps',
                                            Number(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            ),
                                        )
                                    }
                                />
                                <span className="text-xs text-gray-500">
                                    750 = 7.5% VAT
                                </span>
                            </Field>
                            <Field label="Tax mode">
                                <select
                                    className={inputCls}
                                    value={
                                        form.data.tax_inclusive
                                            ? 'inclusive'
                                            : 'exclusive'
                                    }
                                    onChange={(e) =>
                                        form.setData(
                                            'tax_inclusive',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value === 'inclusive',
                                        )
                                    }
                                >
                                    <option value="inclusive">
                                        Prices include tax
                                    </option>
                                    <option value="exclusive">
                                        Add tax on top
                                    </option>
                                </select>
                            </Field>
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.allow_negative_stock}
                                onChange={(e) =>
                                    form.setData(
                                        'allow_negative_stock',
                                        e.target.checked,
                                    )
                                }
                            />
                            Allow negative stock (overselling allowed)
                        </label>
                        <h3 className="pt-2 text-sm font-semibold">Receipt</h3>
                        <div className="grid grid-cols-3 gap-3">
                            <Field label="Paper">
                                <select
                                    className={inputCls}
                                    value={form.data.receipt_paper}
                                    onChange={(e) =>
                                        form.setData(
                                            'receipt_paper',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                >
                                    <option>58mm</option>
                                    <option>80mm</option>
                                    <option>A4</option>
                                </select>
                            </Field>
                            <Field label="Header" className="col-span-2">
                                <input
                                    className={inputCls}
                                    value={form.data.receipt_header}
                                    onChange={(e) =>
                                        form.setData(
                                            'receipt_header',
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <Field label="Footer">
                            <input
                                className={inputCls}
                                value={form.data.receipt_footer}
                                onChange={(e) =>
                                    form.setData(
                                        'receipt_footer',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <h3 className="pt-2 text-sm font-semibold">
                            Enabled payment methods
                        </h3>
                        <div className="flex flex-wrap gap-3">
                            {allPaymentMethods.map((m: any) => (
                                <label
                                    key={m}
                                    className="flex items-center gap-1.5 text-sm capitalize"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data.enabled_payment_methods.includes(
                                            m,
                                        )}
                                        onChange={() => toggleMethod(m)}
                                    />{' '}
                                    {m}
                                </label>
                            ))}
                        </div>
                        <button
                            className={btnPrimary}
                            disabled={form.processing}
                        >
                            Save settings
                        </button>
                    </form>

                    <div className="mt-8 border-t pt-4">
                        <h3 className="text-sm font-semibold text-red-700">
                            Delete this shop
                        </h3>
                        <p className="mt-1 text-xs text-gray-500">
                            Owner only. This cannot be undone.
                        </p>
                        <button
                            className={`${btnDanger} mt-2`}
                            onClick={() => {
                                setConfirmAction({
                                    title: 'Delete shop',
                                    message: `Delete ${shop.name}?`,
                                    confirmLabel: 'Delete shop',
                                    action: () => router.delete('/shops'),
                                });
                            }}
                        >
                            Delete shop
                        </button>
                    </div>
                </Card>

                <div className="space-y-6">
                    <Card className="p-5">
                        <h2 className="font-semibold">Team members</h2>
                        <ul className="mt-3 divide-y text-sm">
                            {members.map((m: any) => (
                                <li
                                    key={m.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2"
                                >
                                    <span>
                                        <span className="font-medium">
                                            {m.name}
                                        </span>{' '}
                                        <span className="text-gray-500">
                                            {m.email}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <select
                                            className="rounded-lg border border-gray-300 px-2 py-1 text-sm"
                                            value={m.role}
                                            disabled={!canManageMembers}
                                            onChange={(e) =>
                                                router.put(
                                                    `/shops/members/${m.id}/role`,
                                                    {
                                                        role: (
                                                            e.target as unknown as {
                                                                value: string;
                                                            }
                                                        ).value,
                                                    },
                                                )
                                            }
                                        >
                                            {roles.map((r: any) => (
                                                <option
                                                    key={r.value}
                                                    value={r.value}
                                                >
                                                    {r.label}
                                                </option>
                                            ))}
                                        </select>
                                        {canManageMembers && (
                                            <button
                                                className="text-red-600 hover:underline"
                                                onClick={() => {
                                                    setConfirmAction({
                                                        title: 'Remove member',
                                                        message: `Remove ${m.email}?`,
                                                        confirmLabel: 'Remove',
                                                        action: () =>
                                                            router.delete(
                                                                `/shops/members/${m.id}`,
                                                            ),
                                                    });
                                                }}
                                            >
                                                Remove
                                            </button>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>

                        {canManageMembers && (
                            <form
                                className="mt-4 flex flex-wrap items-end gap-2 border-t pt-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/shops/invitations', invite, {
                                        onSuccess: () =>
                                            setInvite({
                                                email: '',
                                                role: 'cashier',
                                            }),
                                    });
                                }}
                            >
                                <Field
                                    label="Invite email"
                                    className="min-w-48 flex-1"
                                >
                                    <input
                                        type="email"
                                        required
                                        className={inputCls}
                                        value={invite.email}
                                        onChange={(e) =>
                                            setInvite({
                                                ...invite,
                                                email: (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field label="Role">
                                    <select
                                        className={inputCls}
                                        value={invite.role}
                                        onChange={(e) =>
                                            setInvite({
                                                ...invite,
                                                role: (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            })
                                        }
                                    >
                                        {roles.map((r: any) => (
                                            <option
                                                key={r.value}
                                                value={r.value}
                                            >
                                                {r.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <button className={btnSecondary}>Invite</button>
                            </form>
                        )}

                        {invitations.length > 0 && (
                            <div className="mt-4">
                                <h3 className="text-sm font-semibold">
                                    Pending invitations
                                </h3>
                                <ul className="mt-2 space-y-1 text-sm text-gray-600">
                                    {invitations.map((i: any) => (
                                        <li
                                            key={i.id}
                                            className="flex items-center justify-between"
                                        >
                                            <span>
                                                {i.email} · {i.role} · expires{' '}
                                                {new Date(
                                                    i.expires_at,
                                                ).toLocaleDateString()}
                                            </span>
                                            {canManageMembers && (
                                                <button
                                                    className={btnSmall}
                                                    onClick={() =>
                                                        router.delete(
                                                            `/shops/invitations/${i.id}`,
                                                        )
                                                    }
                                                >
                                                    Revoke
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </Card>

                    <Card className="p-5">
                        <h2 className="font-semibold">Create another shop</h2>
                        <p className="mt-1 text-sm text-gray-500">
                            New branches get their own inventory, customers,
                            wallets and invoice sequence.
                        </p>
                        <form
                            className="mt-3 flex gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(
                                    '/shops',
                                    { name: newShop },
                                    { onSuccess: () => setNewShop('') },
                                );
                            }}
                        >
                            <input
                                required
                                className={inputCls}
                                placeholder="Shop name"
                                value={newShop}
                                onChange={(e) =>
                                    setNewShop(
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                            <button className={btnPrimary}>Create</button>
                        </form>
                    </Card>
                </div>
            </div>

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
