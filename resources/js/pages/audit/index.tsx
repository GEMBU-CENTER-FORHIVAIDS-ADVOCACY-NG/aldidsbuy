import { Head, router } from '@inertiajs/react';
import { Card, PageHeader } from '@/components/domain-ui';

export default function Index({ activities }: any) {
    return (
        <>
            <Head title="Audit log" />
            <PageHeader
                title="Audit log"
                subtitle="Who changed prices, stock, wallets, sales and memberships in this shop."
            />
            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3">When</th>
                            <th className="px-4 py-3">Event</th>
                            <th className="px-4 py-3">By</th>
                            <th className="px-4 py-3">Subject</th>
                            <th className="px-4 py-3">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        {activities.data.map((a: any) => (
                            <tr key={a.id} className="border-b last:border-0">
                                <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                                    {new Date(a.created_at).toLocaleString()}
                                </td>
                                <td className="px-4 py-3 font-medium">
                                    {a.description}
                                </td>
                                <td className="px-4 py-3">
                                    {a.causer || 'System'}
                                </td>
                                <td className="px-4 py-3 text-gray-500">
                                    {a.subject_type
                                        ? `${a.subject_type.split('\\').pop()} #${a.subject_id}`
                                        : '—'}
                                </td>
                                <td
                                    className="max-w-md truncate px-4 py-3 text-gray-500"
                                    title={JSON.stringify(a.properties)}
                                >
                                    {JSON.stringify(a.properties)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {activities.data.length === 0 && (
                    <p className="p-6 text-center text-gray-500">
                        No audit events for this shop yet.
                    </p>
                )}
            </Card>
            <div className="mt-4 flex gap-2 text-sm">
                {activities.current_page > 1 && (
                    <button
                        className="rounded-lg border bg-white px-3 py-1.5"
                        onClick={() =>
                            router.get(
                                '/audit',
                                { page: activities.current_page - 1 },
                                { preserveScroll: true },
                            )
                        }
                    >
                        ← Newer
                    </button>
                )}
                {activities.current_page < activities.last_page && (
                    <button
                        className="rounded-lg border bg-white px-3 py-1.5"
                        onClick={() =>
                            router.get(
                                '/audit',
                                { page: activities.current_page + 1 },
                                { preserveScroll: true },
                            )
                        }
                    >
                        Older →
                    </button>
                )}
                <span className="py-1.5 text-gray-500">
                    Page {activities.current_page} of {activities.last_page} (
                    {activities.total} events)
                </span>
            </div>
        </>
    );
}
