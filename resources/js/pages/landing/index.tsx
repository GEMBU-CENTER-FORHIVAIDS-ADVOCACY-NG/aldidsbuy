import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Barcode,
    BarChart3,
    Boxes,
    Check,
    ClipboardList,
    HandCoins,
    MessageSquare,
    Package,
    Printer,
    ShieldCheck,
    ShoppingCart,
    Store,
    Truck,
    Users,
    Wallet,
} from 'lucide-react';
import type { ReactNode } from 'react';

const primaryBtn =
    'inline-flex items-center justify-center gap-2 rounded-[3px] bg-[var(--theme-brass)] px-6 py-3 text-base font-semibold text-white shadow-[var(--theme-shadow-md)] transition hover:bg-[var(--theme-brass-hover)]';
const secondaryBtn =
    'inline-flex items-center justify-center gap-2 rounded-[3px] border border-[var(--theme-border-heavy)] bg-white px-6 py-3 text-base font-semibold text-[var(--theme-slate)] shadow-[var(--theme-shadow-soft)] transition hover:border-[var(--theme-brass)] hover:text-[var(--theme-brass-hover)]';
const navLink =
    'text-sm font-medium text-[var(--theme-slate-dim)] transition hover:text-[var(--theme-brass-hover)]';

const FEATURES = [
    {
        icon: ShoppingCart,
        title: 'Till-ready POS',
        body: 'Scan/search, variant & wholesale-tier pricing, split payments, held sales, shifts with float counts, voids and returns — stock and wallet move atomically with every sale.',
    },
    {
        icon: Boxes,
        title: 'Inventory ledger',
        body: 'Every movement is recorded: purchases, transfers, adjustments, stock takes, and batch/expiry tracking. Balances reconcile against the ledger, never edited by hand.',
    },
    {
        icon: Wallet,
        title: 'Customer credit',
        body: 'Per-shop wallets with credit limits, top-ups, repayments, statements, and FIFO debt aging — plus queued SMS/WhatsApp reminders before balances go stale.',
    },
    {
        icon: Truck,
        title: 'Suppliers & payables',
        body: 'Purchase orders become receiving notes, supplier bills, and oldest-first payments automatically, with credit notes and per-supplier statements.',
    },
    {
        icon: MessageSquare,
        title: 'Queued receipts',
        body: 'Receipts, wallet confirmations, and debt reminders send through a background queue (Termii SMS or WhatsApp Cloud) with delivery webhooks, retry-with-backoff, and opt-outs respected.',
    },
    {
        icon: BarChart3,
        title: 'Reports that export',
        body: 'Sales, profit, stock, debtors, and cashier/shift views with grand totals — printable, or downloaded as CSV, Excel, or PDF with date filters.',
    },
];

const WORKFLOW = [
    {
        time: 'Morning',
        title: 'Receive the delivery',
        body: 'Mark the purchase order received: stock lands in the ledger, the supplier bill is raised, and barcode labels for the new stock print in one pass.',
    },
    {
        time: 'Trading hours',
        title: 'Sell at the POS',
        body: 'Cashiers ring up variants and price tiers, take split payments across cash/card/transfer/wallet, and put credit sales straight onto the customer wallet.',
    },
    {
        time: 'Evening',
        title: 'Close, chase, report',
        body: 'Shifts close against counted cash, debtors get queued reminders, and owners review the day’s sales-vs-profit in the dashboard.',
    },
];

function SectionHeading({
    eyebrow,
    title,
    body,
}: {
    eyebrow: string;
    title: string;
    body?: string;
}) {
    return (
        <div className="mx-auto max-w-2xl text-center">
            <p className="text-xs font-bold tracking-[0.2em] text-[var(--theme-brass-hover)] uppercase">
                {eyebrow}
            </p>
            <h2 className="mt-2 text-3xl font-bold tracking-tight text-[var(--theme-slate)] sm:text-4xl">
                {title}
            </h2>
            {body && (
                <p className="mt-3 text-base text-[var(--theme-slate-dim)]">
                    {body}
                </p>
            )}
        </div>
    );
}

function CheckList({ items }: { items: string[] }) {
    return (
        <ul className="mt-5 space-y-2.5">
            {items.map((item) => (
                <li
                    key={item}
                    className="flex items-start gap-2.5 text-sm text-[var(--theme-slate-dim)]"
                >
                    <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-[var(--theme-brass-dim)] text-[var(--theme-brass-hover)]">
                        <Check className="size-3.5" aria-hidden />
                    </span>
                    <span>{item}</span>
                </li>
            ))}
        </ul>
    );
}

/** Decorative product mock — a miniature of the real POS screen. */
function PosMock() {
    const lines = [
        { name: 'Rice 5kg', meta: '2 × ₦4,200.00', total: '₦8,400.00' },
        { name: 'Groundnut Oil 1L', meta: '1 × ₦1,100.00', total: '₦1,100.00' },
        { name: 'Indomie 12-pack', meta: '3 × ₦650.00', total: '₦1,950.00' },
    ];
    return (
        <div
            aria-hidden
            className="relative mx-auto w-full max-w-md lg:max-w-none"
        >
            <div className="corner-brackets rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] shadow-[var(--theme-shadow-lg)]">
                <div className="flex items-center justify-between border-b border-[var(--theme-border)] px-5 py-3.5">
                    <span className="flex items-center gap-2 text-sm font-semibold text-[var(--theme-slate)]">
                        <Store className="size-4 text-[var(--theme-brass)]" />
                        AldidsBuy Main · POS
                    </span>
                    <span className="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">
                        Shift open
                    </span>
                </div>
                <div className="space-y-3 px-5 py-4">
                    {lines.map((line) => (
                        <div
                            key={line.name}
                            className="flex items-baseline justify-between gap-3 text-sm"
                        >
                            <span>
                                <span className="font-medium text-[var(--theme-slate)]">
                                    {line.name}
                                </span>{' '}
                                <span className="text-xs text-[var(--theme-slate-muted)]">
                                    {line.meta}
                                </span>
                            </span>
                            <span className="font-semibold text-[var(--theme-slate)]">
                                {line.total}
                            </span>
                        </div>
                    ))}
                    <div className="flex items-baseline justify-between border-t border-dashed border-[var(--theme-border-mid)] pt-3">
                        <span className="text-sm text-[var(--theme-slate-dim)]">
                            Total (incl. VAT)
                        </span>
                        <span className="text-lg font-bold text-[var(--theme-slate)]">
                            ₦11,450.00
                        </span>
                    </div>
                    <div className="flex gap-2 pt-1">
                        <span className="rounded-[3px] bg-[var(--theme-brass)] px-4 py-2 text-sm font-semibold text-white">
                            Complete sale
                        </span>
                        <span className="rounded-[3px] border border-[var(--theme-border-heavy)] px-4 py-2 text-sm font-medium text-[var(--theme-slate-dim)]">
                            Hold
                        </span>
                        <span className="rounded-[3px] border border-[var(--theme-border-heavy)] px-4 py-2 text-sm font-medium text-[var(--theme-slate-dim)]">
                            Credit
                        </span>
                    </div>
                </div>
            </div>

            <div className="absolute -bottom-6 -left-4 hidden items-center gap-2.5 rounded-[3px] border border-[var(--theme-border-mid)] bg-white px-3.5 py-2.5 shadow-[var(--theme-shadow-md)] sm:flex lg:-left-10">
                <span className="flex size-8 items-center justify-center rounded-full bg-[var(--theme-brass-dim)] text-[var(--theme-brass-hover)]">
                    <ClipboardList className="size-4" />
                </span>
                <span className="text-xs">
                    <span className="block font-semibold text-[var(--theme-slate)]">
                        PO-1042 received
                    </span>
                    <span className="text-[var(--theme-slate-muted)]">
                        +120 units · bill raised
                    </span>
                </span>
            </div>
            <div className="absolute -top-6 -right-4 hidden items-center gap-2.5 rounded-[3px] border border-[var(--theme-border-mid)] bg-white px-3.5 py-2.5 shadow-[var(--theme-shadow-md)] sm:flex lg:-right-8">
                <span className="flex size-8 items-center justify-center rounded-full bg-[var(--theme-brass-dim)] text-[var(--theme-brass-hover)]">
                    <MessageSquare className="size-4" />
                </span>
                <span className="text-xs">
                    <span className="block font-semibold text-[var(--theme-slate)]">
                        Receipt sent
                    </span>
                    <span className="text-[var(--theme-slate-muted)]">
                        via WhatsApp · queued
                    </span>
                </span>
            </div>
        </div>
    );
}

function SplitSection({
    id,
    eyebrow,
    title,
    body,
    bullets,
    children,
    reverse,
}: {
    id: string;
    eyebrow: string;
    title: string;
    body: string;
    bullets: string[];
    children: ReactNode;
    reverse?: boolean;
}) {
    return (
        <section
            id={id}
            className="mx-auto max-w-7xl scroll-mt-24 px-4 py-16 sm:px-6 lg:px-8"
        >
            <div className="grid items-center gap-10 lg:grid-cols-2">
                <div className={reverse ? 'lg:order-2' : ''}>
                    <p className="text-xs font-bold tracking-[0.2em] text-[var(--theme-brass-hover)] uppercase">
                        {eyebrow}
                    </p>
                    <h2 className="mt-2 text-3xl font-bold tracking-tight text-[var(--theme-slate)]">
                        {title}
                    </h2>
                    <p className="mt-3 text-base text-[var(--theme-slate-dim)]">
                        {body}
                    </p>
                    <CheckList items={bullets} />
                </div>
                <div className={reverse ? 'lg:order-1' : ''}>{children}</div>
            </div>
        </section>
    );
}

export default function Landing() {
    const { auth } = usePage().props as any;
    const user = auth?.user;
    const year = new Date().getFullYear();

    return (
        <>
            <Head title="Supermarket Management System" />

            {/* ---------- Header ---------- */}
            <header className="sticky top-0 z-40 border-b border-[var(--theme-border)] bg-[var(--theme-body-bg)]/90 backdrop-blur">
                <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <Link
                        href="/"
                        className="flex items-center gap-2.5"
                        aria-label="AldidsBuy home"
                    >
                        <img
                            src="/images/logo.svg"
                            alt=""
                            className="size-9 rounded-[3px]"
                        />
                        <span className="leading-tight">
                            <span className="block text-base font-bold tracking-wide text-[var(--theme-slate)]">
                                AldidsBuy
                            </span>
                            <span className="hidden text-[10px] font-semibold tracking-[0.18em] text-[var(--theme-slate-muted)] uppercase sm:block">
                                Supermarket Management
                            </span>
                        </span>
                    </Link>
                    <nav
                        aria-label="Sections"
                        className="hidden items-center gap-7 md:flex"
                    >
                        <a href="#features" className={navLink}>
                            Features
                        </a>
                        <a href="#workflow" className={navLink}>
                            A day in the shop
                        </a>
                        <a href="#inventory" className={navLink}>
                            Inventory
                        </a>
                        <a href="#credit" className={navLink}>
                            Customer credit
                        </a>
                        <a href="#hardware" className={navLink}>
                            Hardware &amp; messaging
                        </a>
                    </nav>
                    <div className="flex items-center gap-2.5">
                        {user ? (
                            <Link href="/dashboard" className={primaryBtn}>
                                Open dashboard
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        ) : (
                            <>
                                <Link href="/login" className={secondaryBtn}>
                                    Log in
                                </Link>
                                <Link href="/register" className={primaryBtn}>
                                    Create account
                                </Link>
                            </>
                        )}
                    </div>
                </div>
            </header>

            <main>
                {/* ---------- Hero ---------- */}
                <section
                    className="border-b border-[var(--theme-border)]"
                    style={{
                        backgroundImage:
                            'radial-gradient(60rem 30rem at 80% -10%, rgba(168,135,42,0.14), transparent 60%)',
                    }}
                >
                    <div className="mx-auto grid max-w-7xl items-center gap-14 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-24">
                        <div>
                            <p className="inline-flex items-center gap-2 rounded-full border border-[var(--theme-brass-ring)] bg-[var(--theme-brass-dim)] px-3 py-1 text-xs font-semibold text-[var(--theme-brass-hover)]">
                                <Store className="size-3.5" aria-hidden />
                                Multi-shop supermarket system
                            </p>
                            <h1 className="mt-5 text-4xl font-bold tracking-tight text-[var(--theme-slate)] sm:text-5xl lg:text-[3.4rem] lg:leading-[1.08]">
                                Run the whole store from one{' '}
                                <span className="text-[var(--theme-brass-hover)]">
                                    till-ready
                                </span>{' '}
                                back office.
                            </h1>
                            <p className="mt-5 max-w-xl text-lg text-[var(--theme-slate-dim)]">
                                AldidsBuy joins your POS, inventory ledger,
                                customer credit wallets, supplier payables, and
                                reporting into a single workspace — so the
                                shelf, the till, and the books always agree.
                            </p>
                            <div className="mt-8 flex flex-wrap gap-3">
                                {user ? (
                                    <Link
                                        href="/dashboard"
                                        className={primaryBtn}
                                    >
                                        Open your dashboard
                                        <ArrowRight
                                            className="size-4"
                                            aria-hidden
                                        />
                                    </Link>
                                ) : (
                                    <>
                                        <Link
                                            href="/login"
                                            className={primaryBtn}
                                        >
                                            Log in to your shop
                                            <ArrowRight
                                                className="size-4"
                                                aria-hidden
                                            />
                                        </Link>
                                        <Link
                                            href="/register"
                                            className={secondaryBtn}
                                        >
                                            Create a shop account
                                        </Link>
                                    </>
                                )}
                            </div>
                            <ul className="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-[var(--theme-slate-dim)]">
                                {[
                                    'One shop or many branches',
                                    'Roles for owner, manager, cashier, stock keeper',
                                    'Integer-money ledger — no float drift',
                                ].map((point) => (
                                    <li
                                        key={point}
                                        className="flex items-center gap-1.5"
                                    >
                                        <Check
                                            className="size-4 text-[var(--theme-brass-hover)]"
                                            aria-hidden
                                        />
                                        {point}
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <div className="pb-6 lg:pb-0">
                            <PosMock />
                        </div>
                    </div>
                </section>

                {/* ---------- Features ---------- */}
                <section
                    id="features"
                    className="mx-auto max-w-7xl scroll-mt-24 px-4 py-20 sm:px-6 lg:px-8"
                >
                    <SectionHeading
                        eyebrow="Everything in one place"
                        title="Built for how a supermarket actually trades"
                        body="No patchwork of spreadsheets, notebooks, and disconnected apps. Each module feeds the next, and the ledgers keep them honest."
                    />
                    <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {FEATURES.map((feature) => (
                            <article
                                key={feature.title}
                                className="corner-brackets group rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] p-6 shadow-[var(--theme-shadow-soft)] transition hover:shadow-[var(--theme-shadow-md)]"
                            >
                                <span className="flex size-11 items-center justify-center rounded-[3px] bg-[var(--theme-brass-dim)] text-[var(--theme-brass-hover)] transition group-hover:bg-[var(--theme-brass)] group-hover:text-white">
                                    <feature.icon
                                        className="size-5"
                                        aria-hidden
                                    />
                                </span>
                                <h3 className="mt-4 text-lg font-semibold text-[var(--theme-slate)]">
                                    {feature.title}
                                </h3>
                                <p className="mt-2 text-sm leading-relaxed text-[var(--theme-slate-dim)]">
                                    {feature.body}
                                </p>
                            </article>
                        ))}
                    </div>
                </section>

                {/* ---------- Workflow ---------- */}
                <section
                    id="workflow"
                    className="scroll-mt-24 border-y border-[var(--theme-border)] bg-[var(--theme-surface-dim)]"
                >
                    <div className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                        <SectionHeading
                            eyebrow="A day in the shop"
                            title="From first delivery to evening close"
                        />
                        <div className="relative mt-14 grid gap-5 md:grid-cols-3">
                            <div
                                aria-hidden
                                className="absolute top-8 right-0 left-0 hidden border-t-2 border-dashed border-[var(--theme-brass-ring)] md:block"
                            />
                            {WORKFLOW.map((step, i) => (
                                <article
                                    key={step.time}
                                    className="relative rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] p-6 shadow-[var(--theme-shadow-soft)]"
                                >
                                    <span className="relative z-10 flex size-9 items-center justify-center rounded-full bg-[var(--theme-brass)] text-sm font-bold text-white shadow-[var(--theme-shadow-md)]">
                                        {i + 1}
                                    </span>
                                    <p className="mt-4 text-xs font-bold tracking-[0.18em] text-[var(--theme-brass-hover)] uppercase">
                                        {step.time}
                                    </p>
                                    <h3 className="mt-1.5 text-lg font-semibold text-[var(--theme-slate)]">
                                        {step.title}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-[var(--theme-slate-dim)]">
                                        {step.body}
                                    </p>
                                </article>
                            ))}
                        </div>
                    </div>
                </section>

                {/* ---------- Inventory split ---------- */}
                <SplitSection
                    id="inventory"
                    eyebrow="Inventory"
                    title="Stock you can reconcile, not just count"
                    body="AldidsBuy records every unit movement in an append-only ledger, so yesterday’s number can always be traced to today’s shelf. Weighted-average costing keeps product margins honest."
                    bullets={[
                        'Purchases, transfers, adjustments, and stock takes — all ledger-backed',
                        'Negative stock blocked by default, per shop',
                        'Batch & expiry tracking with low-stock alerts',
                        'CSV import/export and barcode labels (40 per A4 sheet)',
                    ]}
                >
                    <div className="corner-brackets overflow-hidden rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] shadow-[var(--theme-shadow-md)]">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-[var(--theme-border)] bg-[var(--theme-surface-dim)] text-[var(--theme-slate-dim)]">
                                <tr>
                                    <th className="px-5 py-3 font-semibold">
                                        Product
                                    </th>
                                    <th className="px-5 py-3 text-right font-semibold">
                                        On hand
                                    </th>
                                    <th className="px-5 py-3 text-right font-semibold">
                                        Reorder
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[var(--theme-border)]">
                                {[
                                    {
                                        name: 'Rice 5kg',
                                        qty: '48',
                                        level: '10',
                                    },
                                    {
                                        name: 'Groundnut Oil 1L',
                                        qty: '6',
                                        level: '12',
                                        low: true,
                                    },
                                    {
                                        name: 'Indomie 12-pack',
                                        qty: '132',
                                        level: '24',
                                    },
                                ].map((row) => (
                                    <tr key={row.name}>
                                        <td className="px-5 py-3 font-medium text-[var(--theme-slate)]">
                                            {row.name}
                                        </td>
                                        <td
                                            className={`px-5 py-3 text-right font-semibold ${row.low ? 'text-red-600' : 'text-[var(--theme-slate)]'}`}
                                        >
                                            {row.qty}
                                            {row.low && (
                                                <span className="ml-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">
                                                    Low
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-5 py-3 text-right text-[var(--theme-slate-dim)]">
                                            {row.level}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </SplitSection>

                {/* ---------- Credit split ---------- */}
                <SplitSection
                    id="credit"
                    eyebrow="Customer credit"
                    title="Credit sales without the notebook chaos"
                    body="Regular customers buy on account against a per-shop credit limit. AldidsBuy tracks who owes what, ages the debt FIFO, and queues reminders — while the limit itself is enforced at checkout."
                    bullets={[
                        'Per-shop wallets: prepaid credit and amounts owed in one place',
                        'Credit limits enforced at the till (manager override audited)',
                        'Debt aging buckets (0–30 / 31–60 / 61–90 / 90+) and statements',
                        'Queued SMS/WhatsApp reminders that respect opt-outs',
                    ]}
                    reverse
                >
                    <div className="corner-brackets rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] p-6 shadow-[var(--theme-shadow-md)]">
                        <div className="flex items-center justify-between">
                            <span className="flex items-center gap-2 text-sm font-semibold text-[var(--theme-slate)]">
                                <Wallet
                                    className="size-4 text-[var(--theme-brass)]"
                                    aria-hidden
                                />
                                Outstanding debts
                            </span>
                            <span className="text-sm font-bold text-red-600">
                                ₦96,750.00
                            </span>
                        </div>
                        <div className="mt-4 space-y-3">
                            {[
                                {
                                    name: 'Adaeze O.',
                                    amount: '₦42,500.00',
                                    age: '0–30 days',
                                },
                                {
                                    name: 'Baraka Stores',
                                    amount: '₦31,250.00',
                                    age: '31–60 days',
                                },
                                {
                                    name: 'Chidi N.',
                                    amount: '₦23,000.00',
                                    age: '90+ days',
                                    warn: true,
                                },
                            ].map((row) => (
                                <div
                                    key={row.name}
                                    className="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span className="font-medium text-[var(--theme-slate)]">
                                        {row.name}
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <span className="text-xs text-[var(--theme-slate-muted)]">
                                            {row.age}
                                        </span>
                                        <span
                                            className={`font-semibold ${row.warn ? 'text-red-600' : 'text-[var(--theme-slate)]'}`}
                                        >
                                            {row.amount}
                                        </span>
                                    </span>
                                </div>
                            ))}
                        </div>
                        <p className="mt-5 border-t border-dashed border-[var(--theme-border-mid)] pt-4 text-xs text-[var(--theme-slate-muted)]">
                            Reminders are queued in the background and tracked
                            live on the Messages page.
                        </p>
                    </div>
                </SplitSection>

                {/* ---------- Hardware & messaging ---------- */}
                <section
                    id="hardware"
                    className="scroll-mt-24 border-t border-[var(--theme-border)] bg-[var(--theme-surface-dim)]"
                >
                    <div className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                        <SectionHeading
                            eyebrow="Hardware & messaging"
                            title="Prints at the till, reaches customers’ phones"
                            body="Thermal and label printing plus provider-backed messaging are part of the same queued workflow — nothing sends synchronously at checkout."
                        />
                        <div className="mt-12 grid gap-5 md:grid-cols-3">
                            {[
                                {
                                    icon: Printer,
                                    title: 'ESC/POS receipt printing',
                                    body: '58mm and 80mm thermal receipts over WebUSB/Web Serial, with cash-drawer kick on cash payments and a browser-print fallback. Per-device settings and a hardware test page included.',
                                },
                                {
                                    icon: Barcode,
                                    title: 'Scannable barcode labels',
                                    body: 'True EAN-13/Code128 barcodes with check-digit validation, printed 40-up on A4 sheets — including one-pass bulk labels from a goods receipt.',
                                },
                                {
                                    icon: HandCoins,
                                    title: 'Multi-currency ready',
                                    body: 'Each shop keeps its own base currency with dated exchange rates; foreign-currency payments convert into the ledger at the recorded rate.',
                                },
                            ].map((card) => (
                                <article
                                    key={card.title}
                                    className="rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] p-6 shadow-[var(--theme-shadow-soft)]"
                                >
                                    <span className="flex size-11 items-center justify-center rounded-[3px] bg-[var(--theme-brass-dim)] text-[var(--theme-brass-hover)]">
                                        <card.icon
                                            className="size-5"
                                            aria-hidden
                                        />
                                    </span>
                                    <h3 className="mt-4 text-lg font-semibold text-[var(--theme-slate)]">
                                        {card.title}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-[var(--theme-slate-dim)]">
                                        {card.body}
                                    </p>
                                </article>
                            ))}
                        </div>
                        <div className="mx-auto mt-10 flex max-w-3xl flex-wrap items-center justify-center gap-x-8 gap-y-3 text-sm text-[var(--theme-slate-dim)]">
                            <span className="flex items-center gap-2">
                                <ShieldCheck
                                    className="size-4 text-[var(--theme-brass-hover)]"
                                    aria-hidden
                                />
                                Role-based access per shop
                            </span>
                            <span className="flex items-center gap-2">
                                <Users
                                    className="size-4 text-[var(--theme-brass-hover)]"
                                    aria-hidden
                                />
                                Invitations by email
                            </span>
                            <span className="flex items-center gap-2">
                                <Package
                                    className="size-4 text-[var(--theme-brass-hover)]"
                                    aria-hidden
                                />
                                Daily automated backups
                            </span>
                        </div>
                    </div>
                </section>

                {/* ---------- CTA ---------- */}
                <section className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                    <div className="corner-brackets relative overflow-hidden rounded-2xl bg-[#171410] px-6 py-14 text-center shadow-[var(--theme-shadow-lg)] sm:px-12">
                        <div
                            aria-hidden
                            className="absolute inset-0 opacity-60"
                            style={{
                                backgroundImage:
                                    'radial-gradient(40rem 18rem at 50% -20%, rgba(168,135,42,0.35), transparent 65%)',
                            }}
                        />
                        <div className="relative">
                            <img
                                src="/images/logo.svg"
                                alt=""
                                className="mx-auto size-14 rounded-[3px]"
                            />
                            <h2 className="mx-auto mt-6 max-w-2xl text-3xl font-bold tracking-tight text-[#f5f1e6] sm:text-4xl">
                                Open your shop workspace
                            </h2>
                            <p className="mx-auto mt-3 max-w-xl text-base text-[#c9c2b2]">
                                Create an account, add your shop, invite your
                                team, and ring up your first sale — inventory,
                                credit, and reports included from day one.
                            </p>
                            <div className="mt-8 flex flex-wrap justify-center gap-3">
                                {user ? (
                                    <Link
                                        href="/dashboard"
                                        className={primaryBtn}
                                    >
                                        Go to dashboard
                                        <ArrowRight
                                            className="size-4"
                                            aria-hidden
                                        />
                                    </Link>
                                ) : (
                                    <>
                                        <Link
                                            href="/register"
                                            className={primaryBtn}
                                        >
                                            Create a shop account
                                            <ArrowRight
                                                className="size-4"
                                                aria-hidden
                                            />
                                        </Link>
                                        <Link
                                            href="/login"
                                            className="inline-flex items-center justify-center gap-2 rounded-[3px] border border-white/25 bg-transparent px-6 py-3 text-base font-semibold text-[#f5f1e6] transition hover:border-[var(--theme-brass-light)] hover:text-white"
                                        >
                                            Log in
                                        </Link>
                                    </>
                                )}
                            </div>
                        </div>
                    </div>
                </section>
            </main>

            {/* ---------- Footer ---------- */}
            <footer className="border-t border-[var(--theme-border)] bg-[var(--theme-surface-dim)]">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-8 sm:px-6 lg:px-8">
                    <span className="flex items-center gap-2.5">
                        <img
                            src="/images/logo.svg"
                            alt=""
                            className="size-7 rounded-[3px]"
                        />
                        <span className="text-sm font-semibold text-[var(--theme-slate)]">
                            AldidsBuy
                        </span>
                        <span className="hidden text-sm text-[var(--theme-slate-muted)] sm:inline">
                            Supermarket Management System
                        </span>
                    </span>
                    <nav
                        aria-label="Footer"
                        className="flex flex-wrap items-center gap-6 text-sm"
                    >
                        <a href="#features" className={navLink}>
                            Features
                        </a>
                        <a href="#workflow" className={navLink}>
                            Workflow
                        </a>
                        <a href="#hardware" className={navLink}>
                            Hardware
                        </a>
                        {user ? (
                            <Link href="/dashboard" className={navLink}>
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link href="/login" className={navLink}>
                                    Log in
                                </Link>
                                <Link href="/register" className={navLink}>
                                    Create account
                                </Link>
                            </>
                        )}
                    </nav>
                    <p className="text-xs text-[var(--theme-slate-muted)]">
                        © {year} AldidsBuy. All rights reserved.
                    </p>
                </div>
            </footer>
        </>
    );
}
