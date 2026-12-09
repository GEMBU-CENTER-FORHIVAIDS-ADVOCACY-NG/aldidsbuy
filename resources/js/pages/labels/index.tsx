import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Card,
    PageHeader,
    Pagination,
    btnPrimary,
    inputCls,
    money,
} from '@/components/domain-ui';

/** Decorative Code128-like bars derived from the code — verify scannability with your scanner and use a printer driver for production labels. */
function BarcodeBars({ code }: any) {
    const bars = [];
    let seed = 0;
    for (const ch of code || '') seed += ch.charCodeAt(0) * 7;
    for (let i = 0; i < 42; i++) {
        seed = (seed * 31 + i * 17) % 97;
        bars.push(
            <span
                key={i}
                className="inline-block bg-black [print-color-adjust:exact]"
                style={{ width: `${1 + (seed % 3)}px`, height: '22px' }}
            />,
        );
    }
    return (
        <div className="flex items-stretch justify-center gap-px overflow-hidden">
            {bars}
        </div>
    );
}

export default function Index({ products, filters }: any) {
    const { currentShop } = usePage().props;
    const [search, setSearch] = useState(filters?.search || '');
    // Selected products with snapshots, so the print queue survives pagination.
    const [selected, setSelected] = useState<Record<string, any>>({});
    const [printing, setPrinting] = useState(false);

    const queue = Object.values(selected).filter(
        (entry: any) => Number(entry.qty) > 0,
    );
    const labels = queue.flatMap((entry: any) =>
        Array.from({ length: Number(entry.qty) }, (_, i) => ({
            key: `${entry.product.id}-${i}`,
            product: entry.product,
        })),
    );

    // Print only after React has committed the print area to the DOM.
    useEffect(() => {
        if (!printing) {
            return;
        }
        const timer = setTimeout(() => {
            window.print();
            setPrinting(false);
        }, 150);
        return () => clearTimeout(timer);
    }, [printing]);

    const submitSearch = () =>
        router.get(
            '/labels',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true },
        );

    return (
        <>
            <Head title="Barcode labels" />
            <PageHeader
                title="Barcode label printer"
                subtitle="Choose quantities, print shelf labels (47×26mm — 4 columns × 10 rows = 40 labels per A4 sheet), then test scannability with your scanner before production use."
                actions={
                    <button
                        className={btnPrimary}
                        disabled={!labels.length}
                        onClick={() => setPrinting(true)}
                    >
                        Print {labels.length} label(s)
                    </button>
                }
            />

            <Card className="p-4">
                <input
                    className={inputCls}
                    placeholder="Filter products…"
                    value={search}
                    onChange={(e) =>
                        setSearch(
                            (e.target as unknown as { value: string }).value,
                        )
                    }
                    onKeyDown={(e) => e.key === 'Enter' && submitSearch()}
                    onBlur={submitSearch}
                />
            </Card>

            <Card className="mt-4 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3">Product</th>
                            <th className="px-4 py-3">Barcode</th>
                            <th className="px-4 py-3 text-right">Price</th>
                            <th className="px-4 py-3 text-right">Labels</th>
                        </tr>
                    </thead>
                    <tbody>
                        {products.data.map((p: any) => (
                            <tr key={p.id} className="border-b last:border-0">
                                <td className="px-4 py-3 font-medium">
                                    {p.name}
                                </td>
                                <td className="px-4 py-3 text-gray-600">
                                    {p.barcode || p.sku}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(p.selling_price, currentShop)}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <input
                                        type="number"
                                        min="0"
                                        className={`${inputCls} w-24! text-right`}
                                        value={selected[p.id]?.qty || ''}
                                        onChange={(e) =>
                                            setSelected({
                                                ...selected,
                                                [p.id]: {
                                                    product: p,
                                                    qty: (
                                                        e.target as unknown as {
                                                            value: string;
                                                        }
                                                    ).value,
                                                },
                                            })
                                        }
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>

            {products.last_page > 1 && (
                <Pagination
                    links={products.links}
                    meta={products}
                    preserveState
                />
            )}

            {labels.length > 0 && (
                <div className="mt-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm font-medium">
                    Label queue: {labels.length} label(s) · Est. retail value{' '}
                    {money(
                        labels.reduce(
                            (s: any, l: any) =>
                                s + Number(l.product.selling_price || 0),
                            0,
                        ),
                        currentShop,
                    )}
                </div>
            )}

            {printing && labels.length > 0 && (
                <div className="print-area label-print-area mt-6 flex flex-wrap gap-[2mm]">
                    {labels.map(({ key, product }: any) => (
                        <div
                            key={key}
                            className="break-inside-avoid border border-gray-300 bg-white p-1.5 text-center"
                            style={{ width: '47mm', height: '26mm' }}
                        >
                            <p
                                className="truncate text-[9px] font-semibold tracking-widest text-gray-500 uppercase"
                                title={currentShop?.name}
                            >
                                {currentShop?.name}
                            </p>
                            <p className="truncate text-xs font-medium">
                                {product.name}
                            </p>
                            <p className="text-sm font-bold">
                                {money(product.selling_price, currentShop)}
                            </p>
                            <BarcodeBars
                                code={product.barcode || product.sku}
                            />
                            <p className="text-[10px] tracking-widest">
                                {product.barcode || product.sku}
                            </p>
                        </div>
                    ))}
                </div>
            )}
        </>
    );
}
