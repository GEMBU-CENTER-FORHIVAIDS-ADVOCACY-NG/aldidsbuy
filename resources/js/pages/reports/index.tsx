import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    PageHeader,
    StatCard,
    btnSecondary,
    inputCls,
    money,
    statusTone,
    TotalsFooter,
} from '@/components/domain-ui';

function Section({ title, children, exportType }: any) {
    const { filters } = usePage().props as any;
    const rangeQs = filters?.from
        ? `?from=${filters.from}&to=${filters.to}`
        : '';
    return (
        <>
            <Card className="report-section p-5">
                <div className="flex items-center justify-between gap-2">
                    <h2 className="font-semibold">{title}</h2>
                    {exportType && (
                        <span className="no-print flex gap-3 text-sm">
                            <a
                                className="text-[var(--theme-brass-hover)] hover:underline"
                                href={`/reports/export/${exportType}${rangeQs}`}
                            >
                                CSV
                            </a>
                            <a
                                className="text-[var(--theme-brass-hover)] hover:underline"
                                href={`/reports/export/${exportType}/pdf${rangeQs}`}
                            >
                                PDF
                            </a>
                            <a
                                className="text-[var(--theme-brass-hover)] hover:underline"
                                href={`/reports/export/${exportType}${rangeQs}${rangeQs ? '&' : '?'}format=xlsx`}
                            >
                                Excel
                            </a>
                        </span>
                    )}
                </div>
                <div className="mt-3">{children}</div>
            </Card>
        </>
    );
}

export default function Index({
    filters,
    summary,
    salesByDay,
    salesByCashier,
    salesByPayment,
    profitByProduct,
    inventoryValuation,
    lowStock,
    debtors,
    walletLiability,
    payableAging,
    shifts,
    movements,
    allShops,
}: any) {
    const { currentShop } = usePage().props;
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const profitTotal = profitByProduct.reduce(
        (s: any, p: any) => s + Number(p.profit || 0),
        0,
    );

    return (
        <>
            <Head title="Reports" />
            <div className="report-print">
                <PageHeader
                    title="Reports"
                    subtitle="All amounts in shop base currency. Per-shop unless noted."
                    actions={
                        <button
                            className={`${btnSecondary} no-print`}
                            onClick={() => window.print()}
                        >
                            Print reports
                        </button>
                    }
                />
                <Card className="no-print mb-6 flex flex-wrap items-end gap-3 p-4">
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            From
                        </span>
                        <input
                            type="date"
                            className={inputCls}
                            value={from}
                            onChange={(e) =>
                                setFrom(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            To
                        </span>
                        <input
                            type="date"
                            className={inputCls}
                            value={to}
                            onChange={(e) =>
                                setTo(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </label>
                    <button
                        className={btnSecondary}
                        onClick={() =>
                            router.get(
                                '/reports',
                                { from, to },
                                { preserveState: true },
                            )
                        }
                    >
                        Apply
                    </button>
                    <span className="ml-auto flex gap-2 text-sm">
                        <a
                            className="text-[var(--theme-brass-hover)] hover:underline"
                            href={`/reports/export/sales?from=${from}&to=${to}`}
                        >
                            Sales CSV
                        </a>
                        <a
                            className="text-[var(--theme-brass-hover)] hover:underline"
                            href={`/reports/export/inventory?from=${from}&to=${to}`}
                        >
                            Inventory CSV
                        </a>
                        <a
                            className="text-[var(--theme-brass-hover)] hover:underline"
                            href={`/reports/export/debtors?from=${from}&to=${to}`}
                        >
                            Debtors CSV
                        </a>
                        <a
                            className="text-[var(--theme-brass-hover)] hover:underline"
                            href={`/reports/export/payables?from=${from}&to=${to}`}
                        >
                            Payables CSV
                        </a>
                    </span>
                </Card>

                <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    <StatCard
                        label="Sales total"
                        value={money(summary.sales_total, currentShop)}
                        hint={`${summary.sales_count} sale(s)`}
                    />
                    <StatCard
                        label="Profit (top products)"
                        value={money(profitTotal, currentShop)}
                    />
                    <StatCard
                        label="Discounts given"
                        value={money(summary.discount, currentShop)}
                    />
                    <StatCard
                        label="Tax collected"
                        value={money(summary.tax, currentShop)}
                    />
                    <StatCard
                        label="New credit (due)"
                        value={money(summary.due, currentShop)}
                    />
                </div>

                <div className="mt-6 grid gap-6 lg:grid-cols-2">
                    <Section title="Sales by day" exportType="sales">
                        <table className="w-full text-left text-sm">
                            <tbody>
                                {salesByDay.map((s: any) => (
                                    <tr
                                        key={s.day}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5">{s.day}</td>
                                        <td className="text-gray-500">
                                            {s.count} sale(s)
                                        </td>
                                        <td className="text-right font-medium">
                                            {money(
                                                Number(s.total),
                                                currentShop,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {salesByDay.length === 0 && (
                                    <tr>
                                        <td className="text-gray-500">
                                            No sales in range.
                                        </td>
                                    </tr>
                                )}
                            </tbody>

                            <TotalsFooter>
                                <td className="py-1.5">Grand total</td>
                                <td className="py-1.5">
                                    {salesByDay.reduce(
                                        (sum: any, r: any) =>
                                            sum + Number(r.count || 0),
                                        0,
                                    )}{' '}
                                    sale(s)
                                </td>
                                <td className="py-1.5 text-right">
                                    {money(
                                        salesByDay.reduce(
                                            (sum: any, r: any) =>
                                                sum + Number(r.total || 0),
                                            0,
                                        ),
                                        currentShop,
                                    )}
                                </td>
                            </TotalsFooter>
                        </table>
                    </Section>

                    <Section
                        title="Sales by cashier & payment method"
                        exportType="cashiers"
                    >
                        <table className="w-full text-left text-sm">
                            <tbody>
                                {salesByCashier.map((s: any, i: any) => (
                                    <tr
                                        key={i}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5">
                                            {s.cashier || '—'}
                                        </td>
                                        <td className="text-gray-500">
                                            {s.count} sale(s)
                                        </td>
                                        <td className="text-right font-medium">
                                            {money(s.total, currentShop)}
                                        </td>
                                    </tr>
                                ))}
                                {salesByPayment.length > 0 && (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="pt-3 text-xs font-medium uppercase text-gray-400"
                                        >
                                            By payment method
                                        </td>
                                    </tr>
                                )}
                                {salesByPayment.map((p: any) => (
                                    <tr
                                        key={'pay' + p.method}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5 capitalize">
                                            {p.method}
                                        </td>
                                        <td />
                                        <td className="text-right font-medium">
                                            {money(
                                                Number(p.total),
                                                currentShop,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <TotalsFooter>
                                <td className="py-1.5" colSpan={2}>
                                    Total payments
                                </td>
                                <td className="py-1.5 text-right">
                                    {money(
                                        salesByPayment.reduce(
                                            (sum: any, r: any) =>
                                                sum + Number(r.total || 0),
                                            0,
                                        ),
                                        currentShop,
                                    )}
                                </td>
                            </TotalsFooter>
                        </table>
                    </Section>

                    <Section
                        title="Profit by product (cost snapshots)"
                        exportType="profit"
                    >
                        <table className="w-full text-left text-sm">
                            <tbody>
                                {profitByProduct.map((p: any, i: any) => (
                                    <tr
                                        key={i}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5">
                                            {p.product_name}
                                        </td>
                                        <td className="text-gray-500">
                                            × {Number(p.qty)}
                                        </td>
                                        <td className="text-right">
                                            {money(
                                                Number(p.revenue),
                                                currentShop,
                                            )}
                                        </td>
                                        <td className="text-right font-medium text-green-700">
                                            {money(
                                                Number(p.profit),
                                                currentShop,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {profitByProduct.length === 0 && (
                                    <tr>
                                        <td className="text-gray-500">
                                            No sales in range.
                                        </td>
                                    </tr>
                                )}
                            </tbody>

                            <TotalsFooter>
                                <td className="py-1.5">Grand total (shown)</td>
                                <td className="py-1.5">
                                    {profitByProduct.reduce(
                                        (sum: any, r: any) =>
                                            sum + Number(r.qty || 0),
                                        0,
                                    )}
                                </td>
                                <td className="py-1.5 text-right">
                                    {money(
                                        profitByProduct.reduce(
                                            (sum: any, r: any) =>
                                                sum + Number(r.revenue || 0),
                                            0,
                                        ),
                                        currentShop,
                                    )}
                                </td>
                                <td className="py-1.5 text-right">
                                    {money(
                                        profitByProduct.reduce(
                                            (sum: any, r: any) =>
                                                sum + Number(r.profit || 0),
                                            0,
                                        ),
                                        currentShop,
                                    )}
                                </td>
                            </TotalsFooter>
                        </table>
                    </Section>

                    <Section title="Inventory valuation" exportType="inventory">
                        <p className="text-sm">
                            Total value:{' '}
                            <strong>
                                {money(
                                    inventoryValuation.total_value,
                                    currentShop,
                                )}
                            </strong>
                        </p>
                        <table className="mt-2 w-full text-left text-sm">
                            <tbody>
                                {inventoryValuation.items.map(
                                    (i: any, idx: any) => (
                                        <tr
                                            key={idx}
                                            className="border-b last:border-0"
                                        >
                                            <td className="py-1.5">{i.name}</td>
                                            <td className="text-gray-500">
                                                {i.quantity}
                                            </td>
                                            <td className="text-right font-medium">
                                                {money(i.value, currentShop)}
                                            </td>
                                        </tr>
                                    ),
                                )}
                            </tbody>

                            <TotalsFooter>
                                <td className="py-1.5" colSpan={2}>
                                    Grand total (all stock)
                                </td>
                                <td className="py-1.5 text-right">
                                    {money(
                                        inventoryValuation.total_value,
                                        currentShop,
                                    )}
                                </td>
                            </TotalsFooter>
                        </table>
                    </Section>

                    <Section title="Low stock / reorder" exportType="lowstock">
                        {lowStock.length === 0 ? (
                            <p className="text-sm text-gray-500">
                                Nothing at reorder level.
                            </p>
                        ) : (
                            <table className="w-full text-left text-sm">
                                <tbody>
                                    {lowStock.map((p: any, i: any) => (
                                        <tr
                                            key={i}
                                            className="border-b last:border-0"
                                        >
                                            <td className="py-1.5">{p.name}</td>
                                            <td>
                                                <Badge tone="amber">
                                                    {p.quantity} on hand
                                                </Badge>
                                            </td>
                                            <td className="text-right text-gray-500">
                                                reorder at {p.reorder_level}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </Section>

                    <Section
                        title="Debtors & wallet liability"
                        exportType="debtors"
                    >
                        <p className="text-sm">
                            Prepaid wallet liability:{' '}
                            <strong>
                                {money(walletLiability, currentShop)}
                            </strong>
                        </p>
                        <table className="mt-2 w-full text-left text-sm">
                            <tbody>
                                {debtors.map((d: any, i: any) => (
                                    <tr
                                        key={i}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5">
                                            <Link
                                                href={`/customers/${d.customer_id || ''}`}
                                                className="text-[var(--theme-brass-hover)] hover:underline"
                                            >
                                                {d.name}
                                            </Link>
                                        </td>
                                        <td className="text-right font-medium text-red-600">
                                            {money(
                                                Math.abs(d.balance),
                                                currentShop,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {debtors.length === 0 && (
                                    <tr>
                                        <td className="text-gray-500">
                                            No debtors.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                        <p className="mt-3 text-xs text-gray-500">
                            Supplier payables aging — current{' '}
                            {money(payableAging.current, currentShop)} · 1–30d{' '}
                            {money(payableAging['1-30'], currentShop)} · 31–60d{' '}
                            {money(payableAging['31-60'], currentShop)} · 60+d{' '}
                            {money(payableAging['60+'], currentShop)} · total{' '}
                            {money(payableAging.total, currentShop)}{' '}
                            <span className="no-print">
                                ·{' '}
                                <a
                                    className="text-[var(--theme-brass-hover)] hover:underline"
                                    href={`/reports/export/payables?from=${from}&to=${to}`}
                                >
                                    Payables CSV
                                </a>{' '}
                                ·{' '}
                                <a
                                    className="text-[var(--theme-brass-hover)] hover:underline"
                                    href={`/reports/export/payables/pdf?from=${from}&to=${to}`}
                                >
                                    Payables PDF
                                </a>
                            </span>
                        </p>
                    </Section>

                    <Section title="Shift reconciliation" exportType="shifts">
                        <table className="w-full text-left text-sm">
                            <tbody>
                                {shifts.map((s: any, i: any) => (
                                    <tr
                                        key={i}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5">
                                            {s.cashier}{' '}
                                            <Badge tone={statusTone(s.status)}>
                                                {s.status}
                                            </Badge>
                                        </td>
                                        <td className="text-right">
                                            exp{' '}
                                            {s.expected_cash !== null
                                                ? money(
                                                      s.expected_cash,
                                                      currentShop,
                                                  )
                                                : '—'}
                                        </td>
                                        <td className="text-right">
                                            counted{' '}
                                            {s.closing_counted !== null
                                                ? money(
                                                      s.closing_counted,
                                                      currentShop,
                                                  )
                                                : '—'}
                                        </td>
                                        <td className="text-right font-medium">
                                            {s.variance !== null
                                                ? money(s.variance, currentShop)
                                                : '—'}
                                        </td>
                                    </tr>
                                ))}
                                {shifts.length === 0 && (
                                    <tr>
                                        <td className="text-gray-500">
                                            No shifts in range.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </Section>

                    <Section title="Stock movements" exportType="movements">
                        <ul className="text-sm">
                            {movements.map((m: any) => (
                                <li
                                    key={m.id}
                                    className="flex justify-between border-b py-1.5 last:border-0"
                                >
                                    <span>
                                        {m.product?.name} · {m.type}
                                    </span>
                                    <span
                                        className={
                                            Number(m.quantity) >= 0
                                                ? 'text-green-700'
                                                : 'text-red-600'
                                        }
                                    >
                                        {m.quantity}
                                    </span>
                                </li>
                            ))}
                            {movements.length === 0 && (
                                <li className="text-gray-500">
                                    No movements in range.
                                </li>
                            )}

                            <li className="flex justify-between border-t-2 border-gray-200 py-1.5 font-semibold">
                                <span>Net movement (shown)</span>
                                <span>
                                    {movements.reduce(
                                        (sum: any, m: any) =>
                                            sum + Number(m.quantity || 0),
                                        0,
                                    )}{' '}
                                    ·{' '}
                                    {money(
                                        movements.reduce(
                                            (sum: any, m: any) =>
                                                sum +
                                                Number(m.quantity || 0) *
                                                    Number(m.unit_cost || 0),
                                            0,
                                        ),
                                        currentShop,
                                    )}
                                </span>
                            </li>
                        </ul>
                    </Section>
                </div>

                {allShops && (
                    <Section title="All shops (owner summary — today's sales; amounts in each shop's currency)">
                        <table className="w-full text-left text-sm">
                            <tbody>
                                {allShops.map((s: any, i: any) => (
                                    <tr
                                        key={i}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-1.5">{s.name}</td>
                                        <td className="text-right font-medium">
                                            {s.today_sales.toLocaleString()}{' '}
                                            {s.currency} minor
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Section>
                )}
            </div>
        </>
    );
}
