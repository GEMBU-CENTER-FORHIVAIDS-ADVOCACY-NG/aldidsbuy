import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Card,
    ConfirmDialog,
    PageHeader,
    btnSecondary,
    inputCls,
} from '@/components/domain-ui';

function Section({ title, items, endpoint, canManage, renderExtra }: any) {
    const [name, setName] = useState('');
    const [extra, setExtra] = useState<any>({});
    const [confirmAction, setConfirmAction] = useState<any>(null);
    return (
        <>
            <Card className="p-5">
                <h2 className="font-semibold">{title}</h2>
                <ul className="mt-3 divide-y text-sm">
                    {items.map((item: any) => (
                        <li
                            key={item.id}
                            className="flex items-center justify-between py-2"
                        >
                            <span>
                                {item.name}{' '}
                                {item.symbol && (
                                    <span className="text-gray-400">
                                        ({item.symbol})
                                    </span>
                                )}{' '}
                                <span className="text-xs text-gray-400">
                                    {item.products_count} product(s)
                                </span>
                            </span>
                            {canManage && (
                                <button
                                    className="text-red-600 hover:underline"
                                    onClick={() =>
                                        setConfirmAction({
                                            title: 'Delete item',
                                            message: `Delete ${item.name}? This cannot be undone.`,
                                            confirmLabel: 'Delete',
                                            action: () =>
                                                router.delete(
                                                    `${endpoint}/${item.id}`,
                                                ),
                                        })
                                    }
                                >
                                    Delete
                                </button>
                            )}
                        </li>
                    ))}
                    {items.length === 0 && (
                        <li className="py-2 text-gray-500">None yet.</li>
                    )}
                </ul>
                {canManage && (
                    <form
                        className="mt-4 space-y-2 border-t pt-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(
                                endpoint,
                                { name, ...extra },
                                {
                                    onSuccess: () => {
                                        setName('');
                                        setExtra({});
                                    },
                                },
                            );
                        }}
                    >
                        <input
                            required
                            className={inputCls}
                            placeholder={`New ${title.toLowerCase().replace(/s$/, '')} name`}
                            value={name}
                            onChange={(e) =>
                                setName(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                        {renderExtra && renderExtra(extra, setExtra)}
                        <button className={btnSecondary}>Add</button>
                    </form>
                )}
            </Card>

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

export default function Index({ categories, brands, units, canManage }: any) {
    return (
        <>
            <Head title="Catalog" />
            <PageHeader
                title="Catalog"
                subtitle="Categories, brands and units for this shop."
            />
            <div className="grid gap-6 lg:grid-cols-3">
                <Section
                    title="Categories"
                    items={categories}
                    endpoint="/catalog/categories"
                    canManage={canManage}
                    renderExtra={(extra: any, setExtra: any) => (
                        <select
                            className={inputCls}
                            value={extra.parent_id || ''}
                            onChange={(e) =>
                                setExtra({
                                    parent_id:
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value || null,
                                })
                            }
                        >
                            <option value="">Top-level category</option>
                            {categories.map((c: any) => (
                                <option key={c.id} value={c.id}>
                                    Under {c.name}
                                </option>
                            ))}
                        </select>
                    )}
                />
                <Section
                    title="Brands"
                    items={brands}
                    endpoint="/catalog/brands"
                    canManage={canManage}
                />
                <Section
                    title="Units"
                    items={units}
                    endpoint="/catalog/units"
                    canManage={canManage}
                    renderExtra={(extra: any, setExtra: any) => (
                        <div className="grid grid-cols-2 gap-2">
                            <input
                                className={inputCls}
                                placeholder="Symbol (e.g. kg)"
                                value={extra.symbol || ''}
                                onChange={(e) =>
                                    setExtra({
                                        ...extra,
                                        symbol: (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    })
                                }
                            />
                            <input
                                type="number"
                                min="1"
                                className={inputCls}
                                placeholder="Conversion factor"
                                value={extra.conversion_factor || ''}
                                onChange={(e) =>
                                    setExtra({
                                        ...extra,
                                        conversion_factor:
                                            Number(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            ) || 1,
                                    })
                                }
                            />
                            <select
                                className={`${inputCls} col-span-2`}
                                value={extra.base_unit_id || ''}
                                onChange={(e) =>
                                    setExtra({
                                        ...extra,
                                        base_unit_id:
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value || null,
                                    })
                                }
                            >
                                <option value="">
                                    Base unit (for conversions, e.g. carton = 24
                                    piece)
                                </option>
                                {units.map((u: any) => (
                                    <option key={u.id} value={u.id}>
                                        1 {u.name} = factor {u.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                />
            </div>
        </>
    );
}
