import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    Modal,
    PageHeader,
    Pagination,
    StatCard,
    btnPrimary,
    btnSecondary,
    inputCls,
    money,
    statusTone,
    toMinor,
    TotalsFooter,
} from '@/components/domain-ui';

export default function Index({ bills, suppliers, payments, totals }: any) {
    const { currentShop, permissions } = usePage().props;
    const decimals = currentShop?.currency_decimals ?? 2;
    const canPay =
        permissions.includes('*') || permissions.includes('payables.manage');
    const [payFor, setPayFor] = useState<any>(null); // supplier
    const [amountMajor, setAmountMajor] = useState('');
    const [method, setMethod] = useState('cash');
    const [reference, setReference] = useState('');
    const [creditFor, setCreditFor] = useState<any>(null);
    const [creditAmount, setCreditAmount] = useState('');

    const overdue = bills.data.filter((b: any) => b.status === 'overdue');
    // eslint-disable-next-line react-hooks/purity -- due-this-week is relative to render time by design
    const nowMs = Date.now();
    const dueThisWeek = bills.data.filter(
        (b: any) =>
            b.due_amount > 0 &&
            b.due_date &&
            new Date(b.due_date).getTime() - nowMs <= 7 * 86400000 &&
            new Date(b.due_date).getTime() - nowMs >= 0,
    );
    const submitPayment = (e: any) => {
        e.preventDefault();
        router.post(
            '/payables/payments',
            {
                supplier_id: payFor.id,
                amount: toMinor(amountMajor, decimals),
                method,
                reference,
            },
            { onSuccess: () => setPayFor(null) },
        );
    };
    const submitCredit = (e: any) => {
        e.preventDefault();
        router.post(
            '/payables/credit-notes',
            {
                supplier_id: creditFor.id,
                amount: toMinor(creditAmount, decimals),
            },
            { onSuccess: () => setCreditFor(null) },
        );
    };

    return (
        <>
            <Head title="Supplier payables" />
            <PageHeader
                title="Supplier payables"
                subtitle="Bills are raised automatically when purchase orders are received. Payments allocate to the oldest bills first."
            />
            <div className="grid grid-cols-3 gap-4">
                <StatCard
                    label="Outstanding"
                    value={money(totals.due, currentShop)}
                    hint={`${totals.bills} bills · billed ${money(totals.billed, currentShop)}`}
                />
                <StatCard
                    label="Due this week"
                    value={money(
                        dueThisWeek.reduce(
                            (s: any, b: any) => s + Number(b.due_amount),
                            0,
                        ),
                        currentShop,
                    )}
                />
                <StatCard label="Overdue bills" value={overdue.length} />
            </div>

            <Card className="mt-6 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3">Bill</th>
                            <th className="px-4 py-3">Supplier</th>
                            <th className="px-4 py-3">Due date</th>
                            <th className="px-4 py-3 text-right">Total</th>
                            <th className="px-4 py-3 text-right">Paid</th>
                            <th className="px-4 py-3 text-right">Due</th>
                            <th className="px-4 py-3">Status</th>
                            {canPay && (
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {bills.data.map((b: any) => (
                            <tr key={b.id} className="border-b last:border-0">
                                <td className="px-4 py-3 font-medium">
                                    {b.bill_no}
                                    <span className="block text-xs text-gray-400">
                                        {b.currency}
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <Link
                                        href={`/payables/suppliers/${b.supplier_id}/statement`}
                                        className="text-[var(--theme-brass-hover)] hover:underline"
                                    >
                                        {b.supplier?.name}
                                    </Link>
                                </td>
                                <td className="px-4 py-3">
                                    {b.due_date || '—'}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(b.total, currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(b.paid_amount, currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right font-semibold">
                                    {money(b.due_amount, currentShop)}
                                </td>
                                <td className="px-4 py-3">
                                    <Badge tone={statusTone(b.status)}>
                                        {b.status}
                                    </Badge>
                                </td>
                                {canPay && (
                                    <td className="whitespace-nowrap px-4 py-3 text-right">
                                        {b.due_amount > 0 && (
                                            <button
                                                className="text-[var(--theme-brass-hover)] hover:underline"
                                                onClick={() => {
                                                    const s = suppliers.find(
                                                        (x: any) =>
                                                            x.id ===
                                                            b.supplier_id,
                                                    );
                                                    setPayFor(
                                                        s || {
                                                            id: b.supplier_id,
                                                            name: b.supplier
                                                                ?.name,
                                                        },
                                                    );
                                                    setAmountMajor('');
                                                }}
                                            >
                                                Pay
                                            </button>
                                        )}
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>

                    <TotalsFooter>
                        <td className="px-4 py-3" colSpan={3}>
                            Grand total — {totals.bills} bill(s)
                        </td>
                        <td className="px-4 py-3 text-right">
                            {money(totals.billed, currentShop)}
                        </td>
                        <td className="px-4 py-3 text-right">
                            {money(totals.paid, currentShop)}
                        </td>
                        <td className="px-4 py-3 text-right">
                            {money(totals.due, currentShop)}
                        </td>
                        <td className="px-4 py-3" colSpan={canPay ? 2 : 1} />
                    </TotalsFooter>
                </table>
                {bills.data.length === 0 && (
                    <p className="p-6 text-center text-gray-500">
                        No supplier bills yet — receive a purchase order to
                        create one.
                    </p>
                )}
                <div className="p-4">
                    <Pagination links={bills.links} meta={bills} />
                </div>
            </Card>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="font-semibold">Supplier balances</h2>
                    <ul className="mt-3 divide-y text-sm">
                        {suppliers.map((s: any) => (
                            <li
                                key={s.id}
                                className="flex flex-wrap items-center justify-between gap-2 py-2"
                            >
                                <Link
                                    href={`/payables/suppliers/${s.id}/statement`}
                                    className="text-[var(--theme-brass-hover)] hover:underline"
                                >
                                    {s.name}
                                </Link>
                                <span className="flex items-center gap-3">
                                    <span className="font-medium">
                                        {money(s.outstanding || 0, currentShop)}
                                    </span>
                                    {canPay && (
                                        <>
                                            <button
                                                className="text-[var(--theme-brass-hover)] hover:underline"
                                                onClick={() => setPayFor(s)}
                                            >
                                                Record payment
                                            </button>
                                            <button
                                                className="text-amber-700 hover:underline"
                                                onClick={() => setCreditFor(s)}
                                            >
                                                Credit note
                                            </button>
                                        </>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
                <Card className="p-5">
                    <h2 className="font-semibold">Recent payments</h2>
                    <ul className="mt-3 divide-y text-sm">
                        {payments.map((p: any) => (
                            <li
                                key={p.id}
                                className="flex justify-between py-2"
                            >
                                <span>
                                    {p.supplier?.name} · {p.method}{' '}
                                    {p.reference ? `· ${p.reference}` : ''}
                                    <span className="block text-xs text-gray-400">
                                        {new Date(p.paid_at).toLocaleString()}
                                    </span>
                                </span>
                                <span className="font-medium">
                                    {money(p.amount, currentShop)}
                                </span>
                            </li>
                        ))}
                        {payments.length === 0 && (
                            <li className="py-2 text-gray-500">
                                No payments recorded.
                            </li>
                        )}
                    </ul>
                </Card>
            </div>

            <Modal
                open={!!payFor}
                title={payFor ? `Pay ${payFor.name}` : ''}
                onClose={() => setPayFor(null)}
            >
                <form onSubmit={submitPayment} className="space-y-3">
                    <Field label="Amount">
                        <input
                            required
                            type="number"
                            step="0.01"
                            min="0"
                            className={inputCls}
                            value={amountMajor}
                            onChange={(e) =>
                                setAmountMajor(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </Field>
                    <Field label="Method">
                        <select
                            className={inputCls}
                            value={method}
                            onChange={(e) =>
                                setMethod(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        >
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="transfer">Bank transfer</option>
                        </select>
                    </Field>
                    <Field label="Reference">
                        <input
                            className={inputCls}
                            value={reference}
                            onChange={(e) =>
                                setReference(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </Field>
                    <p className="text-xs text-gray-500">
                        Allocated automatically to the oldest outstanding bills.
                    </p>
                    <div className="flex gap-2">
                        <button className={btnPrimary}>Record payment</button>
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => setPayFor(null)}
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal
                open={!!creditFor}
                title={creditFor ? `Credit note — ${creditFor.name}` : ''}
                onClose={() => setCreditFor(null)}
            >
                <form onSubmit={submitCredit} className="space-y-3">
                    <Field label="Credit amount (purchase return)">
                        <input
                            required
                            type="number"
                            step="0.01"
                            min="0"
                            className={inputCls}
                            value={creditAmount}
                            onChange={(e) =>
                                setCreditAmount(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </Field>
                    <div className="flex gap-2">
                        <button className={btnPrimary}>Apply credit</button>
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => setCreditFor(null)}
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </Modal>
        </>
    );
}
