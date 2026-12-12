import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    EmptyState,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSecondary,
    inputCls,
    money,
    TotalsFooter,
    ConfirmDialog,
    ProductImage,
} from '@/components/domain-ui';

export default function Index({
    products,
    totals,
    filters,
    categories,
    canManage,
}: any) {
    const { currentShop } = usePage().props;
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const set = (key: any, value: any) =>
        router.get(
            '/products',
            { ...filters, [key]: value === '' ? undefined : value },
            { preserveState: true, preserveScroll: true },
        );

    return (
        <>
            <Head title="Products" />
            <PageHeader
                title="Products"
                subtitle="Catalog for the current shop. Search by name, SKU or barcode."
                actions={
                    canManage && (
                        <>
                            <a href="/products/export" className={btnSecondary}>
                                Export CSV
                            </a>
                            <a
                                href="/products/export?format=xlsx"
                                className={btnSecondary}
                            >
                                Export Excel
                            </a>
                            <Link
                                href="/products/import"
                                className={btnSecondary}
                            >
                                Import CSV
                            </Link>
                            <Link
                                href="/products/create"
                                className={btnPrimary}
                            >
                                New product
                            </Link>
                        </>
                    )
                }
            />

            <Card className="p-4">
                <div className="flex flex-wrap items-end gap-3">
                    <label className="min-w-56 flex-1 text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Search
                        </span>
                        <input
                            className={inputCls}
                            placeholder="Name, SKU or barcode…"
                            defaultValue={filters.search || ''}
                            onKeyDown={(e) =>
                                e.key === 'Enter' &&
                                set(
                                    'search',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                            onBlur={(e) =>
                                set(
                                    'search',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Category
                        </span>
                        <select
                            className={inputCls}
                            value={filters.category_id || ''}
                            onChange={(e) =>
                                set(
                                    'category_id',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        >
                            <option value="">All</option>
                            {categories.map((c: any) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Status
                        </span>
                        <select
                            className={inputCls}
                            value={filters.active ?? ''}
                            onChange={(e) =>
                                set(
                                    'active',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        >
                            <option value="">All</option>
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block font-medium text-gray-700">
                            Sort
                        </span>
                        <select
                            className={inputCls}
                            value={filters.sort || 'name'}
                            onChange={(e) =>
                                set(
                                    'sort',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        >
                            <option value="name">Name</option>
                            <option value="selling_price">Selling price</option>
                            <option value="cost_price">Cost price</option>
                        </select>
                    </label>
                    <label className="flex items-center gap-2 pb-2 text-sm">
                        <input
                            type="checkbox"
                            checked={!!filters.low_stock}
                            onChange={(e) =>
                                set('low_stock', e.target.checked ? '1' : '')
                            }
                        />{' '}
                        Low stock only
                    </label>
                </div>
            </Card>

            {products.data.length === 0 ? (
                <div className="mt-6">
                    <EmptyState>
                        No products match.{' '}
                        {canManage && (
                            <Link
                                className="text-[var(--theme-brass-hover)] hover:underline"
                                href="/products/create"
                            >
                                Create the first product →
                            </Link>
                        )}
                    </EmptyState>
                </div>
            ) : (
                <Card className="mt-6 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-3">Product</th>
                                <th className="px-4 py-3">SKU / Barcode</th>
                                <th className="px-4 py-3">Category</th>
                                <th className="px-4 py-3 text-right">Cost</th>
                                <th className="px-4 py-3 text-right">
                                    Selling
                                </th>
                                <th className="px-4 py-3 text-right">Stock</th>
                                <th className="px-4 py-3">Status</th>
                                {canManage && (
                                    <th className="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {products.data.map((p: any) => {
                                const qty = p.stock_level
                                    ? Number(p.stock_level.quantity)
                                    : 0;
                                const low =
                                    p.track_stock &&
                                    qty <= Number(p.reorder_level);
                                return (
                                    <tr
                                        key={p.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3">
                                                <ProductImage
                                                    product={p}
                                                    className="h-10 w-10 shrink-0 rounded-[3px] border border-[var(--theme-border-mid)]"
                                                />
                                                <div className="min-w-0">
                                                    <span className="block truncate font-medium">
                                                        {p.name}
                                                    </span>
                                                    <span className="block text-xs text-gray-400">
                                                        {p.brand?.name || ''}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {p.sku}
                                            <span className="block text-xs">
                                                {p.barcode || ''}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            {p.category?.name || '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {money(p.cost_price, currentShop)}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {money(
                                                p.selling_price,
                                                currentShop,
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {p.track_stock ? (
                                                <Badge
                                                    tone={
                                                        low ? 'amber' : 'gray'
                                                    }
                                                >
                                                    {qty} {p.unit?.name || ''}
                                                    {low ? ' · low' : ''}
                                                </Badge>
                                            ) : (
                                                'Not tracked'
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {p.is_active ? (
                                                <Badge tone="green">
                                                    Active
                                                </Badge>
                                            ) : (
                                                <Badge>Inactive</Badge>
                                            )}
                                        </td>
                                        {canManage && (
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/inventory/products/${p.id}`}
                                                    className="text-[var(--theme-brass-hover)] hover:underline"
                                                >
                                                    History
                                                </Link>
                                                {' · '}
                                                <Link
                                                    href={`/products/${p.id}/edit`}
                                                    className="text-[var(--theme-brass-hover)] hover:underline"
                                                >
                                                    Edit
                                                </Link>
                                                {' · '}
                                                <button
                                                    className="text-red-600 hover:underline"
                                                    onClick={() => {
                                                        setConfirmAction({
                                                            title: 'Delete product',
                                                            message: `Delete ${p.name}?`,
                                                            confirmLabel:
                                                                'Delete',
                                                            action: () =>
                                                                router.delete(
                                                                    `/products/${p.id}`,
                                                                ),
                                                        });
                                                    }}
                                                >
                                                    Delete
                                                </button>
                                            </td>
                                        )}
                                    </tr>
                                );
                            })}
                        </tbody>

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={3}>
                                Grand total — {totals.product_count} product(s)
                                in filter (quantity × price)
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.cost_value, currentShop)}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.selling_value, currentShop)}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {totals.total_quantity}
                            </td>
                            <td
                                className="px-4 py-3"
                                colSpan={canManage ? 2 : 1}
                            />
                        </TotalsFooter>
                    </table>
                </Card>
            )}
            <Pagination links={products.links} meta={products} />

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
