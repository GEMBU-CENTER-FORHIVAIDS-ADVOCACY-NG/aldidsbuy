import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    PageHeader,
    btnPrimary,
    btnSmall,
    inputCls,
    statusTone,
    ConfirmDialog,
} from '@/components/domain-ui';

function TransferCard({ t, actions }: any) {
    const items = t.stock_transfer_items || t.stockTransferItems || [];
    return (
        <>
            <div className="rounded-lg border p-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm font-medium">
                        {t.shop?.name
                            ? `${t.shop.name} → this shop`
                            : `→ ${t.destination_shop?.name || 'destination'}`}{' '}
                        <Badge tone={statusTone(t.status)}>{t.status}</Badge>
                    </p>
                    <span className="flex gap-2">{actions}</span>
                </div>
                <ul className="mt-2 text-sm text-gray-700">
                    {items.map((i: any) => (
                        <li key={i.id}>
                            {i.product?.name}: {Number(i.quantity)}
                        </li>
                    ))}
                </ul>
                <p className="mt-2 border-t pt-2 text-sm font-medium">
                    Total quantity:{' '}
                    {items.reduce(
                        (sum: any, i: any) => sum + Number(i.quantity || 0),
                        0,
                    )}
                </p>
            </div>
        </>
    );
}

export default function Transfers({
    outgoing,
    incoming,
    otherShops,
    products,
}: any) {
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const [dest, setDest] = useState('');
    const [lines, setLines] = useState([{ product_id: '', quantity: '' }]);

    const submit = (e: any) => {
        e.preventDefault();
        router.post(
            '/inventory/transfers',
            {
                destination_shop_id: Number(dest),
                items: lines.map((l) => ({
                    product_id: Number(l.product_id),
                    quantity: Number(l.quantity),
                })),
            },
            { onSuccess: () => setLines([{ product_id: '', quantity: '' }]) },
        );
    };

    return (
        <>
            <Head title="Stock transfers" />
            <PageHeader
                title="Inter-shop transfers"
                subtitle="Create → dispatch (deducts at source) → receive at destination."
            />
            <div className="grid gap-6 lg:grid-cols-2">
                <div className="space-y-4">
                    <Card className="p-5">
                        <h2 className="font-semibold">
                            New transfer from this shop
                        </h2>
                        <form onSubmit={submit} className="mt-3 space-y-3">
                            <Field label="Destination shop">
                                <select
                                    required
                                    className={inputCls}
                                    value={dest}
                                    onChange={(e) =>
                                        setDest(
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                >
                                    <option value="">Select…</option>
                                    {otherShops.map((s: any) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {lines.map((line, idx) => (
                                <div key={idx} className="flex gap-2">
                                    <select
                                        required
                                        className={`${inputCls} flex-1`}
                                        value={line.product_id}
                                        onChange={(e) =>
                                            setLines(
                                                lines.map((l, j) =>
                                                    j === idx
                                                        ? {
                                                              ...l,
                                                              product_id: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : l,
                                                ),
                                            )
                                        }
                                    >
                                        <option value="">Product…</option>
                                        {products.map((p: any) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        required
                                        type="number"
                                        step="0.001"
                                        min="0"
                                        className={`${inputCls} w-28!`}
                                        placeholder="Qty"
                                        value={line.quantity}
                                        onChange={(e) =>
                                            setLines(
                                                lines.map((l, j) =>
                                                    j === idx
                                                        ? {
                                                              ...l,
                                                              quantity: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : l,
                                                ),
                                            )
                                        }
                                    />
                                </div>
                            ))}
                            <button
                                type="button"
                                className={btnSmall}
                                onClick={() =>
                                    setLines([
                                        ...lines,
                                        { product_id: '', quantity: '' },
                                    ])
                                }
                            >
                                + Add line
                            </button>
                            <div>
                                <button className={btnPrimary}>
                                    Create transfer
                                </button>
                            </div>
                        </form>
                    </Card>
                    <div className="space-y-3">
                        <h3 className="font-semibold">Outgoing</h3>
                        {outgoing.map((t: any) => (
                            <TransferCard
                                key={t.id}
                                t={t}
                                actions={
                                    t.status === 'pending' && (
                                        <button
                                            className={btnSmall}
                                            onClick={() =>
                                                router.post(
                                                    `/inventory/transfers/${t.id}/dispatch`,
                                                )
                                            }
                                        >
                                            Dispatch
                                        </button>
                                    )
                                }
                            />
                        ))}
                        {outgoing.length === 0 && (
                            <p className="text-sm text-gray-500">
                                No outgoing transfers.
                            </p>
                        )}
                    </div>
                </div>
                <div className="space-y-3">
                    <h3 className="font-semibold">Incoming to this shop</h3>
                    {incoming.map((t: any) => (
                        <TransferCard
                            key={t.id}
                            t={t}
                            actions={
                                t.status === 'in_transit' && (
                                    <button
                                        className={btnSmall}
                                        onClick={() => {
                                            setConfirmAction({
                                                title: 'Receive transfer',
                                                message:
                                                    'Receive this transfer into this shop?',
                                                confirmLabel: 'Receive',
                                                action: () =>
                                                    router.post(
                                                        `/inventory/transfers/${t.id}/receive`,
                                                    ),
                                            });
                                        }}
                                    >
                                        Receive
                                    </button>
                                )
                            }
                        />
                    ))}
                    {incoming.length === 0 && (
                        <p className="text-sm text-gray-500">
                            No incoming transfers. Switch to the destination
                            shop to receive dispatched stock.
                        </p>
                    )}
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
