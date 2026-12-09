import { Head, useForm } from '@inertiajs/react';
import {
    Card,
    PageHeader,
    btnPrimary,
    btnSecondary,
} from '@/components/domain-ui';

export default function Import({ report }: any) {
    const form = useForm({ file: null as any });
    return (
        <>
            <Head title="Import products" />
            <PageHeader
                title="Import products from CSV"
                subtitle="Columns: name, sku, barcode, category, brand, unit, cost_price, selling_price, tax_rate, reorder_level. Prices & tax are in major units / percent."
            />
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
                        disabled={form.processing || !form.data.file}
                    >
                        Import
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
                {report && (
                    <div className="mt-5 rounded-lg border border-gray-200 p-4 text-sm">
                        <p className="font-semibold">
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
            </Card>
        </>
    );
}
