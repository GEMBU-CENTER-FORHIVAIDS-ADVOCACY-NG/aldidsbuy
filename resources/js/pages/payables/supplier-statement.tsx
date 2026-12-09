import { Head, usePage } from '@inertiajs/react';
import {
    Badge,
    Card,
    PageHeader,
    money,
    statusTone,
} from '@/components/domain-ui';

export default function SupplierStatement({ supplier }: any) {
    const { currentShop } = usePage().props;
    const bills = supplier.bills || [];
    return (
        <>
            <Head title={`Statement — ${supplier.name}`} />
            <PageHeader
                title={`${supplier.name} — statement`}
                subtitle="Print this page to share with the supplier."
                actions={
                    <button
                        className="rounded-lg bg-[var(--theme-brass)] px-4 py-2 text-sm font-medium text-white"
                        onClick={() => window.print()}
                    >
                        Print
                    </button>
                }
            />
            <Card className="print-area p-5">
                <p className="text-sm">
                    Outstanding balance:{' '}
                    <strong>
                        {money(
                            bills.reduce(
                                (s: any, b: any) =>
                                    s + Number(b.due_amount || 0),
                                0,
                            ),
                            currentShop,
                        )}
                    </strong>
                </p>
                <h2 className="mt-5 font-semibold">Bills</h2>
                <table className="mt-2 w-full text-left text-sm">
                    <thead className="text-gray-500">
                        <tr>
                            <th className="py-2 pr-3">Bill</th>
                            <th className="pr-3">PO</th>
                            <th className="pr-3">Due</th>
                            <th className="pr-3 text-right">Total</th>
                            <th className="pr-3 text-right">Paid</th>
                            <th className="pr-3 text-right">Due</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {bills.map((b: any) => (
                            <tr key={b.id} className="border-t">
                                <td className="py-2 pr-3">{b.bill_no}</td>
                                <td className="pr-3">
                                    {b.purchase_order_id || '—'}
                                </td>
                                <td className="pr-3">{b.due_date || '—'}</td>
                                <td className="pr-3 text-right">
                                    {money(b.total, currentShop)}
                                </td>
                                <td className="pr-3 text-right">
                                    {money(b.paid_amount, currentShop)}
                                </td>
                                <td className="pr-3 text-right font-medium">
                                    {money(b.due_amount, currentShop)}
                                </td>
                                <td>
                                    <Badge tone={statusTone(b.status)}>
                                        {b.status}
                                    </Badge>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <h2 className="mt-6 font-semibold">Payments</h2>
                <table className="mt-2 w-full text-left text-sm">
                    <thead className="text-gray-500">
                        <tr>
                            <th className="py-2 pr-3">Date</th>
                            <th className="pr-3">Method</th>
                            <th className="pr-3">Reference</th>
                            <th className="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        {(supplier.payments || []).map((p: any) => (
                            <tr key={p.id} className="border-t">
                                <td className="py-2 pr-3">
                                    {new Date(p.paid_at).toLocaleDateString()}
                                </td>
                                <td className="pr-3 capitalize">{p.method}</td>
                                <td className="pr-3">{p.reference || '—'}</td>
                                <td className="text-right">
                                    {money(p.amount, currentShop)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
        </>
    );
}
