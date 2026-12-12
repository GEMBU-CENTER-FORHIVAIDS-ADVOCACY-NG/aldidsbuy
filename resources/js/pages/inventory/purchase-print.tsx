import { Head, Link, usePage } from '@inertiajs/react';
import { btnSmall, money } from '@/components/domain-ui';

export default function PurchasePrint({ order }: any) {
    const { currentShop } = usePage().props;
    const items = order.purchase_order_items || order.purchaseOrderItems || [];
    return (
        <>
            <Head title={`PO ${order.po_number}`} />
            <button
                className="no-print mb-4 rounded-lg bg-[var(--theme-brass)] px-4 py-2 text-sm font-medium text-white"
                onClick={() => window.print()}
            >
                Print
            </button>
            {items.some((i: any) => Number(i.quantity_received) > 0) && (
                <Link
                    href={`/labels?items=${items
                        .filter(
                            (i: any) => Number(i.quantity_received) > 0,
                        )
                        .map(
                            (i: any) =>
                                `${i.product_id}:${i.quantity_received}`,
                        )
                        .join(',')}`}
                    className={`${btnSmall} no-print mb-4 ml-2`}
                >
                    Print labels for received stock
                </Link>
            )}
            <div className="print-area max-w-3xl rounded-xl border bg-white p-8 shadow-sm">
                <h1 className="text-xl font-bold">{currentShop?.name}</h1>
                <h2 className="mt-4 text-lg font-semibold">
                    Purchase Order {order.po_number}
                </h2>
                <p className="mt-1 text-sm text-gray-600">
                    Supplier: {order.supplier?.name}
                    <br />
                    Status: {order.status} · Expected:{' '}
                    {order.expected_at || '—'}
                </p>
                <table className="mt-6 w-full text-left text-sm">
                    <thead className="border-b">
                        <tr>
                            <th className="py-2">Product</th>
                            <th className="text-right">Qty ordered</th>
                            <th className="text-right">Received</th>
                            <th className="text-right">Unit cost</th>
                            <th className="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((i: any) => (
                            <tr key={i.id} className="border-b">
                                <td className="py-2">{i.product?.name}</td>
                                <td className="text-right">{i.quantity}</td>
                                <td className="text-right">
                                    {i.quantity_received}
                                </td>
                                <td className="text-right">
                                    {money(i.unit_cost, currentShop)}
                                </td>
                                <td className="text-right">
                                    {money(
                                        Math.round(
                                            Number(i.quantity) * i.unit_cost,
                                        ),
                                        currentShop,
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <p className="mt-4 text-right font-semibold">
                    Total: {money(order.total, currentShop)}
                </p>
            </div>
        </>
    );
}
