import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Badge,
    Card,
    ConfirmDialog,
    PageHeader,
    StatCard,
    btnSecondary,
    btnSmall,
    statusTone,
} from '@/components/domain-ui';
import { usePolling } from '@/hooks/use-polling';

export default function Index({ initialStatus }: any) {
    const [status, setStatus] = useState<any>(initialStatus);
    const [confirmForget, setConfirmForget] = useState<any>(null);
    const [checking, setChecking] = useState(false);

    // React polls the queue status feed continuously while this page is open.
    const { error, polling, lastCheckedAt, refetch } = usePolling<any>({
        url: '/queues/status',
        enabled: true,
        intervalMs: 3000,
        onData: (json) => setStatus(json),
    });

    const counts = status?.counts ?? {
        pending: 0,
        failed: 0,
        messages_queued: 0,
        messages_failed: 0,
    };

    const actOnFailed = async (uuid: string, action: 'retry' | 'forget') => {
        setChecking(true);
        try {
            const res = await fetch(
                `/queues/failed/${encodeURIComponent(uuid)}/${action}`,
                {
                    method: action === 'retry' ? 'POST' : 'DELETE',
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(
                    json.message || `Action failed (${res.status})`,
                );
            }
            if (json.status) {
                setStatus(json.status);
            }
            toast.success(json.message || 'Done.');
            await refetch();
        } catch (e: any) {
            toast.error(e?.message || 'Action failed.');
        } finally {
            setChecking(false);
        }
    };

    const importReport = status?.import;

    return (
        <>
            <Head title="Queues" />
            <PageHeader
                title="Queue monitor"
                subtitle={`Background jobs for this shop · driver: ${status?.connection ?? 'database'} · updates live every 3 seconds${lastCheckedAt ? ` · last checked ${new Date(lastCheckedAt).toLocaleTimeString()}` : ''}`}
                actions={
                    <button
                        className={btnSecondary}
                        onClick={() => void refetch()}
                    >
                        Refresh now
                    </button>
                }
            />

            {error && (
                <div className="mb-4 rounded-[3px] border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700">
                    Live status check failed: {error} — retrying automatically.
                </div>
            )}
            {polling && !error && (
                <p className="mb-4 flex items-center gap-2 text-sm text-gray-500">
                    <span className="h-2 w-2 animate-pulse rounded-full bg-[var(--theme-brass)]" />
                    Live polling active
                </p>
            )}

            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <StatCard label="Pending jobs" value={counts.pending} />
                <StatCard label="Failed jobs" value={counts.failed} />
                <StatCard
                    label="Messages queued"
                    value={counts.messages_queued}
                />
                <StatCard
                    label="Messages failed"
                    value={counts.messages_failed}
                />
            </div>

            {importReport &&
                ['queued', 'processing', 'failed'].includes(
                    importReport.status ?? '',
                ) && (
                    <div className="mt-6 rounded-[3px] border border-[var(--theme-brass-ring)] bg-[var(--theme-brass-dim)] px-4 py-3 text-sm">
                        <span className="animate-pulse font-medium">
                            Product import {importReport.status}
                        </span>{' '}
                        — {importReport.imported} imported
                        {importReport.processed
                            ? ` · ${importReport.processed} processed`
                            : ''}
                        {importReport.errors?.length
                            ? ` · ${importReport.errors.length} error(s)`
                            : ''}
                        .
                    </div>
                )}

            <div className="mt-6 grid items-start gap-6 xl:grid-cols-2">
                <Card className="overflow-x-auto">
                    <h2 className="px-5 pt-5 font-semibold">
                        Pending jobs ({status?.jobs?.length ?? 0})
                    </h2>
                    <table className="mt-3 w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-2">Job</th>
                                <th className="px-4 py-2">Queue</th>
                                <th className="px-4 py-2">Attempts</th>
                                <th className="px-4 py-2">Available</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(status?.jobs ?? []).map((job: any) => (
                                <tr
                                    key={`pending-${job.id}`}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-4 py-2 font-medium">
                                        {job.type}
                                    </td>
                                    <td className="px-4 py-2">{job.queue}</td>
                                    <td className="px-4 py-2">
                                        {job.attempts ?? '—'}
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-2 text-gray-600">
                                        {job.available_at
                                            ? new Date(
                                                  job.available_at,
                                              ).toLocaleString()
                                            : '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {(status?.jobs ?? []).length === 0 && (
                        <p className="p-5 text-gray-500">
                            No pending jobs for this shop. Queued work appears
                            here within a few seconds.
                        </p>
                    )}
                </Card>

                <Card className="overflow-x-auto">
                    <h2 className="px-5 pt-5 font-semibold">
                        Failed jobs ({status?.failed_jobs?.length ?? 0})
                    </h2>
                    <table className="mt-3 w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-2">Job</th>
                                <th className="px-4 py-2">Error</th>
                                <th className="px-4 py-2">Failed</th>
                                <th className="px-4 py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(status?.failed_jobs ?? []).map((job: any) => (
                                <tr
                                    key={`failed-${job.uuid}`}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-4 py-2 font-medium">
                                        {job.type}
                                    </td>
                                    <td className="max-w-56 px-4 py-2 text-red-600">
                                        <span className="block truncate">
                                            {job.exception || '—'}
                                        </span>
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-2 text-gray-600">
                                        {job.failed_at
                                            ? new Date(
                                                  job.failed_at,
                                              ).toLocaleString()
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-2">
                                        <div className="flex gap-1">
                                            <button
                                                className={btnSmall}
                                                disabled={checking}
                                                onClick={() =>
                                                    void actOnFailed(
                                                        job.uuid,
                                                        'retry',
                                                    )
                                                }
                                            >
                                                Retry
                                            </button>
                                            <button
                                                className={btnSmall}
                                                disabled={checking}
                                                onClick={() =>
                                                    setConfirmForget(job)
                                                }
                                            >
                                                Forget
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {(status?.failed_jobs ?? []).length === 0 && (
                        <p className="p-5 text-gray-500">
                            No failed jobs recorded.
                        </p>
                    )}
                </Card>
            </div>

            <Card className="mt-6 overflow-x-auto">
                <h2 className="px-5 pt-5 font-semibold">
                    Recent customer messages
                </h2>
                <p className="px-5 pt-1 text-xs text-gray-500">
                    Receipts, wallet confirmations and debt reminders sent
                    through the queue — statuses update live as workers process
                    them.
                </p>
                <table className="mt-3 w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-2">When</th>
                            <th className="px-4 py-2">Customer</th>
                            <th className="px-4 py-2">Channel</th>
                            <th className="px-4 py-2">Status</th>
                            <th className="px-4 py-2">Attempts</th>
                        </tr>
                    </thead>
                    <tbody>
                        {(status?.messages ?? []).map((m: any) => (
                            <tr key={m.id} className="border-b last:border-0">
                                <td className="whitespace-nowrap px-4 py-2 text-gray-600">
                                    {m.created_at
                                        ? new Date(
                                              m.created_at,
                                          ).toLocaleString()
                                        : '—'}
                                </td>
                                <td className="px-4 py-2">
                                    {m.customer || m.to}
                                    {m.error && (
                                        <span className="block max-w-56 truncate text-xs text-red-600">
                                            {m.error}
                                        </span>
                                    )}
                                </td>
                                <td className="px-4 py-2 capitalize">
                                    {m.channel}
                                </td>
                                <td className="px-4 py-2">
                                    <Badge tone={statusTone(m.status)}>
                                        <span
                                            className={
                                                m.status === 'queued'
                                                    ? 'animate-pulse'
                                                    : ''
                                            }
                                        >
                                            {m.status}
                                        </span>
                                    </Badge>
                                </td>
                                <td className="px-4 py-2">{m.attempts}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {(status?.messages ?? []).length === 0 && (
                    <p className="p-5 text-gray-500">
                        No messages have been queued for this shop yet.
                    </p>
                )}
                <div className="flex gap-2 p-4">
                    <button
                        className={btnSecondary}
                        onClick={() => router.visit('/messages')}
                    >
                        Open Messages
                    </button>
                    <button
                        className={btnSecondary}
                        onClick={() => router.visit('/customers/debtors')}
                    >
                        Open Debtors
                    </button>
                </div>
            </Card>

            <ConfirmDialog
                open={!!confirmForget}
                title="Forget failed job?"
                message="This failed job will be removed without running. Use Retry instead if the underlying problem is fixed."
                confirmLabel="Forget job"
                onClose={() => setConfirmForget(null)}
                onConfirm={() => {
                    void actOnFailed(confirmForget.uuid, 'forget');
                    setConfirmForget(null);
                }}
            />
        </>
    );
}
