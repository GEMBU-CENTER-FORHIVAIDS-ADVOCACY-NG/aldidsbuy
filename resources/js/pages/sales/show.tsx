import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    Badge,
    Card,
    ConfirmDialog,
    Field,
    MessageStatusChip,
    PageHeader,
    btnDanger,
    btnPrimary,
    btnSecondary,
    inputCls,
    money,
    statusTone,
} from '@/components/domain-ui';
import { isTerminalMessageStatus, usePolling } from '@/hooks/use-polling';
import { loadDeviceSettings, printBytes } from '@/lib/devicePrint';
import { buildReceiptBytes } from '@/lib/escpos';

export default function Show({
    sale,
    shop,
    canVoid,
    canReturn,
    canCreate,
    canSendMessage,
    receiptLog: initialReceiptLog,
}: any) {
    const { currentShop, errors } = usePage().props;
    const [polledReceiptLog, setPolledReceiptLog] = useState<any>(null);
    const receiptStatusRef = useRef<string | undefined>(
        initialReceiptLog?.status,
    );

    useEffect(() => {
        receiptStatusRef.current = initialReceiptLog?.status;
    }, [initialReceiptLog]);

    // Polled value wins for the same log; new Inertia props start a new poll.
    const receiptLog =
        polledReceiptLog && polledReceiptLog.id === initialReceiptLog?.id
            ? polledReceiptLog
            : initialReceiptLog;

    // React polls while the queued receipt is with the worker.
    usePolling<any>({
        url: receiptLog?.id
            ? `/sales/${sale.id}/receipt-status?log_id=${receiptLog.id}`
            : null,
        enabled: receiptLog?.status === 'queued',
        intervalMs: 2000,
        stopWhen: (json) => isTerminalMessageStatus(json.status),
        onData: (json) => {
            const next = json.receipt_log;
            if (!next) {
                return;
            }
            const previous = receiptStatusRef.current;
            receiptStatusRef.current = next.status;
            setPolledReceiptLog(next);
            if (previous === 'queued' && next.status === 'sent') {
                toast.success(`Receipt sent via ${next.channel}.`);
            } else if (previous === 'queued' && next.status === 'failed') {
                toast.error(
                    `Receipt delivery failed: ${next.error || 'unknown error'}`,
                );
            } else if (previous === 'queued' && next.status === 'skipped') {
                toast.warning(`Receipt skipped: ${next.error || ''}`);
            }
        },
    });

    const [voidReason, setVoidReason] = useState('');
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const [returnItems, setReturnItems] = useState(() =>
        Object.fromEntries(
            (sale.sale_items || sale.saleItems || []).map((i: any) => [
                i.product_id,
                '',
            ]),
        ),
    );
    const [refundMethod, setRefundMethod] = useState(
        sale.customer_id ? 'wallet' : 'cash',
    );
    const [restock, setRestock] = useState(true);
    const paperWidth =
        shop?.receipt_paper === '58mm'
            ? '220px'
            : shop?.receipt_paper === 'A4'
              ? '100%'
              : '300px';

    const submitReturn = (e: any) => {
        e.preventDefault();
        const items = Object.entries(returnItems)
            .filter(([, q]) => Number(q) > 0)
            .map(([product_id, q]) => ({
                product_id: Number(product_id),
                quantity: Number(q),
            }));
        if (!items.length) return;
        router.post(`/sales/${sale.id}/return`, {
            refund_method: refundMethod,
            restock,
            items,
        });
    };

    const sendThermal = async () => {
        const settings = loadDeviceSettings();
        const items = (sale.sale_items || sale.saleItems || []).map(
            (i: any) => ({
                name: i.product_name,
                quantity: Number(i.quantity),
                lineTotal: i.line_total,
            }),
        );
        const payments = (sale.sale_payments || sale.salePayments || []).map(
            (p: any) => ({
                method: p.method,
                amount: p.base_amount ?? p.amount,
            }),
        );
        const hasCash = payments.some((p: any) => p.method === 'cash');
        const bytes = buildReceiptBytes(
            {
                shopName: shop?.name || currentShop?.name || 'AldidsBuy',
                address: shop?.address,
                phone: shop?.phone,
                header: shop?.receipt_header,
                footer: shop?.receipt_footer,
                invoiceNo: sale.invoice_no,
                dateLabel: sale.sold_at
                    ? new Date(sale.sold_at).toLocaleString()
                    : '',
                items,
                subtotal: sale.subtotal,
                discount: sale.discount,
                tax: sale.tax,
                total: sale.total,
                paid: sale.paid_amount,
                due: sale.due_amount,
                payments,
                currencyCode: shop?.currency_code,
                paperMm: shop?.receipt_paper === '58mm' ? 58 : 80,
            },
            { openDrawer: settings.autoOpenDrawer && hasCash },
        );

        if (settings.transport === 'browser') {
            window.print();
            return;
        }

        const result = await printBytes(bytes, settings);
        if (result.ok) {
            toast.success(result.message);
        } else {
            toast.error(`${result.message} Falling back to browser print.`);
            window.print();
        }
    };

    const autoPrintedRef = useRef(false);
    useEffect(() => {
        const settings = loadDeviceSettings();
        if (
            settings.autoPrint &&
            sale.status === 'completed' &&
            !autoPrintedRef.current
        ) {
            autoPrintedRef.current = true;
            const timer = setTimeout(() => {
                void sendThermal();
            }, 600);
            return () => clearTimeout(timer);
        }
        // Only on mount for a just-completed sale.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            <Head title={`Sale ${sale.invoice_no || sale.id}`} />
            <PageHeader
                title={`Sale ${sale.invoice_no || `#${sale.id}`}`}
                subtitle={`${sale.status} · ${sale.sold_at ? new Date(sale.sold_at).toLocaleString() : ''} · Cashier: ${sale.cashier?.name || ''} · Customer: ${sale.customer?.name || 'Walk-in'}`}
                actions={
                    <>
                        <button
                            className={btnSecondary}
                            onClick={() => window.print()}
                        >
                            Reprint receipt
                        </button>
                        <button
                            className={btnSecondary}
                            onClick={() => void sendThermal()}
                        >
                            Thermal printer
                        </button>
                        {canSendMessage && sale.customer_id && (
                            <button
                                className={btnSecondary}
                                onClick={() =>
                                    router.post(
                                        `/sales/${sale.id}/send-receipt`,
                                        {
                                            channel: sale.customer
                                                ?.whatsapp_opt_in
                                                ? 'whatsapp'
                                                : 'sms',
                                        },
                                    )
                                }
                            >
                                Send receipt
                            </button>
                        )}
                        <Link href="/pos" className={btnPrimary}>
                            New sale
                        </Link>
                    </>
                }
            />

            <div className="grid items-start gap-6 lg:grid-cols-3">
                <div
                    className="print-area rounded-xl border bg-white p-6 shadow-sm"
                    style={{ width: paperWidth, maxWidth: '100%' }}
                >
                    <div className="text-center">
                        {shop?.logo_path && (
                            <img
                                src={`/storage/${shop.logo_path}`}
                                alt=""
                                className="mx-auto mb-2 h-12 object-contain"
                            />
                        )}
                        <p className="font-bold">{shop?.name}</p>
                        <p className="text-xs text-gray-500">
                            {shop?.address || ''}
                            <br />
                            {shop?.phone || ''}
                        </p>
                        {shop?.receipt_header && (
                            <p className="mt-2 text-xs">
                                {shop.receipt_header}
                            </p>
                        )}
                    </div>
                    <div className="mt-3 flex justify-between border-y py-2 text-xs">
                        <span>{sale.invoice_no || 'HELD'}</span>
                        <span>
                            {sale.sold_at
                                ? new Date(sale.sold_at).toLocaleString()
                                : ''}
                        </span>
                    </div>
                    <table className="mt-3 w-full text-sm">
                        <tbody>
                            {(sale.sale_items || sale.saleItems || []).map(
                                (i: any) => (
                                    <tr key={i.id}>
                                        <td className="py-1 pr-2">
                                            {Number(i.quantity)} ×{' '}
                                            {i.product_name}
                                            <span className="block text-xs text-gray-400">
                                                @{' '}
                                                {money(
                                                    i.unit_price,
                                                    currentShop,
                                                )}
                                                {i.discount
                                                    ? ` −${money(i.discount, currentShop)}`
                                                    : ''}
                                            </span>
                                        </td>
                                        <td className="py-1 text-right font-medium">
                                            {money(i.line_total, currentShop)}
                                        </td>
                                    </tr>
                                ),
                            )}
                        </tbody>
                    </table>
                    <dl className="mt-3 space-y-1 border-t pt-2 text-sm">
                        <div className="flex justify-between">
                            <dt>Subtotal</dt>
                            <dd>{money(sale.subtotal, currentShop)}</dd>
                        </div>
                        {sale.discount > 0 && (
                            <div className="flex justify-between">
                                <dt>Discount</dt>
                                <dd>−{money(sale.discount, currentShop)}</dd>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <dt>Tax</dt>
                            <dd>{money(sale.tax, currentShop)}</dd>
                        </div>
                        <div className="flex justify-between font-bold">
                            <dt>Total</dt>
                            <dd>{money(sale.total, currentShop)}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt>Paid</dt>
                            <dd>{money(sale.paid_amount, currentShop)}</dd>
                        </div>
                        {sale.due_amount > 0 && (
                            <div className="flex justify-between text-red-600">
                                <dt>Due (on credit)</dt>
                                <dd>{money(sale.due_amount, currentShop)}</dd>
                            </div>
                        )}
                    </dl>
                    {(sale.sale_payments || sale.salePayments || []).length >
                        0 && (
                        <div className="mt-2 text-xs text-gray-600">
                            {(
                                sale.sale_payments ||
                                sale.salePayments ||
                                []
                            ).map((p: any) => (
                                <p
                                    key={p.id}
                                    className="flex justify-between capitalize"
                                >
                                    <span>
                                        {p.method}
                                        {p.currency !==
                                        currentShop?.currency_code
                                            ? ` (${p.currency})`
                                            : ''}
                                    </span>
                                    <span>
                                        {money(
                                            p.base_amount ?? p.amount,
                                            currentShop,
                                        )}
                                    </span>
                                </p>
                            ))}
                        </div>
                    )}
                    <p className="mt-3 border-t pt-2 text-center text-xs text-gray-500">
                        {shop?.receipt_footer ||
                            'Thank you for shopping with us!'}
                    </p>
                </div>

                <div className="space-y-6 lg:col-span-2">
                    <Card className="p-5">
                        <h2 className="font-semibold">Status & actions</h2>
                        <p className="mt-2 text-sm">
                            <Badge tone={statusTone(sale.status)}>
                                {sale.status}
                            </Badge>
                        </p>
                        {receiptLog && (
                            <div className="mt-3">
                                <MessageStatusChip log={receiptLog} />
                                {receiptLog.status === 'queued' && (
                                    <span className="ml-2 text-xs text-gray-500">
                                        Sending in the background…
                                    </span>
                                )}
                            </div>
                        )}
                        {sale.status === 'held' && (
                            <div className="mt-4 rounded-[3px] border border-[var(--theme-brass-ring)] bg-[var(--theme-brass-dim)] p-4 text-sm">
                                <p className="font-medium">
                                    On hold — waiting for payment
                                </p>
                                <p className="mt-1 text-gray-600">
                                    No payment has been taken and stock has not
                                    been deducted yet. When the customer is
                                    ready to pay and collect, resume this sale
                                    at the POS: the cart loads exactly as held —
                                    adjust items if needed, take payment, and
                                    completing it assigns the invoice number and
                                    deducts stock.
                                </p>
                                {canCreate && (
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <Link
                                            href={`/pos?resume=${sale.id}`}
                                            className={btnPrimary}
                                        >
                                            Resume &amp; take payment
                                        </Link>
                                        <button
                                            className={btnSecondary}
                                            onClick={() =>
                                                setConfirmAction({
                                                    title: 'Discard held sale',
                                                    message:
                                                        'Discard this held sale? No stock or payments are affected.',
                                                    confirmLabel: 'Discard',
                                                    action: () =>
                                                        router.post(
                                                            `/pos/sales/${sale.id}/discard`,
                                                        ),
                                                })
                                            }
                                        >
                                            Discard held sale
                                        </button>
                                    </div>
                                )}
                            </div>
                        )}
                        {canVoid && sale.status === 'completed' && (
                            <form
                                className="mt-3 flex flex-wrap items-end gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    setConfirmAction({
                                        title: 'Void sale',
                                        message:
                                            'Void this sale? Stock and wallet entries will be reversed.',
                                        confirmLabel: 'Void sale',
                                        action: () =>
                                            router.post(
                                                `/sales/${sale.id}/void`,
                                                { reason: voidReason },
                                            ),
                                    });
                                }}
                            >
                                <Field
                                    label="Void reason (required)"
                                    className="min-w-64 flex-1"
                                >
                                    <input
                                        required
                                        className={inputCls}
                                        value={voidReason}
                                        onChange={(e) =>
                                            setVoidReason(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            )
                                        }
                                    />
                                </Field>
                                <button className={btnDanger}>Void sale</button>
                            </form>
                        )}
                        {(sale.sale_returns || sale.saleReturns || []).length >
                            0 && (
                            <div className="mt-4 text-sm">
                                <h3 className="font-medium">Returns</h3>
                                {(
                                    sale.sale_returns ||
                                    sale.saleReturns ||
                                    []
                                ).map((r: any) => (
                                    <p
                                        key={r.id}
                                        className="mt-1 text-gray-600"
                                    >
                                        {new Date(
                                            r.created_at,
                                        ).toLocaleString()}{' '}
                                        · {money(r.total, currentShop)} via{' '}
                                        {r.refund_method} · restock:{' '}
                                        {r.restock ? 'yes' : 'no'}
                                    </p>
                                ))}
                            </div>
                        )}
                    </Card>

                    {canReturn &&
                        (sale.status === 'completed' ||
                            sale.status === 'refunded') && (
                            <Card className="p-5">
                                <h2 className="font-semibold">
                                    Process a return
                                </h2>
                                <form
                                    onSubmit={submitReturn}
                                    className="mt-3 space-y-3"
                                >
                                    {(
                                        sale.sale_items ||
                                        sale.saleItems ||
                                        []
                                    ).map((i: any) => (
                                        <label
                                            key={i.id}
                                            className="flex items-center gap-3 text-sm"
                                        >
                                            <span className="min-w-0 flex-1">
                                                {i.product_name}{' '}
                                                <span className="text-gray-400">
                                                    (sold {Number(i.quantity)})
                                                </span>
                                            </span>
                                            <input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                className={`${inputCls} w-32!`}
                                                placeholder="Return qty"
                                                value={
                                                    returnItems[i.product_id] ||
                                                    ''
                                                }
                                                onChange={(e) =>
                                                    setReturnItems({
                                                        ...returnItems,
                                                        [i.product_id]: (
                                                            e.target as unknown as {
                                                                value: string;
                                                            }
                                                        ).value,
                                                    })
                                                }
                                            />
                                        </label>
                                    ))}
                                    {errors.items && (
                                        <p className="text-sm text-red-600">
                                            {String(errors.items)}
                                        </p>
                                    )}
                                    <div className="flex flex-wrap items-end gap-4">
                                        <label className="text-sm">
                                            Refund to
                                            <select
                                                className={`${inputCls} mt-1`}
                                                value={refundMethod}
                                                onChange={(e) =>
                                                    setRefundMethod(
                                                        (
                                                            e.target as unknown as {
                                                                value: string;
                                                            }
                                                        ).value,
                                                    )
                                                }
                                            >
                                                <option
                                                    value="wallet"
                                                    disabled={!sale.customer_id}
                                                >
                                                    Customer wallet
                                                </option>
                                                <option value="cash">
                                                    Cash
                                                </option>
                                            </select>
                                        </label>
                                        <label className="flex items-center gap-2 pb-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={restock}
                                                onChange={(e) =>
                                                    setRestock(e.target.checked)
                                                }
                                            />{' '}
                                            Restock returned items
                                        </label>
                                        <button className={btnPrimary}>
                                            Process return
                                        </button>
                                    </div>
                                </form>
                            </Card>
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
