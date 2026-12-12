import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSmall,
    inputCls,
    statusTone,
} from '@/components/domain-ui';
import { usePolling } from '@/hooks/use-polling';

export default function Index({
    templates,
    logs,
    provider,
    providerBalance,
    readiness,
}: any) {
    const [polledRows, setPolledRows] = useState<any[] | null>(null);
    // Polled rows win while fresh; Inertia props seed the first paint.
    const rows = polledRows ?? logs.data ?? [];

    // React polls the message queue feed so queued -> sent/failed updates live.
    const { polling, lastCheckedAt, refetch } = usePolling<any>({
        url: '/messages/status',
        enabled: true,
        intervalMs: 3000,
        onData: (json) => setPolledRows(json.logs ?? []),
    });

    const queuedCount = rows.filter((r: any) => r.status === 'queued').length;

    const [form, setForm] = useState({
        channel: 'whatsapp',
        event: 'receipt',
        body: 'Hello {customer}, your receipt {invoice} totalling {amount} is ready. Balance: {balance}. Thank you!',
    });

    const submit = (e: any) => {
        e.preventDefault();
        router.post('/messages/templates', form, { onSuccess: () => {} });
    };

    return (
        <>
            <Head title="Messages" />
            <PageHeader
                title="SMS / WhatsApp"
                subtitle={`Provider: ${provider}${providerBalance ? ` · Termii balance ₦${providerBalance}` : ''} (log provider by default — set MESSAGE_PROVIDER=termii or whatsapp to go live). Opt-outs and daily caps are always respected.`}
            />

            {readiness && readiness.length > 0 && (
                <Card className="mb-6 p-5">
                    <h2 className="font-semibold">Go-live checklist</h2>
                    <p className="mt-1 text-xs text-gray-500">
                        Everything detectable in code. Items marked “manual”
                        need an approval in the provider dashboard — run{' '}
                        <code>php artisan shop:check-messaging</code> for the
                        same list in the terminal.
                    </p>
                    <ul className="mt-3 divide-y text-sm">
                        {readiness.map((check: any) => (
                            <li
                                key={check.key}
                                className="flex items-start gap-3 py-2"
                            >
                                <Badge
                                    tone={
                                        check.status === 'ok'
                                            ? 'green'
                                            : check.status === 'missing'
                                              ? 'red'
                                              : check.status === 'action'
                                                ? 'amber'
                                                : 'gray'
                                    }
                                >
                                    {check.status === 'ok'
                                        ? 'Ready'
                                        : check.status === 'missing'
                                          ? 'Missing'
                                          : check.status === 'action'
                                            ? 'Manual'
                                            : 'Optional'}
                                </Badge>
                                <span>
                                    <span className="font-medium">
                                        {check.label}
                                    </span>
                                    <span className="block text-xs text-gray-500">
                                        {check.detail}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            <div className="mb-4 flex flex-wrap items-center gap-3 text-sm text-gray-500">
                <span className="flex items-center gap-2">
                    <span className="h-2 w-2 animate-pulse rounded-full bg-[var(--theme-brass)]" />
                    {polling ? 'Live polling' : 'Polling paused'}
                    {lastCheckedAt
                        ? ` · checked ${new Date(lastCheckedAt).toLocaleTimeString()}`
                        : ''}
                </span>
                {queuedCount > 0 && (
                    <span className="font-medium text-[var(--theme-brass-hover)]">
                        {queuedCount} queued — waiting for the worker…
                    </span>
                )}
                <button className={btnSmall} onClick={() => void refetch()}>
                    Refresh now
                </button>
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="h-fit p-5">
                    <h2 className="font-semibold">Template editor</h2>
                    <p className="mt-1 text-xs text-gray-500">
                        Placeholders: {'{customer}'} {'{balance}'} {'{invoice}'}{' '}
                        {'{amount}'} {'{shop}'} — preview of the receipt
                        template is filled in below.
                    </p>
                    <form onSubmit={submit} className="mt-3 space-y-3">
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Channel">
                                <select
                                    className={inputCls}
                                    value={form.channel}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            channel: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                >
                                    <option value="sms">SMS</option>
                                    <option value="whatsapp">WhatsApp</option>
                                </select>
                            </Field>
                            <Field label="Event">
                                <select
                                    className={inputCls}
                                    value={form.event}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            event: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                >
                                    <option value="receipt">Receipt</option>
                                    <option value="top_up">
                                        Wallet top-up
                                    </option>
                                    <option value="repayment">Repayment</option>
                                    <option value="debt_reminder">
                                        Debt reminder
                                    </option>
                                </select>
                            </Field>
                        </div>
                        <Field label="Body (saved per shop/channel/event)">
                            <textarea
                                required
                                rows={4}
                                className={inputCls}
                                value={form.body}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        body: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                        </Field>
                        <p className="rounded-lg bg-gray-50 p-3 text-xs text-gray-600">
                            Preview:{' '}
                            {form.body
                                .replaceAll('{customer}', 'Adaeze')
                                .replaceAll('{invoice}', 'INV-000123')
                                .replaceAll('{amount}', '₦2,500.00')
                                .replaceAll('{balance}', '₦0.00')
                                .replaceAll('{shop}', 'AldidsBuy Main')}
                        </p>
                        <button className={btnPrimary}>Save template</button>
                    </form>
                    {templates.length > 0 && (
                        <ul className="mt-4 divide-y text-sm">
                            {templates.map((t: any) => (
                                <li key={t.id} className="py-2">
                                    <span className="capitalize">
                                        {t.channel}
                                    </span>{' '}
                                    · {t.event}:{' '}
                                    <span className="text-gray-500">
                                        {t.body}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card className="overflow-x-auto">
                    <h2 className="px-5 pt-5 font-semibold">Message log</h2>
                    <table className="mt-3 w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-2">When</th>
                                <th className="px-4 py-2">Customer</th>
                                <th className="px-4 py-2">Channel</th>
                                <th className="px-4 py-2">Status</th>
                                <th className="px-4 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((l: any) => (
                                <tr
                                    key={l.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="whitespace-nowrap px-4 py-2 text-gray-600">
                                        {new Date(
                                            l.created_at,
                                        ).toLocaleString()}
                                    </td>
                                    <td className="px-4 py-2">
                                        {l.customer?.name || l.to}
                                        <span className="block max-w-56 truncate text-xs text-gray-400">
                                            {l.body}
                                            {l.error ? ` · ${l.error}` : ''}
                                        </span>
                                    </td>
                                    <td className="px-4 py-2 capitalize">
                                        {l.channel}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge tone={statusTone(l.status)}>
                                            <span
                                                className={
                                                    l.status === 'queued'
                                                        ? 'animate-pulse'
                                                        : ''
                                                }
                                            >
                                                {l.status}
                                            </span>
                                        </Badge>
                                        {l.attempts > 0 && (
                                            <span className="block text-xs text-gray-400">
                                                attempt {l.attempts}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-2">
                                        {l.status === 'failed' && (
                                            <button
                                                className={btnSmall}
                                                onClick={() =>
                                                    router.post(
                                                        `/messages/${l.id}/retry`,
                                                        {},
                                                        {
                                                            onSuccess: () =>
                                                                void refetch(),
                                                        },
                                                    )
                                                }
                                            >
                                                Retry
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {rows.length === 0 && (
                        <p className="p-5 text-gray-500">
                            No messages sent yet.
                        </p>
                    )}
                    <div className="p-4">
                        <Pagination links={logs.links} meta={logs} />
                    </div>
                </Card>
            </div>
        </>
    );
}
