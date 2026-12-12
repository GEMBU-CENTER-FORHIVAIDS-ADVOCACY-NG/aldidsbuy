import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    Modal,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSecondary,
    btnSmall,
    fromMinor,
    inputCls,
    money,
    statusTone,
    toMinor,
    EmptyState,
    TotalsFooter,
    StatCard,
    ConfirmDialog,
} from '@/components/domain-ui';

export default function Purchases({
    orders,
    totals,
    suppliers,
    products,
}: any) {
    const { currentShop } = usePage().props;
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const decimals = currentShop?.currency_decimals ?? 2;
    const [createOpen, setCreateOpen] = useState(false);
    const [receiveOrder, setReceiveOrder] = useState<any>(null);
    const [supplierId, setSupplierId] = useState('');
    const [lines, setLines] = useState([
        { product_id: '', quantity: '', unit_cost_major: '' },
    ]);
    const [receiveQtys, setReceiveQtys] = useState<any>({});

    const openReceive = (order: any) => {
        setReceiveOrder(order);
        const qtys: any = {};
        (order.purchase_order_items || order.purchaseOrderItems || []).forEach(
            (i: any) => {
                qtys[i.id] = Number(i.quantity) - Number(i.quantity_received);
            },
        );
        setReceiveQtys(qtys);
    };

    const submitCreate = (e: any) => {
        e.preventDefault();
        router.post(
            '/inventory/purchases',
            {
                supplier_id: Number(supplierId),
                items: lines.map((l) => ({
                    product_id: Number(l.product_id),
                    quantity: Number(l.quantity),
                    unit_cost: toMinor(l.unit_cost_major, decimals),
                })),
            },
            { onSuccess: () => setCreateOpen(false) },
        );
    };

    const submitReceive = (e: any) => {
        e.preventDefault();
        const items = Object.entries(receiveQtys)
            .filter(([, q]) => Number(q) > 0)
            .map(([id, q]) => ({
                purchase_order_item_id: Number(id),
                quantity: Number(q),
            }));
        router.post(
            `/inventory/purchases/${receiveOrder.id}/receive`,
            { items, update_cost: true },
            { onSuccess: () => setReceiveOrder(null) },
        );
    };

    return (
        <>
            <Head title="Purchase orders" />
            <PageHeader
                title="Purchase orders"
                subtitle="Receiving goods updates stock and raises a supplier bill."
                actions={
                    <button
                        className={btnPrimary}
                        onClick={() => setCreateOpen(true)}
                    >
                        New purchase order
                    </button>
                }
            />

            <div className="mb-6 grid grid-cols-3 gap-4">
                <StatCard label="Purchase orders" value={totals.orders} />
                <StatCard
                    label="Grand total (excl. cancelled)"
                    value={money(totals.grand_total, currentShop)}
                />
                <StatCard
                    label="Received orders total"
                    value={money(totals.received_total, currentShop)}
                />
            </div>

            {orders.data.length === 0 ? (
                <EmptyState>
                    No purchase orders yet. Create one to start receiving stock
                    from a supplier.
                </EmptyState>
            ) : (
                <div className="space-y-4">
                    {orders.data.map((o: any) => {
                        const items =
                            o.purchase_order_items ||
                            o.purchaseOrderItems ||
                            [];
                        return (
                            <Card key={o.id} className="p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="font-semibold">
                                        {o.po_number}{' '}
                                        <span className="font-normal text-gray-500">
                                            · {o.supplier?.name}
                                        </span>{' '}
                                        <Badge tone={statusTone(o.status)}>
                                            {o.status}
                                        </Badge>
                                    </p>
                                    <p className="flex items-center gap-2">
                                        <span className="text-sm text-gray-600">
                                            Total {money(o.total, currentShop)}
                                        </span>
                                        <Link
                                            href={`/inventory/purchases/${o.id}/print`}
                                            className={btnSmall}
                                        >
                                            Print
                                        </Link>
                                        {items.some(
                                            (i: any) =>
                                                Number(i.quantity_received) > 0,
                                        ) && (
                                            <Link
                                                href={`/labels?items=${items
                                                    .filter(
                                                        (i: any) =>
                                                            Number(
                                                                i.quantity_received,
                                                            ) > 0,
                                                    )
                                                    .map(
                                                        (i: any) =>
                                                            `${i.product_id}:${i.quantity_received}`,
                                                    )
                                                    .join(',')}`}
                                                className={btnSmall}
                                            >
                                                Print labels
                                            </Link>
                                        )}
                                        {o.status !== 'cancelled' &&
                                            o.status !== 'received' && (
                                                <button
                                                    className={btnSmall}
                                                    onClick={() =>
                                                        openReceive(o)
                                                    }
                                                >
                                                    Receive goods
                                                </button>
                                            )}
                                        {o.status === 'draft' && (
                                            <button
                                                className={btnSmall}
                                                onClick={() =>
                                                    router.post(
                                                        `/inventory/purchases/${o.id}/ordered`,
                                                    )
                                                }
                                            >
                                                Mark ordered
                                            </button>
                                        )}
                                        {o.status !== 'cancelled' &&
                                            o.status !== 'received' && (
                                                <button
                                                    className={`${btnSmall} text-red-600`}
                                                    onClick={() => {
                                                        setConfirmAction({
                                                            title: 'Cancel purchase order',
                                                            message:
                                                                'Cancel this PO?',
                                                            confirmLabel:
                                                                'Cancel PO',
                                                            action: () =>
                                                                router.post(
                                                                    `/inventory/purchases/${o.id}/cancel`,
                                                                ),
                                                        });
                                                    }}
                                                >
                                                    Cancel
                                                </button>
                                            )}
                                    </p>
                                </div>
                                <table className="mt-3 w-full text-left text-sm">
                                    <tbody>
                                        {items.map((i: any) => (
                                            <tr
                                                key={i.id}
                                                className="border-t text-gray-700"
                                            >
                                                <td className="py-1.5 pr-3">
                                                    {i.product?.name}
                                                </td>
                                                <td className="pr-3 text-right">
                                                    {money(
                                                        i.unit_cost,
                                                        currentShop,
                                                    )}{' '}
                                                    × {Number(i.quantity)}
                                                </td>
                                                <td className="text-right text-gray-500">
                                                    received{' '}
                                                    {Number(
                                                        i.quantity_received,
                                                    )}{' '}
                                                    / {Number(i.quantity)}
                                                </td>
                                            </tr>
                                        ))}
                                        <TotalsFooter>
                                            <td className="py-1.5 pr-3">
                                                Grand total
                                            </td>
                                            <td className="py-1.5 pr-3 text-right">
                                                {money(o.total, currentShop)}
                                            </td>
                                            <td className="py-1.5 text-right">
                                                received{' '}
                                                {items.reduce(
                                                    (sum: any, i: any) =>
                                                        sum +
                                                        Number(
                                                            i.quantity_received ||
                                                                0,
                                                        ),
                                                    0,
                                                )}{' '}
                                                /{' '}
                                                {items.reduce(
                                                    (sum: any, i: any) =>
                                                        sum +
                                                        Number(i.quantity || 0),
                                                    0,
                                                )}
                                            </td>
                                        </TotalsFooter>
                                    </tbody>
                                </table>
                            </Card>
                        );
                    })}
                </div>
            )}
            <Pagination links={orders.links} meta={orders} />

            <Modal
                open={createOpen}
                title="New purchase order"
                onClose={() => setCreateOpen(false)}
                wide
            >
                <form onSubmit={submitCreate} className="space-y-3">
                    <Field label="Supplier">
                        <select
                            required
                            className={inputCls}
                            value={supplierId}
                            onChange={(e) =>
                                setSupplierId(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        >
                            <option value="">Select supplier…</option>
                            {suppliers.map((s: any) => (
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
                                        {p.name} (cost{' '}
                                        {fromMinor(p.cost_price, decimals)})
                                    </option>
                                ))}
                            </select>
                            <input
                                required
                                type="number"
                                step="0.001"
                                min="0"
                                className={`${inputCls} w-24!`}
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
                            <input
                                required
                                type="number"
                                step="0.01"
                                min="0"
                                className={`${inputCls} w-32!`}
                                placeholder="Unit cost"
                                value={line.unit_cost_major}
                                onChange={(e) =>
                                    setLines(
                                        lines.map((l, j) =>
                                            j === idx
                                                ? {
                                                      ...l,
                                                      unit_cost_major: (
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
                            <button
                                type="button"
                                className={btnSmall}
                                aria-label="Remove item"
                                onClick={() =>
                                    setLines(lines.filter((_, j) => j !== idx))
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
                            setLines([
                                ...lines,
                                {
                                    product_id: '',
                                    quantity: '',
                                    unit_cost_major: '',
                                },
                            ])
                        }
                    >
                        + Add line
                    </button>
                    <div className="flex gap-2">
                        <button className={btnPrimary}>
                            Create PO (ordered)
                        </button>
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => setCreateOpen(false)}
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal
                open={!!receiveOrder}
                title={receiveOrder ? `Receive ${receiveOrder.po_number}` : ''}
                onClose={() => setReceiveOrder(null)}
                wide
            >
                {receiveOrder && (
                    <form onSubmit={submitReceive} className="space-y-3">
                        {(
                            receiveOrder.purchase_order_items ||
                            receiveOrder.purchaseOrderItems ||
                            []
                        ).map((i: any) => (
                            <div key={i.id} className="flex items-center gap-3">
                                <span className="flex-1 text-sm">
                                    {i.product?.name}{' '}
                                    <span className="text-gray-400">
                                        (outstanding{' '}
                                        {Number(i.quantity) -
                                            Number(i.quantity_received)}
                                        )
                                    </span>
                                </span>
                                <input
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    className={`${inputCls} w-32!`}
                                    value={receiveQtys[i.id] ?? 0}
                                    onChange={(e) =>
                                        setReceiveQtys({
                                            ...receiveQtys,
                                            [i.id]: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                            </div>
                        ))}
                        <p className="text-xs text-gray-500">
                            Product cost prices will be updated to the PO unit
                            costs.
                        </p>
                        <div className="flex gap-2">
                            <button className={btnPrimary}>Receive</button>
                            <button
                                type="button"
                                className={btnSecondary}
                                onClick={() => setReceiveOrder(null)}
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                )}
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
