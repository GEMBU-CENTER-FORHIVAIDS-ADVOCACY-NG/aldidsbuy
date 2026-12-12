import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

/** Helpers for the supermarket domain pages (money is integer minor units). */
export function can(
    permissions: string[] | undefined,
    permission: string,
): boolean {
    return (
        (permissions || []).includes('*') ||
        (permissions || []).includes(permission)
    );
}

type ShopCurrency =
    { currency_symbol?: string; currency_decimals?: number } | null | undefined;

/** Format integer minor units using the current shop currency. */
export function money(minor: number, shop?: ShopCurrency): string {
    const symbol = shop?.currency_symbol || '₦';
    const decimals = shop?.currency_decimals ?? 2;
    const value = Math.trunc(minor || 0);
    const sign = value < 0 ? '-' : '';
    const abs = Math.abs(value);
    const divisor = 10 ** decimals;
    const whole = Math.floor(abs / divisor);
    const fraction = String(abs % divisor).padStart(decimals, '0');
    return `${sign}${symbol}${whole.toLocaleString()}${decimals ? '.' + fraction : ''}`;
}

/** Parse a major-unit input value ("1500.50") into integer minor units. */
export function toMinor(value: string | number, decimals = 2): number {
    const n = parseFloat(String(value || 0));
    return Math.round((isNaN(n) ? 0 : n) * 10 ** decimals);
}

export function fromMinor(minor: number, decimals = 2): string {
    return ((minor || 0) / 10 ** decimals).toFixed(decimals);
}

export function PageHeader({
    title,
    subtitle,
    actions,
}: {
    title: ReactNode;
    subtitle?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 className="page-heading">{title}</h1>
                {subtitle && (
                    <p className="mt-1 text-sm text-gray-500">{subtitle}</p>
                )}
            </div>
            {actions && (
                <div className="no-print flex flex-wrap gap-2">{actions}</div>
            )}
        </div>
    );
}

export function Card({
    children,
    className = '',
}: {
    children: ReactNode;
    className?: string;
}) {
    const isTableCard = className.includes('overflow-x-auto');
    return (
        <div
            className={`corner-brackets rounded-xl border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] shadow-[var(--theme-shadow-soft)] ${isTableCard ? 'table-card' : ''} ${className}`}
        >
            {children}
        </div>
    );
}

export function Badge({
    children,
    tone = 'gray',
}: {
    children: ReactNode;
    tone?: string;
}) {
    const tones: Record<string, string> = {
        gray: 'bg-gray-100 text-gray-700',
        green: 'bg-green-100 text-green-800',
        red: 'bg-red-100 text-red-800',
        amber: 'bg-amber-100 text-amber-800',
        blue: 'bg-blue-100 text-blue-800',
    };
    return (
        <span
            className={`theme-badge inline-flex px-2 py-0.5 ${tones[tone] || tones.gray}`}
        >
            {children}
        </span>
    );
}

export function statusTone(status: string): string {
    return (
        {
            completed: 'green',
            received: 'green',
            paid: 'green',
            approved: 'green',
            sent: 'green',
            active: 'green',
            held: 'amber',
            pending: 'amber',
            partial: 'amber',
            ordered: 'blue',
            in_transit: 'blue',
            review: 'blue',
            queued: 'blue',
            void: 'red',
            cancelled: 'red',
            overdue: 'red',
            failed: 'red',
            refunded: 'red',
            draft: 'gray',
            open: 'blue',
            closed: 'gray',
            unpaid: 'amber',
            skipped: 'gray',
        }[status] || 'gray'
    );
}

/** Live status chip for a queued customer message (receipt / reminder / wallet confirmation). */
export function MessageStatusChip({ log }: { log: any }) {
    if (!log) {
        return null;
    }
    const label =
        log.status === 'queued'
            ? `Queued · ${log.channel}`
            : log.status === 'sent'
              ? `Sent · ${log.channel}`
              : log.status === 'failed'
                ? `Failed · ${log.channel}`
                : `${log.status} · ${log.channel}`;
    return (
        <span className="inline-flex items-center gap-2 text-sm">
            <Badge tone={statusTone(log.status)}>
                <span
                    className={log.status === 'queued' ? 'animate-pulse' : ''}
                >
                    {label}
                </span>
            </Badge>
            {log.error && (
                <span className="text-xs text-red-600">{log.error}</span>
            )}
        </span>
    );
}

export function Field({
    label,
    error,
    children,
    className = '',
}: {
    label: ReactNode;
    error?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <label className={`block ${className}`}>
            <span className="mb-1 block text-sm font-medium text-gray-700">
                {label}
            </span>
            {children}
            {error ? (
                <span className="mt-1 block text-sm text-red-600">
                    {String(error)}
                </span>
            ) : null}
        </label>
    );
}

export const inputCls =
    'theme-input w-full px-3 py-2 text-sm focus:outline-none';

export const btnPrimary =
    'btn-brass inline-flex items-center gap-1.5 px-4 py-2 text-sm disabled:opacity-50';
export const btnSecondary =
    'theme-btn inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium disabled:opacity-50';
export const btnDanger =
    'inline-flex items-center gap-1.5 rounded-[3px] bg-red-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-red-700 disabled:opacity-50';
export const btnSmall =
    'theme-btn inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium';

type PaginationLink = { url: string | null; label: string; active?: boolean };

export function Pagination({
    links,
    meta,
    preserveState = false,
}: {
    links?: PaginationLink[];
    meta?: { total?: number };
    preserveState?: boolean;
}) {
    if (!links) {
        return null;
    }
    return (
        <div className="mt-4 flex flex-wrap items-center gap-1 text-sm">
            {links.map((link, i) =>
                link.url ? (
                    <Link
                        key={i}
                        href={link.url}
                        preserveScroll
                        preserveState={preserveState}
                        className={`rounded-md px-2.5 py-1 ${link.active ? 'bg-[var(--theme-brass)] text-white' : 'border border-gray-300 bg-white hover:bg-gray-50'}`}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ) : (
                    <span
                        key={i}
                        className="rounded-md border border-gray-300 bg-white px-2.5 py-1 opacity-40"
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ),
            )}
            {meta && (
                <span className="ml-2 text-gray-500">
                    {meta.total} record(s)
                </span>
            )}
        </div>
    );
}

/** Grand-total footer row for data tables (cost / price / qty columns). */
export function TotalsFooter({ children }: { children: ReactNode }) {
    return (
        <tfoot className="table-totals font-semibold text-[var(--theme-slate)]">
            <tr>{children}</tr>
        </tfoot>
    );
}

export function EmptyState({ children }: { children: ReactNode }) {
    return (
        <div className="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
            {children}
        </div>
    );
}

export function StatCard({
    label,
    value,
    hint,
}: {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
}) {
    return (
        <Card className="stat-card p-4">
            <p className="text-xs font-medium uppercase tracking-wide text-gray-500">
                {label}
            </p>
            <p className="mt-1 text-xl font-bold text-[var(--theme-slate)]">
                {value}
            </p>
            {hint && <p className="mt-1 text-xs text-gray-500">{hint}</p>}
        </Card>
    );
}

export function Modal({
    open,
    title,
    onClose,
    children,
    wide,
}: {
    open: boolean;
    title: ReactNode;
    onClose: () => void;
    children: ReactNode;
    wide?: boolean;
}) {
    if (!open) {
        return null;
    }
    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
            <div
                role="dialog"
                aria-modal="true"
                aria-label={typeof title === 'string' ? title : undefined}
                className={`modal-panel my-8 w-full ${wide ? 'max-w-3xl' : 'max-w-lg'}`}
            >
                <div className="flex items-center justify-between border-b px-5 py-3">
                    <h2 className="font-semibold">{title}</h2>
                    <button
                        type="button"
                        aria-label="Close dialog"
                        onClick={onClose}
                        className="text-gray-400 hover:text-gray-700"
                    >
                        ✕
                    </button>
                </div>
                <div className="px-5 py-4">{children}</div>
            </div>
        </div>
    );
}

/** Product thumbnail: uploaded photo when available, initials tile otherwise. */
export function ProductImage({
    product,
    className = '',
}: {
    product: any;
    className?: string;
}) {
    const path = product?.image_path || product?.image || null;
    const initials = (product?.name || '?')
        .split(/\s+/)
        .slice(0, 2)
        .map((w: string) => w.charAt(0).toUpperCase())
        .join('');

    return (
        <div
            className={`relative flex items-center justify-center overflow-hidden bg-[var(--theme-surface-dim)] text-[var(--theme-brass-hover)] ${className}`}
        >
            <span className="text-base font-bold">{initials}</span>
            {path && (
                <img
                    src={`/storage/${path}`}
                    alt={product.name || ''}
                    loading="lazy"
                    className="absolute inset-0 h-full w-full object-cover"
                    onError={(e) => {
                        e.currentTarget.style.display = 'none';
                    }}
                />
            )}
        </div>
    );
}

/** Themed replacement for window.confirm() on destructive actions. */
export function ConfirmDialog({
    open,
    title,
    message,
    confirmLabel = 'Delete',
    onClose,
    onConfirm,
}: {
    open: boolean;
    title: string;
    message?: ReactNode;
    confirmLabel?: string;
    onClose: () => void;
    onConfirm: () => void;
}) {
    return (
        <Modal open={open} title={title} onClose={onClose}>
            {message && <p className="text-sm text-gray-600">{message}</p>}
            <div className="mt-5 flex justify-end gap-2">
                <button
                    type="button"
                    className={btnSecondary}
                    onClick={onClose}
                >
                    Cancel
                </button>
                <button type="button" className={btnDanger} onClick={onConfirm}>
                    {confirmLabel}
                </button>
            </div>
        </Modal>
    );
}

export function csrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}
