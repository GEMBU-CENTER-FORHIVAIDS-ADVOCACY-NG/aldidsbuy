import { Head, usePage } from '@inertiajs/react';
import {
    Badge,
    Card,
    PageHeader,
    Pagination,
    StatCard,
    money,
    TotalsFooter,
} from '@/components/domain-ui';

export default function History({ product, movements, totals }: any) {
    const { currentShop } = usePage().props;
    return (
        <>
            <Head title={`Stock history — ${product.name}`} />
            <PageHeader
                title={product.name}
                subtitle={`${product.sku} · ${product.barcode || ''} · movement ledger (append-only)`}
            />
            <div className="grid grid-cols-3 gap-4">
                <StatCard
                    label="On hand"
                    value={
                        product.stock_level
                            ? Number(product.stock_level.quantity)
                            : 0
                    }
                />
                <StatCard
                    label="Avg cost"
                    value={money(
                        product.stock_level?.avg_cost || 0,
                        currentShop,
                    )}
                />
                <StatCard
                    label="Selling price"
                    value={money(product.selling_price, currentShop)}
                />
            </div>
            <Card className="mt-6 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-4 py-3">When</th>
                            <th className="px-4 py-3">Type</th>
                            <th className="px-4 py-3 text-right">Quantity</th>
                            <th className="px-4 py-3 text-right">Unit cost</th>
                            <th className="px-4 py-3">Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        {movements.data.map((m: any) => (
                            <tr key={m.id} className="border-b last:border-0">
                                <td className="px-4 py-3 text-gray-600">
                                    {new Date(m.created_at).toLocaleString()}
                                </td>
                                <td className="px-4 py-3">
                                    <Badge
                                        tone={
                                            Number(m.quantity) >= 0
                                                ? 'green'
                                                : 'red'
                                        }
                                    >
                                        {m.type}
                                    </Badge>
                                </td>
                                <td className="px-4 py-3 text-right font-medium">
                                    {Number(m.quantity) > 0 ? '+' : ''}
                                    {m.quantity}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    {money(m.unit_cost, currentShop)}
                                </td>
                                <td className="px-4 py-3 text-gray-600">
                                    {m.note || '—'}
                                </td>
                            </tr>
                        ))}
                    </tbody>

                    <TotalsFooter>
                        <td className="px-4 py-3" colSpan={2}>
                            Grand total (all movements)
                        </td>
                        <td className="px-4 py-3 text-right">
                            {totals.qty_net > 0 ? '+' : ''}
                            {totals.qty_net} (+{totals.qty_in} / −
                            {totals.qty_out})
                        </td>
                        <td className="px-4 py-3" />
                        <td className="px-4 py-3 text-gray-600">
                            In {money(totals.value_in, currentShop)} · Out{' '}
                            {money(totals.value_out, currentShop)}
                        </td>
                    </TotalsFooter>
                </table>
            </Card>
            <Pagination links={movements.links} meta={movements} />
        </>
    );
}
