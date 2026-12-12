import { Head, useForm, usePage } from '@inertiajs/react';
import {
    Card,
    Field,
    PageHeader,
    btnPrimary,
    btnSecondary,
    fromMinor,
    inputCls,
    toMinor,
} from '@/components/domain-ui';

export default function Form({
    product,
    categories,
    brands,
    units,
    defaultTaxBps,
}: any) {
    const { currentShop } = usePage().props;
    const decimals = currentShop?.currency_decimals ?? 2;
    const form = useForm({
        name: product?.name || '',
        sku: product?.sku || '',
        barcode: product?.barcode || '',
        category_id: product?.category_id || '',
        brand_id: product?.brand_id || '',
        unit_id: product?.unit_id || '',
        cost_price_major: product
            ? fromMinor(product.cost_price, decimals)
            : '',
        selling_price_major: product
            ? fromMinor(product.selling_price, decimals)
            : '',
        tax_percent: product
            ? String(Number(product.tax_rate_bps) / 100)
            : String(Number(defaultTaxBps) / 100),
        reorder_level: product?.reorder_level ?? 0,
        is_active: product ? !!product.is_active : true,
        track_stock: product ? !!product.track_stock : true,
        image: null as any,
        extra_barcodes: (product?.barcodes || [])
            .map((b: any) => b.barcode)
            .join('\n'),
        variants: (product?.variants || []).map((v: any) => ({
            name: v.name,
            sku: v.sku || '',
            selling_price_major: fromMinor(v.selling_price, decimals),
            cost_price_major: fromMinor(v.cost_price, decimals),
        })),
        price_tiers: (product?.price_tiers || []).map((t: any) => ({
            name: t.name,
            min_quantity: String(t.min_quantity),
            price_major: fromMinor(t.price, decimals),
        })),
    });

    const generate = async () => {
        const res = await fetch('/products/generate', {
            headers: { Accept: 'application/json' },
        });
        const json = await res.json();
        form.setData((d) => ({
            ...d,
            sku: d.sku || json.sku,
            barcode: d.barcode || json.barcode,
        }));
    };

    const submit = (e: any) => {
        e.preventDefault();
        form.transform((d) => ({
            ...(product ? { _method: 'PUT' } : {}),
            name: d.name,
            sku: d.sku,
            barcode: d.barcode || null,
            category_id: d.category_id || null,
            brand_id: d.brand_id || null,
            unit_id: d.unit_id || null,
            cost_price: toMinor(d.cost_price_major, decimals),
            selling_price: toMinor(d.selling_price_major, decimals),
            tax_rate_bps: Math.round(
                parseFloat(String(d.tax_percent || 0)) * 100,
            ),
            reorder_level: d.reorder_level,
            is_active: d.is_active,
            track_stock: d.track_stock,
            image: d.image,
            barcodes: d.extra_barcodes
                .split('\n')
                .map((s: any) => s.trim())
                .filter(Boolean),
            variants: d.variants
                .filter((v: any) => v.name.trim())
                .map((v: any) => ({
                    name: v.name,
                    sku: v.sku || null,
                    selling_price: toMinor(v.selling_price_major, decimals),
                    cost_price: toMinor(v.cost_price_major, decimals),
                })),
            price_tiers: d.price_tiers
                .filter((t: any) => t.name.trim())
                .map((t: any) => ({
                    name: t.name,
                    min_quantity: Number(t.min_quantity || 1),
                    price: toMinor(t.price_major, decimals),
                })),
        }));
        form.post(product ? `/products/${product.id}` : '/products', {
            forceFormData: true,
        });
    };

    return (
        <>
            <Head title={product ? 'Edit product' : 'New product'} />
            <PageHeader
                title={product ? `Edit ${product.name}` : 'New product'}
                subtitle="Prices are entered in major units and stored as integer minor units."
            />
            <Card className="max-w-3xl p-5">
                <form onSubmit={submit} className="space-y-4">
                    <Field label="Product name" error={form.errors.name}>
                        <input
                            required
                            className={inputCls}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData(
                                    'name',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="SKU" error={form.errors.sku}>
                            <input
                                required
                                className={inputCls}
                                value={form.data.sku}
                                onChange={(e) =>
                                    form.setData(
                                        'sku',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Barcode (primary)"
                            error={form.errors.barcode}
                        >
                            <input
                                className={inputCls}
                                value={form.data.barcode}
                                onChange={(e) =>
                                    form.setData(
                                        'barcode',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <button
                        type="button"
                        className={btnSecondary}
                        onClick={generate}
                    >
                        Generate SKU / barcode
                    </button>
                    <Field label="Additional barcodes (one per line)">
                        <textarea
                            rows={2}
                            className={inputCls}
                            value={form.data.extra_barcodes}
                            onChange={(e) =>
                                form.setData(
                                    'extra_barcodes',
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                        />
                    </Field>
                    <div className="grid grid-cols-3 gap-3">
                        <Field label="Category" error={form.errors.category_id}>
                            <select
                                className={inputCls}
                                value={form.data.category_id}
                                onChange={(e) =>
                                    form.setData(
                                        'category_id',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            >
                                <option value="">—</option>
                                {categories.map((c: any) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Brand" error={form.errors.brand_id}>
                            <select
                                className={inputCls}
                                value={form.data.brand_id}
                                onChange={(e) =>
                                    form.setData(
                                        'brand_id',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            >
                                <option value="">—</option>
                                {brands.map((b: any) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Unit" error={form.errors.unit_id}>
                            <select
                                className={inputCls}
                                value={form.data.unit_id}
                                onChange={(e) =>
                                    form.setData(
                                        'unit_id',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            >
                                <option value="">—</option>
                                {units.map((u: any) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                        {u.conversion_factor > 1
                                            ? ` (=${u.conversion_factor} base)`
                                            : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <Field
                            label={`Cost price (${currentShop?.currency_symbol || ''})`}
                            error={(form.errors as any).cost_price}
                        >
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                className={inputCls}
                                value={form.data.cost_price_major}
                                onChange={(e) =>
                                    form.setData(
                                        'cost_price_major',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label={`Selling price (${currentShop?.currency_symbol || ''})`}
                            error={(form.errors as any).selling_price}
                        >
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                className={inputCls}
                                value={form.data.selling_price_major}
                                onChange={(e) =>
                                    form.setData(
                                        'selling_price_major',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <Field
                            label="Tax rate %"
                            error={(form.errors as any).tax_rate_bps}
                        >
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                className={inputCls}
                                value={form.data.tax_percent}
                                onChange={(e) =>
                                    form.setData(
                                        'tax_percent',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Reorder level"
                            error={form.errors.reorder_level}
                        >
                            <input
                                type="number"
                                step="0.001"
                                min="0"
                                className={inputCls}
                                value={form.data.reorder_level}
                                onChange={(e) =>
                                    form.setData(
                                        'reorder_level',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Product image" error={form.errors.image}>
                        {product?.image_path && (
                            <img
                                src={`/storage/${product.image_path}`}
                                alt={product.name}
                                className="mb-2 h-24 w-24 rounded-[3px] border border-[var(--theme-border-mid)] object-cover"
                            />
                        )}
                        <input
                            type="file"
                            accept="image/*"
                            onChange={(e) =>
                                form.setData('image', e.target.files?.[0])
                            }
                        />
                    </Field>

                    <div>
                        <div className="mb-2 flex items-center justify-between">
                            <h3 className="font-medium">Variants</h3>
                            <button
                                type="button"
                                className={btnSecondary}
                                onClick={() =>
                                    form.setData('variants', [
                                        ...form.data.variants,
                                        {
                                            name: '',
                                            sku: '',
                                            selling_price_major: '',
                                            cost_price_major: '',
                                        },
                                    ])
                                }
                            >
                                + Add variant
                            </button>
                        </div>
                        <p className="mb-2 text-xs text-gray-500">
                            Size/flavour options with their own prices (e.g.
                            Small / Large). Leave blank for none.
                        </p>
                        {form.data.variants.map((v: any, idx: number) => (
                            <div key={idx} className="mb-2 flex gap-2">
                                <input
                                    className={`${inputCls} flex-1`}
                                    placeholder="Name (e.g. Large 1kg)"
                                    value={v.name}
                                    onChange={(e) =>
                                        form.setData(
                                            'variants',
                                            form.data.variants.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              name: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <input
                                    className={`${inputCls} w-32`}
                                    placeholder="SKU"
                                    value={v.sku}
                                    onChange={(e) =>
                                        form.setData(
                                            'variants',
                                            form.data.variants.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              sku: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    className={`${inputCls} w-28`}
                                    placeholder="Cost"
                                    value={v.cost_price_major}
                                    onChange={(e) =>
                                        form.setData(
                                            'variants',
                                            form.data.variants.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              cost_price_major:
                                                                  (
                                                                      e.target as unknown as {
                                                                          value: string;
                                                                      }
                                                                  ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    className={`${inputCls} w-28`}
                                    placeholder="Selling"
                                    value={v.selling_price_major}
                                    onChange={(e) =>
                                        form.setData(
                                            'variants',
                                            form.data.variants.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              selling_price_major:
                                                                  (
                                                                      e.target as unknown as {
                                                                          value: string;
                                                                      }
                                                                  ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <button
                                    type="button"
                                    className="shrink-0 text-red-500"
                                    aria-label="Remove variant"
                                    onClick={() =>
                                        form.setData(
                                            'variants',
                                            form.data.variants.filter(
                                                (_: any, j: number) =>
                                                    j !== idx,
                                            ),
                                        )
                                    }
                                >
                                    ✕
                                </button>
                            </div>
                        ))}
                    </div>

                    <div>
                        <div className="mb-2 flex items-center justify-between">
                            <h3 className="font-medium">Price tiers</h3>
                            <button
                                type="button"
                                className={btnSecondary}
                                onClick={() =>
                                    form.setData('price_tiers', [
                                        ...form.data.price_tiers,
                                        {
                                            name: '',
                                            min_quantity: '1',
                                            price_major: '',
                                        },
                                    ])
                                }
                            >
                                + Add tier
                            </button>
                        </div>
                        <p className="mb-2 text-xs text-gray-500">
                            Quantity-break pricing applied automatically at the
                            POS (e.g. Wholesale from 12 units).
                        </p>
                        {form.data.price_tiers.map((t: any, idx: number) => (
                            <div key={idx} className="mb-2 flex gap-2">
                                <input
                                    className={`${inputCls} flex-1`}
                                    placeholder="Tier name (e.g. Wholesale)"
                                    value={t.name}
                                    onChange={(e) =>
                                        form.setData(
                                            'price_tiers',
                                            form.data.price_tiers.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              name: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <input
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    className={`${inputCls} w-28`}
                                    placeholder="Min qty"
                                    value={t.min_quantity}
                                    onChange={(e) =>
                                        form.setData(
                                            'price_tiers',
                                            form.data.price_tiers.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              min_quantity: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    className={`${inputCls} w-28`}
                                    placeholder="Price"
                                    value={t.price_major}
                                    onChange={(e) =>
                                        form.setData(
                                            'price_tiers',
                                            form.data.price_tiers.map(
                                                (x: any, j: number) =>
                                                    j === idx
                                                        ? {
                                                              ...x,
                                                              price_major: (
                                                                  e.target as unknown as {
                                                                      value: string;
                                                                  }
                                                              ).value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                />
                                <button
                                    type="button"
                                    className="shrink-0 text-red-500"
                                    aria-label="Remove price tier"
                                    onClick={() =>
                                        form.setData(
                                            'price_tiers',
                                            form.data.price_tiers.filter(
                                                (_: any, j: number) =>
                                                    j !== idx,
                                            ),
                                        )
                                    }
                                >
                                    ✕
                                </button>
                            </div>
                        ))}
                    </div>
                    <div className="flex gap-4">
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) =>
                                    form.setData('is_active', e.target.checked)
                                }
                            />{' '}
                            Active
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.track_stock}
                                onChange={(e) =>
                                    form.setData(
                                        'track_stock',
                                        e.target.checked,
                                    )
                                }
                            />{' '}
                            Track stock
                        </label>
                    </div>
                    <button className={btnPrimary} disabled={form.processing}>
                        {product ? 'Save changes' : 'Create product'}
                    </button>
                </form>
            </Card>
        </>
    );
}
