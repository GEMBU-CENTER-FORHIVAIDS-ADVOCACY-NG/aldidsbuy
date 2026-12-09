import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Banknote,
    Boxes,
    CalendarDays,
    CircleDollarSign,
    Clock,
    HandCoins,
    Package,
    Receipt,
    TrendingUp,
    Users,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Badge,
    Card,
    PageHeader,
    btnPrimary,
    money,
} from '@/components/domain-ui';

const CHART_COLORS = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
    'var(--theme-slate-muted)',
];

function fmtCompact(minor: number, shop: any): string {
    const major = (minor || 0) / 100;
    const symbol = shop?.currency_symbol || '₦';
    if (Math.abs(major) >= 1_000_000) {
        return `${symbol}${(major / 1_000_000).toFixed(1)}M`;
    }
    if (Math.abs(major) >= 1_000) {
        return `${symbol}${(major / 1_000).toFixed(1)}k`;
    }
    return `${symbol}${major.toFixed(0)}`;
}

function deltaPct(now: number, prev: number): number | null {
    if (!prev) {
        return null;
    }
    return ((now - prev) / Math.abs(prev)) * 100;
}

function DeltaChip({
    now,
    prev,
    invert = false,
    suffix = '',
}: {
    now: number;
    prev: number;
    invert?: boolean;
    suffix?: string;
}) {
    const pct = deltaPct(now, prev);
    if (pct === null) {
        return <span className="text-gray-400">no comparison period</span>;
    }
    const up = pct >= 0;
    const good = invert ? !up : up;
    return (
        <span
            className={`inline-flex items-center gap-1 rounded-[3px] px-1.5 py-0.5 text-xs font-semibold ${
                good ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'
            }`}
        >
            {up ? '▲' : '▼'} {Math.abs(pct).toFixed(1)}%{suffix}
        </span>
    );
}

function KpiCard({
    label,
    value,
    icon: Icon,
    sub,
}: {
    label: string;
    value: ReactNode;
    icon: LucideIcon;
    sub?: ReactNode;
}) {
    return (
        <Card className="stat-card p-4">
            <div className="flex items-start justify-between gap-2">
                <p className="text-xs font-medium tracking-wide text-gray-500 uppercase">
                    {label}
                </p>
                <span className="rounded-[3px] bg-[var(--theme-brass-dim)] p-1.5 text-[var(--theme-brass-hover)]">
                    <Icon className="h-4 w-4" />
                </span>
            </div>
            <p className="mt-1 text-xl font-bold text-[var(--theme-slate)]">
                {value}
            </p>
            {sub && <div className="mt-1 text-xs text-gray-500">{sub}</div>}
        </Card>
    );
}

function SalesProfitChart({ series, shop }: any) {
    const W = 660;
    const H = 230;
    const left = 52;
    const top = 14;
    const plotW = W - left - 12;
    const plotH = H - top - 30;
    const baseline = top + plotH;
    const max = Math.max(
        1,
        ...series.map((s: any) =>
            Math.max(Number(s.total || 0), Number(s.profit || 0)),
        ),
    );
    const slot = plotW / Math.max(series.length, 1);
    const y = (v: number) => baseline - (Math.max(v, 0) / max) * plotH;
    const gridValues = [0, 0.25, 0.5, 0.75, 1].map((f) => Math.round(max * f));

    return (
        <div>
            <div className="mb-2 flex items-center gap-4 text-xs text-gray-500">
                <span className="flex items-center gap-1.5">
                    <span className="inline-block h-2.5 w-2.5 rounded-[2px] bg-[var(--theme-brass)]" />
                    Sales
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="inline-block h-0.5 w-4 rounded bg-[var(--theme-slate)]" />
                    Profit
                </span>
            </div>
            <svg
                viewBox={`0 0 ${W} ${H}`}
                className="h-auto w-full"
                role="img"
                aria-label="Sales and profit for the last 14 days"
            >
                {gridValues.map((v, i) => (
                    <g key={i}>
                        <line
                            x1={left}
                            x2={W - 12}
                            y1={y(v)}
                            y2={y(v)}
                            stroke="var(--theme-border)"
                            strokeWidth="1"
                        />
                        <text
                            x={left - 6}
                            y={y(v) + 3}
                            textAnchor="end"
                            fontSize="9"
                            fill="var(--theme-slate-muted)"
                        >
                            {fmtCompact(v, shop)}
                        </text>
                    </g>
                ))}
                {series.map((s: any, i: number) => (
                    <rect
                        key={s.day}
                        x={left + i * slot + slot / 2 - 11}
                        y={y(Number(s.total || 0))}
                        width="22"
                        height={Math.max(1, baseline - y(Number(s.total || 0)))}
                        rx="2"
                        fill="var(--theme-brass)"
                        opacity="0.9"
                    >
                        <title>{`${s.day}: sales ${money(Number(s.total || 0), shop)} · profit ${money(Number(s.profit || 0), shop)} (${s.count} sale(s))`}</title>
                    </rect>
                ))}
                <polyline
                    fill="none"
                    stroke="var(--theme-slate)"
                    strokeWidth="2"
                    points={series
                        .map(
                            (s: any, i: number) =>
                                `${left + i * slot + slot / 2},${y(Number(s.profit || 0))}`,
                        )
                        .join(' ')}
                />
                {series.map((s: any, i: number) => (
                    <circle
                        key={`p-${s.day}`}
                        cx={left + i * slot + slot / 2}
                        cy={y(Number(s.profit || 0))}
                        r="3"
                        fill="var(--theme-slate)"
                    />
                ))}
                {series.map((s: any, i: number) =>
                    i % 2 === 0 ? (
                        <text
                            key={`t-${s.day}`}
                            x={left + i * slot + slot / 2}
                            y={H - 8}
                            textAnchor="middle"
                            fontSize="9"
                            fill="var(--theme-slate-muted)"
                        >
                            {String(s.day).slice(5)}
                        </text>
                    ) : null,
                )}
            </svg>
        </div>
    );
}

function Donut({
    data,
    centerLabel,
    shop,
}: {
    data: Array<{ label: string; value: number; color: string }>;
    centerLabel: string;
    shop: any;
}) {
    const total = data.reduce((s, d) => s + d.value, 0);
    if (total <= 0) {
        return (
            <p className="text-sm text-gray-500">
                No data for this period yet.
            </p>
        );
    }
    const r = 54;
    const c = 2 * Math.PI * r;
    const segments = data.map((d) => {
        const frac = d.value / total;
        return { ...d, frac, len: Math.max(0, frac * c - 2) };
    });
    const offsets = segments.map((_, i) =>
        segments.slice(0, i).reduce((sum, s) => sum + s.frac * c, 0),
    );

    return (
        <div className="flex items-center gap-4">
            <svg
                viewBox="0 0 160 160"
                className="h-36 w-36 shrink-0"
                role="img"
                aria-label={centerLabel}
            >
                <g transform="rotate(-90 80 80)">
                    {segments.map((d, i) => (
                        <circle
                            key={i}
                            cx="80"
                            cy="80"
                            r={r}
                            fill="none"
                            stroke={d.color}
                            strokeWidth="22"
                            strokeDasharray={`${d.len} ${c - d.len}`}
                            strokeDashoffset={-offsets[i]}
                        >
                            <title>{`${d.label}: ${money(d.value, shop)} (${(d.frac * 100).toFixed(1)}%)`}</title>
                        </circle>
                    ))}
                </g>
                <text
                    x="80"
                    y="78"
                    textAnchor="middle"
                    fontSize="15"
                    fontWeight="bold"
                    fill="var(--theme-slate)"
                >
                    {fmtCompact(total, shop)}
                </text>
                <text
                    x="80"
                    y="94"
                    textAnchor="middle"
                    fontSize="9"
                    fill="var(--theme-slate-muted)"
                >
                    {centerLabel}
                </text>
            </svg>
            <ul className="min-w-0 flex-1 space-y-1.5 text-sm">
                {data.map((d, i) => (
                    <li key={i} className="flex items-center gap-2">
                        <span
                            className="h-2.5 w-2.5 shrink-0 rounded-[2px]"
                            style={{ background: d.color }}
                        />
                        <span className="min-w-0 flex-1 truncate capitalize">
                            {d.label}
                        </span>
                        <span className="font-medium whitespace-nowrap">
                            {money(d.value, shop)}
                        </span>
                        <span className="w-11 text-right text-xs text-gray-400">
                            {((d.value / total) * 100).toFixed(1)}%
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function Dashboard({
    stats,
    series,
    paymentBreakdown,
    stockByCategory,
    topProducts,
    lowStock,
    recentSales,
}: any) {
    const { currentShop } = usePage().props;
    const maxTopRevenue = Math.max(
        1,
        ...topProducts.map((p: any) => Number(p.revenue || 0)),
    );

    const paymentData = (paymentBreakdown || []).map((p: any, i: number) => ({
        label: p.method,
        value: Number(p.total || 0),
        color: CHART_COLORS[i % CHART_COLORS.length],
    }));
    const stockData = (stockByCategory || []).map((c: any, i: number) => ({
        label: c.label,
        value: Number(c.value || 0),
        color: CHART_COLORS[i % CHART_COLORS.length],
    }));

    const alerts = [
        {
            icon: Package,
            label: 'Low stock items',
            count: stats.low_stock_count,
            href: '/inventory?low_stock=1',
        },
        {
            icon: Package,
            label: 'Out of stock',
            count: stats.out_of_stock_count,
            href: '/inventory?low_stock=1',
        },
        {
            icon: CalendarDays,
            label: 'Expiring within 30 days',
            count: stats.expiring_batches,
            href: '/inventory/batches',
        },
        {
            icon: ArrowLeftRight,
            label: 'Pending transfers',
            count: stats.pending_transfers,
            href: '/inventory/transfers',
        },
        {
            icon: Clock,
            label: 'Held sales',
            count: stats.held_sales,
            href: '/pos',
        },
        {
            icon: Banknote,
            label: 'Open shifts',
            count: stats.open_shifts,
            href: '/shifts',
        },
        {
            icon: HandCoins,
            label: 'Overdue supplier bills',
            count: stats.overdue_bills,
            href: '/payables',
        },
    ];

    return (
        <>
            <Head title="Dashboard" />
            <PageHeader
                title={`${currentShop?.name || 'Shop'} dashboard`}
                subtitle="Today's trading picture for the current shop."
                actions={
                    <Link href="/pos" className={btnPrimary}>
                        Open POS
                    </Link>
                }
            />

            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <KpiCard
                    label="Today's sales"
                    icon={Banknote}
                    value={money(stats.today_sales, currentShop)}
                    sub={
                        <>
                            <DeltaChip
                                now={stats.today_sales}
                                prev={stats.sales_yesterday}
                            />{' '}
                            vs yesterday · {stats.today_count} sale(s)
                        </>
                    }
                />
                <KpiCard
                    label="Today's profit"
                    icon={TrendingUp}
                    value={money(stats.today_profit, currentShop)}
                    sub={`${stats.profit_margin}% margin on today's net sales`}
                />
                <KpiCard
                    label="Average basket"
                    icon={Receipt}
                    value={money(stats.avg_basket, currentShop)}
                    sub={`across ${stats.today_count} completed sale(s) today`}
                />
                <KpiCard
                    label="Sales · last 7 days"
                    icon={CalendarDays}
                    value={money(stats.sales_7d, currentShop)}
                    sub={
                        <>
                            <DeltaChip
                                now={stats.sales_7d}
                                prev={stats.sales_prev_7d}
                            />{' '}
                            vs previous 7 days
                        </>
                    }
                />
                <KpiCard
                    label="Inventory value"
                    icon={Boxes}
                    value={money(stats.inventory_value, currentShop)}
                    sub={`${stats.inventory_units} unit(s) across ${stats.products} product(s)`}
                />
                <KpiCard
                    label="Outstanding credit"
                    icon={Wallet}
                    value={money(stats.outstanding_credit, currentShop)}
                    sub={`prepaid wallet liability ${money(stats.wallet_liability, currentShop)}`}
                />
                <KpiCard
                    label="Low stock alerts"
                    icon={Package}
                    value={stats.low_stock_count}
                    sub={`${stats.out_of_stock_count} completely out of stock`}
                />
                <KpiCard
                    label="Customers"
                    icon={Users}
                    value={stats.customers}
                    sub={`+${stats.new_customers_month} new this month`}
                />
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <Card className="corner-brackets p-5 lg:col-span-2">
                    <h2 className="font-semibold">
                        Sales vs profit — last 14 days
                    </h2>
                    <div className="mt-3">
                        <SalesProfitChart series={series} shop={currentShop} />
                    </div>
                </Card>

                <Card className="corner-brackets p-5">
                    <h2 className="font-semibold">Sales by payment method</h2>
                    <p className="text-xs text-gray-500">
                        Last 14 days, completed sales
                    </p>
                    <div className="mt-4">
                        <Donut
                            data={paymentData}
                            centerLabel="payments"
                            shop={currentShop}
                        />
                    </div>
                </Card>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <Card className="corner-brackets p-5">
                    <h2 className="font-semibold">Stock value by category</h2>
                    <p className="text-xs text-gray-500">
                        At weighted-average cost
                    </p>
                    <div className="mt-4">
                        <Donut
                            data={stockData}
                            centerLabel="stock value"
                            shop={currentShop}
                        />
                    </div>
                </Card>

                <Card className="corner-brackets p-5">
                    <h2 className="font-semibold">Top products</h2>
                    {topProducts.length === 0 ? (
                        <p className="mt-3 text-sm text-gray-500">
                            No sales yet.
                        </p>
                    ) : (
                        <ul className="mt-4 space-y-3 text-sm">
                            {topProducts.map((p: any, i: number) => (
                                <li key={i}>
                                    <div className="flex items-baseline justify-between gap-2">
                                        <span className="min-w-0 truncate">
                                            {p.product_name}{' '}
                                            <span className="text-gray-400">
                                                × {p.quantity}
                                            </span>
                                        </span>
                                        <span className="font-medium whitespace-nowrap">
                                            {money(p.revenue, currentShop)}
                                        </span>
                                    </div>
                                    <div className="mt-1 h-1.5 rounded-full bg-gray-100">
                                        <div
                                            className="h-1.5 rounded-full bg-[var(--theme-brass)]"
                                            style={{
                                                width: `${Math.max(4, (Number(p.revenue || 0) / maxTopRevenue) * 100)}%`,
                                            }}
                                        />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card className="corner-brackets p-5">
                    <h2 className="font-semibold">Needs attention</h2>
                    <ul className="mt-4 divide-y text-sm">
                        {alerts.map((a) => (
                            <li key={a.label}>
                                <Link
                                    href={a.href}
                                    className="flex items-center gap-2 py-2 hover:text-[var(--theme-brass-hover)]"
                                >
                                    <a.icon className="h-4 w-4 shrink-0 text-[var(--theme-brass-hover)]" />
                                    <span className="min-w-0 flex-1 truncate">
                                        {a.label}
                                    </span>
                                    <Badge
                                        tone={a.count > 0 ? 'amber' : 'gray'}
                                    >
                                        {a.count}
                                    </Badge>
                                </Link>
                            </li>
                        ))}
                        <li className="flex items-center gap-2 py-2">
                            <CircleDollarSign className="h-4 w-4 shrink-0 text-[var(--theme-brass-hover)]" />
                            <span className="min-w-0 flex-1 truncate">
                                Returns today
                            </span>
                            <span className="text-xs text-gray-500">
                                {stats.returns_today_count} ·{' '}
                                {money(stats.returns_today_value, currentShop)}
                            </span>
                        </li>
                        <li className="flex items-center gap-2 py-2">
                            <HandCoins className="h-4 w-4 shrink-0 text-[var(--theme-brass-hover)]" />
                            <span className="min-w-0 flex-1 truncate">
                                Payables due
                            </span>
                            <span className="text-xs font-medium">
                                {money(stats.payables_due, currentShop)}
                            </span>
                        </li>
                    </ul>
                    {lowStock.length > 0 && (
                        <div className="mt-3 border-t pt-3">
                            <p className="text-xs font-semibold tracking-wide text-gray-500 uppercase">
                                Lowest stock
                            </p>
                            <ul className="mt-2 space-y-1.5 text-sm">
                                {lowStock.slice(0, 4).map((p: any) => (
                                    <li
                                        key={p.id}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <Link
                                            href={`/inventory/products/${p.id}`}
                                            className="min-w-0 flex-1 truncate text-[var(--theme-brass-hover)] hover:underline"
                                        >
                                            {p.name}
                                        </Link>
                                        <Badge tone="amber">
                                            {p.quantity} left
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </Card>
            </div>

            <Card className="corner-brackets mt-6 p-5">
                <h2 className="font-semibold">Recent sales</h2>
                {recentSales.length === 0 ? (
                    <p className="mt-3 text-sm text-gray-500">No sales yet.</p>
                ) : (
                    <div className="mt-3 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-gray-500">
                                <tr>
                                    <th className="py-2 pr-4">Invoice</th>
                                    <th className="pr-4">Customer</th>
                                    <th className="pr-4">Status</th>
                                    <th className="pr-4">When</th>
                                    <th className="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {recentSales.map((s: any) => (
                                    <tr key={s.id} className="border-t">
                                        <td className="py-2 pr-4">
                                            <Link
                                                className="text-[var(--theme-brass-hover)] hover:underline"
                                                href={`/sales/${s.id}`}
                                            >
                                                {s.invoice_no}
                                            </Link>
                                        </td>
                                        <td className="pr-4">
                                            {s.customer || 'Walk-in'}
                                        </td>
                                        <td className="pr-4">
                                            <Badge
                                                tone={
                                                    s.status === 'completed'
                                                        ? 'green'
                                                        : 'gray'
                                                }
                                            >
                                                {s.status}
                                            </Badge>
                                        </td>
                                        <td className="pr-4 text-gray-500">
                                            {s.sold_at
                                                ? new Date(
                                                      s.sold_at,
                                                  ).toLocaleString()
                                                : '—'}
                                        </td>
                                        <td className="text-right font-medium">
                                            {money(s.total, currentShop)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </>
    );
}
