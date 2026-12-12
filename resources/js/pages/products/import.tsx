import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Card,
    PageHeader,
    btnPrimary,
    btnSecondary,
} from '@/components/domain-ui';
import { usePolling } from '@/hooks/use-polling';

const TERMINAL = ['done', 'failed'];

export default function Import({
    report: initialReport,
    queued,
    importToken,
}: any) {
    const form = useForm({ file: null as any });
    const [report, setReport] = useState<any>(initialReport);
    const token = importToken || initialReport?.token || null;
    const statusUrl = token
        ? `/products/import/status?token=${encodeURIComponent(token)}`
        : '/products/import/status';

    // The import runs in a queue worker; React polls until it finishes.
    usePolling<any>({
        url: statusUrl,
        enabled: !!queued && !TERMINAL.includes(report?.status ?? ''),
        intervalMs: 2000,
        stopWhen: (json) => TERMINAL.includes(json.status),
        onData: (json) => {
            setReport(json.report);
            if (json.status === 'done') {
                toast.success(
                    `Import finished: ${json.report?.imported ?? 0} product(s) imported.`,
                );
            } else if (json.status === 'failed') {
                toast.error('Import failed — see the report below.');
            }
        },
    });

    const currentStatus = report?.status as string | undefined;
    const isRunning = queued && !TERMINAL.includes(currentStatus ?? '');

    return (
        <>
            <Head title="Import products" />
            <PageHeader
                title="Import products from CSV"
                subtitle="Columns: name, sku, barcode, category, brand, unit, cost_price, selling_price, tax_rate, reorder_level. Prices & tax are in major units / percent."
            />
            {isRunning && (
                <div
                    role="status"
                    className="mb-4 rounded-[3px] border border-[var(--theme-brass-ring)] bg-[var(--theme-brass-dim)] px-4 py-3 text-sm"
                >
                    <span className="animate-pulse font-medium">
                        {currentStatus === 'processing'
                            ? 'Importing…'
                            : 'Import queued'}
                    </span>{' '}
                    — processing in the background. This page updates live as
                    rows are imported.
                    {typeof report?.processed === 'number' &&
                        report.processed > 0 && (
                            <span className="text-gray-600">
                                {' '}
                                ({report.processed} row(s) processed)
                            </span>
                        )}
                </div>
            )}
            <Card className="max-w-2xl p-5">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/products/import', { forceFormData: true });
                    }}
                    className="flex flex-wrap items-end gap-3"
                >
                    <input
                        type="file"
                        accept=".csv,text/csv"
                        required
                        onChange={(e) =>
                            form.setData('file', e.target.files?.[0])
                        }
                    />
                    <button
                        className={btnPrimary}
                        disabled={
                            form.processing || !form.data.file || isRunning
                        }
                    >
                        {isRunning ? 'Importing…' : 'Import'}
                    </button>
                    <a href="/products/sample.csv" className={btnSecondary}>
                        Download sample CSV
                    </a>
                </form>
                {form.errors.file && (
                    <p className="mt-2 text-sm text-red-600">
                        {form.errors.file}
                    </p>
                )}
                {report && TERMINAL.includes(report.status ?? '') && (
                    <div className="mt-5 rounded-lg border border-gray-200 p-4 text-sm">
                        <p className="font-semibold">
                            {report.status === 'failed'
                                ? 'Import failed. '
                                : ''}
                            Imported {report.imported} product(s),{' '}
                            {report.errors.length} row(s) skipped.
                        </p>
                        {report.errors.length > 0 && (
                            <ul className="mt-2 max-h-64 list-disc overflow-y-auto pl-5 text-red-700">
                                {report.errors.map((e: any, i: any) => (
                                    <li key={i}>
                                        Row {e.row}: {e.error}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
                {report &&
                    !TERMINAL.includes(report.status ?? '') &&
                    !isRunning && (
                        <div className="mt-5 rounded-lg border border-gray-200 p-4 text-sm">
                            <p className="font-semibold">
                                Last import: Imported {report.imported}{' '}
                                product(s), {report.errors?.length ?? 0} row(s)
                                skipped.
                            </p>
                        </div>
                    )}
            </Card>
        </>
    );
}
