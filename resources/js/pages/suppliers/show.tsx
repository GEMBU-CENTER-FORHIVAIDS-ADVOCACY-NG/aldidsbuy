import { Head, Link } from '@inertiajs/react';
import {
    Badge,
    Card,
    PageHeader,
    money,
    statusTone,
    TotalsFooter,
} from '@/components/domain-ui';
import { usePage } from '@inertiajs/react';

export default function Show({ supplier }: any) {
    const { currentShop } = usePage().props;
    return (
        <>
            <Head title={supplier.name} />
            <PageHeader
                title={supplier.name}
                subtitle={`${supplier.phone || ''} ${supplier.email || ''} · Net ${supplier.payment_terms_days} days`}
                actions={
                    <Link
                        href={`/payables/suppliers/${supplier.id}/statement`}
                        className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50"
                    >
                        Supplier statement
                    </Link>
                }
            />
            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="font-semibold">
                        Bills — outstanding{' '}
                        {money(supplier.balance_owed, currentShop)}
                    </h2>
                    <table className="mt-3 w-full text-left text-sm">
                        <thead className="text-gray-500">
                            <tr>
                                <th className="py-2 pr-3">Bill</th>
                                <th className="pr-3">Due</th>
                                <th className="pr-3 text-right">Total</th>
                                <th className="pr-3 text-right">Due</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(supplier.bills || []).map((b: any) => (
                                <tr key={b.id} className="border-t">
                                    <td className="py-2 pr-3">{b.bill_no}</td>
                                    <td className="pr-3">
                                        {b.due_date || '—'}
                                    </td>
                                    <td className="pr-3 text-right">
                                        {money(b.total, currentShop)}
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

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={2}>
                                Grand total
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(
                                    (supplier.bills || []).reduce(
                                        (sum: any, b: any) =>
                                            sum + Number(b.total || 0),
                                        0,
                                    ),
                                    currentShop,
                                )}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(
                                    (supplier.bills || []).reduce(
                                        (sum: any, b: any) =>
                                            sum + Number(b.due_amount || 0),
                                        0,
                                    ),
                                    currentShop,
                                )}
                            </td>
                            <td className="px-4 py-3" />
                        </TotalsFooter>

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={3}>
                                Grand total paid
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(
                                    (supplier.payments || []).reduce(
                                        (sum: any, pay: any) =>
                                            sum + Number(pay.amount || 0),
                                        0,
                                    ),
                                    currentShop,
                                )}
                            </td>
                        </TotalsFooter>
                    </table>
                </Card>
                <Card className="p-5">
                    <h2 className="font-semibold">Payment history</h2>
                    <table className="mt-3 w-full text-left text-sm">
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
                                        {new Date(
                                            p.paid_at,
                                        ).toLocaleDateString()}
                                    </td>
                                    <td className="pr-3 capitalize">
                                        {p.method}
                                    </td>
                                    <td className="pr-3">
                                        {p.reference || '—'}
                                    </td>
                                    <td className="text-right font-medium">
                                        {money(p.amount, currentShop)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            </div>
        </>
    );
}
