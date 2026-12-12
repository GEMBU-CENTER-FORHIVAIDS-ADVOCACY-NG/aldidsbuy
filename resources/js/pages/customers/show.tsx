import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    Badge,
    Card,
    Field,
    MessageStatusChip,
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
import { isTerminalMessageStatus, usePolling } from '@/hooks/use-polling';

export default function Show({
    customer,
    transactions,
    txTotals,
    aging,
    latestMessage: initialMessage,
}: any) {
    const { currentShop, permissions, errors } = usePage().props;
    const decimals = currentShop?.currency_decimals ?? 2;
    const can = (p: any) =>
        permissions.includes('*') || permissions.includes(p);
    const [modal, setModal] = useState<any>(null); // topup | repay | adjust
    const [amountMajor, setAmountMajor] = useState('');
    const [method, setMethod] = useState('cash');
    const [note, setNote] = useState('');
    const [range, setRange] = useState({ from: '', to: '' });
    const [polledMessage, setPolledMessage] = useState<any>(null);
    const messageStatusRef = useRef<string | undefined>(initialMessage?.status);

    useEffect(() => {
        messageStatusRef.current = initialMessage?.status;
    }, [initialMessage]);

    // Polled value wins for the same log; new Inertia props start a new poll.
    const latestMessage =
        polledMessage && polledMessage.id === initialMessage?.id
            ? polledMessage
            : initialMessage;

    // React polls while the queued message is with the worker.
    usePolling<any>({
        url: latestMessage?.id
            ? `/customers/${customer.id}/message-status?log_id=${latestMessage.id}`
            : null,
        enabled: latestMessage?.status === 'queued',
        intervalMs: 2000,
        stopWhen: (json) => isTerminalMessageStatus(json.status),
        onData: (json) => {
            const next = json.message;
            if (!next) {
                return;
            }
            const previous = messageStatusRef.current;
            messageStatusRef.current = next.status;
            setPolledMessage(next);
            if (previous === 'queued' && next.status === 'sent') {
                toast.success(`Message sent via ${next.channel}.`);
            } else if (previous === 'queued' && next.status === 'failed') {
                toast.error(
                    `Message delivery failed: ${next.error || 'unknown error'}`,
                );
            } else if (previous === 'queued' && next.status === 'skipped') {
                toast.warning(`Message skipped: ${next.error || ''}`);
            }
        },
    });

    const submitWallet = (e: any) => {
        e.preventDefault();
        const endpoint =
            modal === 'topup'
                ? 'top-up'
                : modal === 'repay'
                  ? 'repay'
                  : 'adjust';
        const payload =
            modal === 'adjust'
                ? {
                      amount: Math.round(
                          parseFloat(String(amountMajor || 0)) * 10 ** decimals,
                      ),
                      note,
                  }
                : { amount: toMinor(amountMajor, decimals), method, note };
        router.post(`/customers/${customer.id}/wallet/${endpoint}`, payload, {
            onSuccess: () => {
                setModal(null);
                setAmountMajor('');
                setNote('');
            },
        });
    };

    return (
        <>
            <Head title={customer.name} />
            <PageHeader
                title={customer.name}
                subtitle={`${customer.phone} ${customer.email ? '· ' + customer.email : ''} ${customer.address ? '· ' + customer.address : ''}`}
                actions={
                    <>
                        {can('messages.send') && customer.balance < 0 && (
                            <button
                                className={btnSecondary}
                                onClick={() =>
                                    router.post(
                                        `/customers/${customer.id}/reminder`,
                                        {
                                            channel: customer.whatsapp_opt_in
                                                ? 'whatsapp'
                                                : 'sms',
                                        },
                                    )
                                }
                            >
                                Send debt reminder
                            </button>
                        )}
                        <button
                            className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50"
                            onClick={() => window.print()}
                        >
                            Print statement
                        </button>
                    </>
                }
            />

            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <StatCard
                    label="Wallet balance"
                    value={money(customer.balance, currentShop)}
                    hint={
                        customer.balance < 0
                            ? 'Customer owes the shop'
                            : customer.balance > 0
                              ? 'Prepaid credit'
                              : 'No balance'
                    }
                />
                <StatCard
                    label="Credit limit"
                    value={money(customer.credit_limit, currentShop)}
                    hint={`Available credit: ${money(customer.balance + customer.credit_limit, currentShop)}`}
                />
                <StatCard
                    label="Outstanding (0–30d)"
                    value={money(aging['0-30'], currentShop)}
                />
                <StatCard
                    label="Outstanding (31d+)"
                    value={money(
                        (aging['31-60'] || 0) +
                            (aging['61-90'] || 0) +
                            (aging['90+'] || 0),
                        currentShop,
                    )}
                    hint={`Terms: ${customer.credit_terms_days} days`}
                />
            </div>

            {latestMessage && (
                <div className="mt-4">
                    <MessageStatusChip log={latestMessage} />
                    {latestMessage.status === 'queued' && (
                        <span className="ml-2 text-xs text-gray-500">
                            Sending in the background…
                        </span>
                    )}
                </div>
            )}

            <div className="mt-4 flex flex-wrap gap-2">
                {can('wallet.topup') && (
                    <button
                        className={btnPrimary}
                        onClick={() => setModal('topup')}
                    >
                        Top up wallet
                    </button>
                )}
                {can('wallet.repay') && (
                    <button
                        className={btnSecondary}
                        onClick={() => setModal('repay')}
                    >
                        Record repayment
                    </button>
                )}
                {can('wallet.adjust') && (
                    <button
                        className={btnSecondary}
                        onClick={() => setModal('adjust')}
                    >
                        Wallet adjustment (manager)
                    </button>
                )}
            </div>

            <Card className="print-area mt-6 p-5">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <h2 className="font-semibold">
                        Statement — wallet transactions
                    </h2>
                    <div className="no-print flex items-end gap-2 text-sm">
                        <label>
                            From{' '}
                            <input
                                type="date"
                                className={inputCls}
                                value={range.from}
                                onChange={(e) =>
                                    setRange({
                                        ...range,
                                        from: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </label>
                        <label>
                            To{' '}
                            <input
                                type="date"
                                className={inputCls}
                                value={range.to}
                                onChange={(e) =>
                                    setRange({
                                        ...range,
                                        to: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </label>
                        <button
                            className={btnSecondary}
                            onClick={() =>
                                router.get(`/customers/${customer.id}`, range, {
                                    preserveState: true,
                                })
                            }
                        >
                            Filter
                        </button>
                    </div>
                </div>
                <div className="mt-3 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b text-gray-500">
                            <tr>
                                <th className="py-2 pr-3">Date</th>
                                <th className="pr-3">Type</th>
                                <th className="pr-3">Method</th>
                                <th className="pr-3 text-right">Amount</th>
                                <th className="pr-3 text-right">
                                    Balance after
                                </th>
                                <th>Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            {transactions.data.map((tx: any) => (
                                <tr
                                    key={tx.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="py-2 pr-3 text-gray-600">
                                        {new Date(
                                            tx.created_at,
                                        ).toLocaleString()}
                                    </td>
                                    <td className="pr-3">
                                        <Badge tone={statusTone(tx.type)}>
                                            {tx.type}
                                        </Badge>
                                    </td>
                                    <td className="pr-3 capitalize">
                                        {tx.method || '—'}
                                    </td>
                                    <td
                                        className={`pr-3 text-right font-medium ${tx.amount < 0 ? 'text-red-600' : 'text-green-700'}`}
                                    >
                                        {money(tx.amount, currentShop)}
                                    </td>
                                    <td className="pr-3 text-right">
                                        {money(tx.balance_after, currentShop)}
                                    </td>
                                    <td className="text-gray-600">
                                        {tx.note || ''}
                                    </td>
                                </tr>
                            ))}
                        </tbody>

                        <TotalsFooter>
                            <td className="py-2 pr-3" colSpan={3}>
                                Grand total (filtered range) — {txTotals.count}{' '}
                                transaction(s)
                            </td>
                            <td className="py-2 pr-3 text-right">
                                {money(txTotals.net, currentShop)}
                            </td>
                            <td className="py-2 pr-3 text-right">
                                {money(customer.balance, currentShop)}
                            </td>
                            <td className="py-2 text-xs font-normal text-gray-600">
                                In {money(txTotals.credits, currentShop)} · Out{' '}
                                {money(txTotals.debits, currentShop)}
                            </td>
                        </TotalsFooter>
                    </table>
                </div>
                <Pagination links={transactions.links} meta={transactions} />
            </Card>

            <Modal
                open={!!modal}
                title={
                    modal === 'topup'
                        ? 'Top up wallet'
                        : modal === 'repay'
                          ? 'Record repayment'
                          : 'Wallet adjustment'
                }
                onClose={() => setModal(null)}
            >
                <form onSubmit={submitWallet} className="space-y-3">
                    <Field
                        label={
                            modal === 'adjust'
                                ? 'Signed amount (negative to debit)'
                                : 'Amount'
                        }
                        error={errors.amount}
                    >
                        <input
                            required
                            type="number"
                            step="0.01"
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
                    {modal !== 'adjust' && (
                        <Field label="Payment method">
                            <select
                                className={inputCls}
                                value={method}
                                onChange={(e) =>
                                    setMethod(
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            >
                                <option value="cash">Cash</option>
                                <option value="card">Card</option>
                                <option value="transfer">Bank transfer</option>
                                <option value="pos">POS</option>
                            </select>
                        </Field>
                    )}
                    <Field
                        label={
                            modal === 'adjust' ? 'Reason (required)' : 'Note'
                        }
                        error={errors.note}
                    >
                        <input
                            required={modal === 'adjust'}
                            className={inputCls}
                            value={note}
                            onChange={(e) =>
                                setNote(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </Field>
                    <div className="flex gap-2">
                        <button className={btnPrimary} disabled={!amountMajor}>
                            Post
                        </button>
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => setModal(null)}
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </Modal>
        </>
    );
}
