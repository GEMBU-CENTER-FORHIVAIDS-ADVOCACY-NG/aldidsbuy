import { Head, Link, router, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    Badge,
    Card,
    ConfirmDialog,
    Modal,
    PageHeader,
    Pagination,
    ProductImage,
    btnSecondary,
    btnSmall,
    csrfToken,
    inputCls,
    money,
    toMinor,
} from '@/components/domain-ui';

const METHODS = ['cash', 'card', 'transfer', 'wallet', 'credit'];

/** Fresh idempotency key per cart (double-submit protection on checkout). */
function newIdempotencyKey(): string {
    return crypto.randomUUID ? crypto.randomUUID() : String(Date.now());
}

/** Highest price tier whose minimum quantity is met, if any. */
function tierPriceFor(product: any, qty: number): number | null {
    const tiers = (product?.price_tiers || []).filter(
        (t: any) => qty >= Number(t.min_quantity),
    );
    if (tiers.length === 0) {
        return null;
    }
    return [...tiers].sort(
        (a: any, b: any) => Number(b.min_quantity) - Number(a.min_quantity),
    )[0].price;
}

/** Map a held sale's snapshot lines back into editable cart lines. */
function cartFromHeldSale(sale: any, taxBps: number): any[] {
    return (sale.sale_items || sale.saleItems || []).map((i: any) => ({
        product: {
            id: i.product_id,
            name: i.product_name,
            selling_price: i.unit_price,
            tax_rate_bps: taxBps,
            track_stock: true,
        },
        variant: i.variant_id
            ? {
                  id: i.variant_id,
                  name: i.variant_name,
                  selling_price: i.unit_price,
              }
            : null,
        quantity: Number(i.quantity),
        discountMajor: '',
    }));
}

export default function Pos({
    products: productPage,
    categories,
    filters,
    customers: initialCustomers,
    heldSales,
    openShift,
    paymentMethods,
    allowCreditOverride,
}: any) {
    const { currentShop, errors } = usePage().props;
    const decimals = currentShop?.currency_decimals ?? 2;
    const [query, setQuery] = useState(filters?.search || '');
    const [categoryId, setCategoryId] = useState(
        filters?.category_id ? String(filters.category_id) : '',
    );
    const suppressSearchRef = useRef(false);

    // Debounced server-side search for the product grid. Pagination and
    // search visits preserve local state (cart, payments, customer).
    useEffect(() => {
        const appliedSearch = filters?.search || '';
        const appliedCategory = filters?.category_id
            ? String(filters.category_id)
            : '';
        if (query === appliedSearch && categoryId === appliedCategory) {
            return;
        }
        if (suppressSearchRef.current) {
            suppressSearchRef.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.get(
                '/pos',
                {
                    ...(query ? { search: query } : {}),
                    ...(categoryId ? { category_id: categoryId } : {}),
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 300);
        return () => clearTimeout(timer);
    }, [query, categoryId, filters?.search, filters?.category_id]);
    // Deep link from a held sale's page (/pos?resume={id}) pre-loads its cart.
    const deepLinkedSale = (() => {
        const resumeId = new URLSearchParams(window.location.search).get(
            'resume',
        );
        return resumeId
            ? (heldSales.find((s: any) => String(s.id) === String(resumeId)) ??
                  null)
            : null;
    })();
    const [cart, setCart] = useState<any[]>(() =>
        deepLinkedSale
            ? cartFromHeldSale(deepLinkedSale, currentShop?.tax_rate_bps ?? 750)
            : [],
    ); // {product, quantity, discountMajor}
    const [customerId, setCustomerId] = useState(
        deepLinkedSale?.customer_id ? String(deepLinkedSale.customer_id) : '',
    );
    const [customers, setCustomers] = useState(initialCustomers);
    const [cartDiscountMajor, setCartDiscountMajor] = useState('');
    const [payments, setPayments] = useState([
        {
            method: 'cash',
            amountMajor: '',
            currency: currentShop?.currency_code || 'NGN',
            rate: '',
        },
    ]);
    const [allowOverride, setAllowOverride] = useState(false);
    const [sendReceipt, setSendReceipt] = useState(false);
    const [resumeSale, setResumeSale] = useState<any>(deepLinkedSale);
    const [confirmAction, setConfirmAction] = useState<any>(null);
    const [quickAddOpen, setQuickAddOpen] = useState(false);
    const [quickAdd, setQuickAdd] = useState({
        name: '',
        phone: '',
        credit_limit_major: '0',
    });
    const [quickAddError, setQuickAddError] = useState('');
    const [processing, setProcessing] = useState(false);
    const idempotencyRef = useRef(newIdempotencyKey());
    const scanRef = useRef<any>(null);

    const customer = customers.find(
        (c: any) => String(c.id) === String(customerId),
    );

    const totals = useMemo(() => {
        const lines = cart.map((line) => {
            const unitPrice =
                line.variant?.selling_price ??
                tierPriceFor(line.product, Number(line.quantity) || 0) ??
                line.product.selling_price;
            const gross = Math.round(
                ((Number(line.quantity) || 0) * 1000 * unitPrice) / 1000,
            );
            const discount = Math.min(
                toMinor(line.discountMajor, decimals),
                gross,
            );
            return { ...line, gross, discount, net: gross - discount };
        });
        const netTotal = lines.reduce((s, l) => s + l.net, 0);
        const cartDiscount = Math.min(
            toMinor(cartDiscountMajor, decimals),
            netTotal,
        );
        let allocated = 0;
        let tax = 0;
        let total = 0;
        lines.forEach((line, idx) => {
            const share =
                cartDiscount > 0 && netTotal > 0
                    ? idx === lines.length - 1
                        ? cartDiscount - allocated
                        : Math.floor((cartDiscount * line.net) / netTotal)
                    : 0;
            allocated += share;
            const net = line.net - share;
            const bps =
                line.product.tax_rate_bps ?? currentShop?.tax_rate_bps ?? 750;
            let lineTax;
            let lineTotal;
            if (currentShop?.tax_inclusive) {
                lineTax =
                    bps > 0
                        ? net - Math.round((net * 10000) / (10000 + bps))
                        : 0;
                lineTotal = net;
            } else {
                lineTax = Math.round((net * bps) / 10000);
                lineTotal = net + lineTax;
            }
            line.allocatedDiscount = share;
            line.tax = lineTax;
            line.lineTotal = lineTotal;
            tax += lineTax;
            total += lineTotal;
        });
        const subtotal = lines.reduce((s, l) => s + l.gross, 0);
        const discountTotal =
            lines.reduce((s, l) => s + l.discount, 0) + cartDiscount;
        return {
            lines,
            subtotal,
            discount: discountTotal,
            tax,
            total: resumeSale ? resumeSale.total : total,
        };
    }, [cart, cartDiscountMajor, resumeSale, currentShop, decimals]);

    const paymentBaseMinor = (p: any) => {
        const amount = toMinor(p.amountMajor, decimals);
        if (!p.currency || p.currency === currentShop?.currency_code || !p.rate)
            return amount;
        const rateMicro = Math.round(parseFloat(p.rate) * 1_000_000);
        return Math.round((amount * rateMicro) / 1_000_000);
    };
    const paidBase = payments.reduce((s, p) => s + paymentBaseMinor(p), 0);
    const change = Math.max(0, paidBase - totals.total);
    const shortBy = Math.max(0, totals.total - paidBase);

    /** Scanner fallback: exact barcode/SKU lookup across the full catalogue. */
    const lookupProducts = async (term: any) => {
        const res = await fetch(
            `/products/search?q=${encodeURIComponent(term)}&limit=5`,
            {
                headers: { Accept: 'application/json' },
            },
        );
        if (res.ok) {
            const json = await res.json();
            return json.data;
        }
        return [];
    };

    const addToCart = (product: any, variant: any = null) => {
        const sameLine = (l: any) =>
            l.product.id === product.id &&
            (l.variant?.id || null) === (variant?.id || null);
        setCart((prev) => {
            const existing = prev.find(sameLine);
            if (existing)
                return prev.map((l) =>
                    sameLine(l)
                        ? { ...l, quantity: Number(l.quantity) + 1 }
                        : l,
                );
            return [
                ...prev,
                { product, variant, quantity: 1, discountMajor: '' },
            ];
        });
        scanRef.current?.focus();
    };

    const [variantProduct, setVariantProduct] = useState<any>(null);

    const handleProductClick = (product: any) => {
        if (product.variants?.length > 0) {
            setVariantProduct(product);
        } else {
            addToCart(product);
        }
    };

    const onScan = async (e: any) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const term = query.trim();
        if (!term) return;
        let match = productPage.data.find(
            (p: any) => p.barcode === term || p.sku === term,
        );
        if (!match) {
            const results = await lookupProducts(term);
            match =
                results.find(
                    (p: any) => p.barcode === term || p.sku === term,
                ) || (results.length === 1 ? results[0] : null);
        }
        if (match) {
            addToCart(match);
            // Clear the scanner input without triggering a grid refetch.
            suppressSearchRef.current = true;
            setQuery('');
        }
    };

    const payloadItems = () =>
        cart.map((l) => ({
            product_id: l.product.id,
            ...(l.variant?.id ? { variant_id: l.variant.id } : {}),
            quantity: Number(l.quantity),
            discount: toMinor(l.discountMajor, decimals),
        }));

    const payloadPayments = () =>
        payments
            .filter((p) => Number(p.amountMajor) > 0)
            .map((p) => ({
                method: p.method,
                amount: toMinor(p.amountMajor, decimals),
                ...(p.currency && p.currency !== currentShop?.currency_code
                    ? {
                          currency: p.currency,
                          exchange_rate_micro: Math.round(
                              parseFloat(String(p.rate || 0)) * 1_000_000,
                          ),
                      }
                    : {}),
            }));

    const checkout = () => {
        if (cart.length === 0 || processing) return;
        setProcessing(true);
        const opts = { onFinish: () => setProcessing(false) };
        if (resumeSale) {
            router.post(
                `/pos/sales/${resumeSale.id}/resume`,
                {
                    payments: payloadPayments(),
                    allow_credit_override: allowOverride && allowCreditOverride,
                },
                opts,
            );
        } else {
            router.post(
                '/pos/sales',
                {
                    customer_id: customerId ? Number(customerId) : null,
                    items: payloadItems(),
                    discount: toMinor(cartDiscountMajor, decimals),
                    payments: payloadPayments(),
                    idempotency_key: idempotencyRef.current,
                    allow_credit_override: allowOverride && allowCreditOverride,
                    send_receipt: sendReceipt,
                    receipt_channel: 'whatsapp',
                },
                opts,
            );
        }
    };

    const hold = () => {
        router.post('/pos/hold', {
            customer_id: customerId ? Number(customerId) : null,
            items: payloadItems(),
            discount: toMinor(cartDiscountMajor, decimals),
        });
    };

    const resumeHeld = (sale: any) => {
        setResumeSale(sale);
        setCustomerId(sale.customer_id || '');
        setCart(cartFromHeldSale(sale, currentShop?.tax_rate_bps ?? 750));
        setCartDiscountMajor('');
        idempotencyRef.current = newIdempotencyKey();
    };

    // Strip the deep-link param once the initial state has consumed it.
    useEffect(() => {
        if (new URLSearchParams(window.location.search).has('resume')) {
            window.history.replaceState({}, '', '/pos');
        }
    }, []);

    const clearCart = () => {
        setCart([]);
        setCartDiscountMajor('');
        setPayments([
            {
                method: 'cash',
                amountMajor: '',
                currency: currentShop?.currency_code || 'NGN',
                rate: '',
            },
        ]);
        setResumeSale(null);
        setAllowOverride(false);
        setSendReceipt(false);
        idempotencyRef.current = newIdempotencyKey();
    };

    const confirmEmptyCart = () =>
        setConfirmAction({
            title: 'Empty cart',
            message:
                'Remove all items from the cart? Discounts and payments will also be cleared. This cannot be undone.',
            confirmLabel: 'Empty cart',
            action: clearCart,
        });

    const quickAddCustomer = async (e: any) => {
        e.preventDefault();
        setQuickAddError('');
        const res = await fetch('/customers', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                name: quickAdd.name,
                phone: quickAdd.phone,
                credit_limit: toMinor(quickAdd.credit_limit_major, decimals),
            }),
        });
        const json = await res.json().catch(() => ({}));
        if (res.status === 201) {
            setCustomers((prev: any) => [...prev, json.data]);
            setCustomerId(json.data.id);
            setQuickAddOpen(false);
            setQuickAdd({ name: '', phone: '', credit_limit_major: '0' });
        } else {
            setQuickAddError(json.message || 'Could not create customer.');
        }
    };

    return (
        <>
            <Head title="Point of Sale" />
            <PageHeader
                title="Point of Sale"
                subtitle="Scan or search products, build the cart, then take payment. Stock & wallet update atomically."
                actions={
                    <>
                        <Link href="/pos/hardware" className={btnSecondary}>
                            Printer settings
                        </Link>
                        <Link href="/shifts" className={btnSecondary}>
                            {openShift
                                ? `Shift open · float ${money(openShift.opening_float, currentShop)}`
                                : 'Open a shift'}
                        </Link>
                    </>
                }
            />

            {Object.keys(errors).length > 0 && (
                <div className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {Object.values(errors)
                        .flat()
                        .map((msg, i) => (
                            <p key={i}>{String(msg)}</p>
                        ))}
                </div>
            )}

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_480px]">
                <div>
                    <Card className="p-4">
                        <label className="block text-sm font-medium text-gray-700">
                            Scan barcode or search{' '}
                            <span className="text-gray-400">
                                (Enter adds an exact barcode/SKU match)
                            </span>
                        </label>
                        <input
                            ref={scanRef}
                            autoFocus
                            className={`${inputCls} mt-1 text-base`}
                            placeholder="Barcode, SKU or product name…"
                            value={query}
                            onChange={(e) =>
                                setQuery(
                                    (e.target as unknown as { value: string })
                                        .value,
                                )
                            }
                            onKeyDown={onScan}
                        />
                    </Card>

                    {heldSales.length > 0 && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            {heldSales.map((s: any) => (
                                <button
                                    key={s.id}
                                    className={`${btnSmall} ${resumeSale?.id === s.id ? 'border-[var(--theme-brass)] bg-[var(--theme-brass-dim)]' : ''}`}
                                    onClick={() => resumeHeld(s)}
                                >
                                    Held {s.invoice_no || `#${s.id}`} ·{' '}
                                    {money(s.total, currentShop)}
                                    {resumeSale?.id === s.id ? ' (loaded)' : ''}
                                </button>
                            ))}
                            {resumeSale && (
                                <button
                                    className={btnSmall}
                                    onClick={() => {
                                        setResumeSale(null);
                                        setCart([]);
                                    }}
                                >
                                    Cancel resume
                                </button>
                            )}
                        </div>
                    )}

                    {categories?.length > 0 && (
                        <div className="mt-4 flex gap-2 overflow-x-auto pb-1">
                            <button
                                type="button"
                                onClick={() => setCategoryId('')}
                                className={`shrink-0 rounded-[3px] border px-3 py-1.5 text-sm transition ${
                                    categoryId === ''
                                        ? 'border-[var(--theme-brass-hover)] bg-[var(--theme-brass)] font-semibold text-white'
                                        : 'border-[var(--theme-border-heavy)] bg-[var(--theme-surface-card)] text-[var(--theme-slate)] hover:border-[var(--theme-brass)]'
                                }`}
                            >
                                All categories
                            </button>
                            {categories.map((c: any) => (
                                <button
                                    key={c.id}
                                    type="button"
                                    onClick={() => setCategoryId(String(c.id))}
                                    className={`shrink-0 rounded-[3px] border px-3 py-1.5 text-sm transition ${
                                        categoryId === String(c.id)
                                            ? 'border-[var(--theme-brass-hover)] bg-[var(--theme-brass)] font-semibold text-white'
                                            : 'border-[var(--theme-border-heavy)] bg-[var(--theme-surface-card)] text-[var(--theme-slate)] hover:border-[var(--theme-brass)]'
                                    }`}
                                >
                                    {c.name}{' '}
                                    <span
                                        className={
                                            categoryId === String(c.id)
                                                ? 'text-white/80'
                                                : 'text-gray-400'
                                        }
                                    >
                                        ({c.products_count})
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-4">
                        {productPage.data.map((p: any) => (
                            <button
                                key={p.id}
                                onClick={() => handleProductClick(p)}
                                className="rounded-xl border border-gray-200 bg-white p-3 text-left shadow-sm hover:border-[var(--theme-brass)] hover:shadow"
                            >
                                <div className="mb-2 aspect-[4/3] overflow-hidden rounded-[3px] border border-[var(--theme-border-mid)]">
                                    <ProductImage
                                        product={p}
                                        className="h-full w-full"
                                    />
                                </div>
                                <p className="line-clamp-2 min-h-10 text-sm font-medium">
                                    {p.name}
                                </p>
                                <p
                                    className="mt-1 truncate text-xs text-gray-400"
                                    title={`${p.sku}${p.barcode ? ` · ${p.barcode}` : ''}`}
                                >
                                    {p.sku} {p.barcode ? `· ${p.barcode}` : ''}
                                </p>
                                <p className="mt-2 font-semibold text-[var(--theme-brass-hover)]">
                                    {money(p.selling_price, currentShop)}
                                </p>
                                <p className="text-xs">
                                    {p.track_stock ? (
                                        p.quantity > 0 ? (
                                            <span className="text-green-700">
                                                {Number(p.quantity)} in stock
                                            </span>
                                        ) : (
                                            <span className="text-red-600">
                                                Out of stock
                                            </span>
                                        )
                                    ) : (
                                        'Not tracked'
                                    )}
                                </p>
                            </button>
                        ))}
                    </div>
                    {productPage.data.length === 0 && (
                        <p className="mt-4 text-sm text-gray-500">
                            No products found.
                        </p>
                    )}
                    {productPage.last_page > 1 && (
                        <Pagination
                            links={productPage.links}
                            meta={productPage}
                            preserveState
                        />
                    )}
                </div>

                <div className="z-10 flex flex-col gap-4 self-start md:sticky md:top-16 md:max-h-[calc(100vh-5.5rem)]">
                    <Card className="flex min-h-0 flex-1 flex-col p-3">
                        <div className="flex shrink-0 items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                Cart{' '}
                                {cart.length > 0 && (
                                    <span className="text-sm font-normal text-gray-500">
                                        ({totals.lines.length} item(s))
                                    </span>
                                )}{' '}
                                {resumeSale && (
                                    <Badge tone="amber">
                                        resuming held sale #{resumeSale.id}
                                    </Badge>
                                )}
                            </h2>
                            {cart.length > 0 && (
                                <button
                                    type="button"
                                    className={`${btnSmall} shrink-0 text-red-600`}
                                    onClick={confirmEmptyCart}
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                    Empty cart
                                </button>
                            )}
                        </div>

                        <div className="mt-2 shrink-0 space-y-2">
                            <div className="flex items-center gap-2">
                                <span className="shrink-0 text-sm font-medium text-gray-700">
                                    Customer
                                </span>
                                <select
                                    className="theme-input min-w-0 flex-1 px-3 py-1.5 text-sm"
                                    value={customerId}
                                    onChange={(e) =>
                                        setCustomerId(
                                            (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        )
                                    }
                                >
                                    <option value="">Walk-in sale</option>
                                    {customers.map((c: any) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} — bal{' '}
                                            {money(c.balance, currentShop)}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="button"
                                    className={`${btnSmall} shrink-0`}
                                    onClick={() =>
                                        setQuickAddOpen(!quickAddOpen)
                                    }
                                >
                                    + Quick-add
                                </button>
                            </div>
                            {customer && (
                                <p className="rounded-[3px] bg-gray-50 px-3 py-1.5 text-xs">
                                    Wallet:{' '}
                                    <strong
                                        className={
                                            customer.balance < 0
                                                ? 'text-red-600'
                                                : 'text-green-700'
                                        }
                                    >
                                        {money(customer.balance, currentShop)}
                                    </strong>
                                    {' · '}Credit available:{' '}
                                    <strong>
                                        {money(
                                            customer.available_credit,
                                            currentShop,
                                        )}
                                    </strong>
                                    {' · '}Limit:{' '}
                                    {money(customer.credit_limit, currentShop)}
                                </p>
                            )}
                            {quickAddOpen && (
                                <form
                                    onSubmit={quickAddCustomer}
                                    className="space-y-2 rounded-[3px] border p-3"
                                >
                                    <input
                                        required
                                        className={inputCls}
                                        placeholder="Name"
                                        value={quickAdd.name}
                                        onChange={(e) =>
                                            setQuickAdd({
                                                ...quickAdd,
                                                name: (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            })
                                        }
                                    />
                                    <input
                                        required
                                        className={inputCls}
                                        placeholder="Phone"
                                        value={quickAdd.phone}
                                        onChange={(e) =>
                                            setQuickAdd({
                                                ...quickAdd,
                                                phone: (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            })
                                        }
                                    />
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        className={inputCls}
                                        placeholder="Credit limit"
                                        value={quickAdd.credit_limit_major}
                                        onChange={(e) =>
                                            setQuickAdd({
                                                ...quickAdd,
                                                credit_limit_major: (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            })
                                        }
                                    />
                                    {quickAddError && (
                                        <p className="text-xs text-red-600">
                                            {quickAddError}
                                        </p>
                                    )}
                                    <button className={btnSmall}>
                                        Create customer
                                    </button>
                                </form>
                            )}
                        </div>

                        <div className="mt-3 min-h-0 flex-1 overflow-y-auto pr-1">
                            <table className="cart-items-table w-full text-left text-sm">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Qty</th>
                                        <th className="w-24">Discount</th>
                                        <th className="w-24 text-right">
                                            Total
                                        </th>
                                        <th className="w-8" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {totals.lines.map((line: any, idx: any) => (
                                        <tr
                                            key={line.product.id}
                                            className="border-b"
                                        >
                                            <td className="min-w-0 py-1.5 pr-2">
                                                <p className="truncate font-medium">
                                                    {line.product.name}
                                                    {line.variant && (
                                                        <span className="font-normal text-gray-400">
                                                            {' '}
                                                            —{' '}
                                                            {line.variant.name}
                                                        </span>
                                                    )}
                                                </p>
                                            </td>
                                            <td className="py-1.5 pr-2">
                                                <input
                                                    type="number"
                                                    step="0.001"
                                                    min="0"
                                                    title="Quantity"
                                                    className="theme-input w-full min-w-28 px-2 py-1 text-sm"
                                                    value={line.quantity}
                                                    onChange={(e) =>
                                                        setCart(
                                                            cart.map((l, j) =>
                                                                j === idx
                                                                    ? {
                                                                          ...l,
                                                                          quantity:
                                                                              (
                                                                                  e.target as unknown as {
                                                                                      value: string;
                                                                                  }
                                                                              )
                                                                                  .value,
                                                                      }
                                                                    : l,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td className="py-1.5 pr-2">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    title="Line discount"
                                                    className="theme-input w-full px-2 py-1 text-sm"
                                                    placeholder="0.00"
                                                    value={line.discountMajor}
                                                    onChange={(e) =>
                                                        setCart(
                                                            cart.map((l, j) =>
                                                                j === idx
                                                                    ? {
                                                                          ...l,
                                                                          discountMajor:
                                                                              (
                                                                                  e.target as unknown as {
                                                                                      value: string;
                                                                                  }
                                                                              )
                                                                                  .value,
                                                                      }
                                                                    : l,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td className="py-1.5 pr-1 text-right font-medium whitespace-nowrap">
                                                {money(
                                                    line.lineTotal,
                                                    currentShop,
                                                )}
                                            </td>
                                            <td className="py-1.5 text-right">
                                                <button
                                                    className="text-red-500"
                                                    aria-label="Remove item"
                                                    onClick={() =>
                                                        setCart(
                                                            cart.filter(
                                                                (_, j) =>
                                                                    j !== idx,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    ✕
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                    {cart.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="py-4 text-center text-sm text-gray-500"
                                            >
                                                Cart is empty — scan or tap a
                                                product.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <dl className="mt-3 grid shrink-0 grid-cols-2 gap-x-4 gap-y-0.5 border-t pt-2 text-xs">
                            <div className="flex justify-between">
                                <dt className="text-gray-500">Subtotal</dt>
                                <dd>{money(totals.subtotal, currentShop)}</dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="text-gray-500">Discount</dt>
                                <dd className="flex items-center gap-2">
                                    −{money(totals.discount, currentShop)}
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        title="Cart-level discount"
                                        className="theme-input w-20 px-2 py-1 text-xs"
                                        placeholder="Cart disc."
                                        value={cartDiscountMajor}
                                        onChange={(e) =>
                                            setCartDiscountMajor(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            )
                                        }
                                    />
                                </dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-gray-500">
                                    Tax (
                                    {currentShop?.tax_inclusive
                                        ? 'included'
                                        : 'added'}
                                    )
                                </dt>
                                <dd>{money(totals.tax, currentShop)}</dd>
                            </div>
                            <div className="flex justify-between text-base font-bold">
                                <dt>Total</dt>
                                <dd>{money(totals.total, currentShop)}</dd>
                            </div>
                            {change > 0 && (
                                <div className="flex justify-between text-green-700">
                                    <dt>Change due</dt>
                                    <dd>{money(change, currentShop)}</dd>
                                </div>
                            )}
                            {shortBy > 0 && cart.length > 0 && (
                                <div className="flex justify-between text-red-600">
                                    <dt>Still to pay</dt>
                                    <dd>{money(shortBy, currentShop)}</dd>
                                </div>
                            )}
                        </dl>
                    </Card>

                    <Card className="shrink-0 p-3">
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-semibold">
                                Payment (split allowed)
                            </h3>
                            <button
                                type="button"
                                className={btnSmall}
                                onClick={() =>
                                    setPayments([
                                        ...payments,
                                        {
                                            method: 'cash',
                                            amountMajor: '',
                                            currency:
                                                currentShop?.currency_code,
                                            rate: '',
                                        },
                                    ])
                                }
                            >
                                + Add payment
                            </button>
                        </div>
                        <div className="mt-2 space-y-2">
                            {payments.map((p: any, idx: any) => (
                                <div
                                    key={idx}
                                    className="rounded-[3px] border p-2"
                                >
                                    <div className="flex gap-2">
                                        <select
                                            className="theme-input w-24 shrink-0 px-2 py-1.5 text-sm capitalize"
                                            value={p.method}
                                            onChange={(e) =>
                                                setPayments(
                                                    payments.map((x, j) =>
                                                        j === idx
                                                            ? {
                                                                  ...x,
                                                                  method: (
                                                                      e.target as unknown as {
                                                                          value: string;
                                                                      }
                                                                  ).value,
                                                              }
                                                            : x,
                                                    ),
                                                )
                                            }
                                        >
                                            {METHODS.filter((m) =>
                                                paymentMethods.includes(m),
                                            ).map((m) => (
                                                <option key={m} value={m}>
                                                    {m}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            className="theme-input w-20 shrink-0 px-1 py-1.5 text-xs"
                                            value={p.currency}
                                            title="Currency"
                                            onChange={(e) =>
                                                setPayments(
                                                    payments.map((x, j) =>
                                                        j === idx
                                                            ? {
                                                                  ...x,
                                                                  currency: (
                                                                      e.target as unknown as {
                                                                          value: string;
                                                                      }
                                                                  ).value,
                                                              }
                                                            : x,
                                                    ),
                                                )
                                            }
                                        >
                                            <option
                                                value={
                                                    currentShop?.currency_code
                                                }
                                            >
                                                {currentShop?.currency_code}
                                            </option>
                                            <option value="USD">USD</option>
                                            <option value="EUR">EUR</option>
                                            <option value="GBP">GBP</option>
                                        </select>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            className={`${inputCls} min-w-0 flex-1`}
                                            placeholder="Amount"
                                            value={p.amountMajor}
                                            onChange={(e) =>
                                                setPayments(
                                                    payments.map((x, j) =>
                                                        j === idx
                                                            ? {
                                                                  ...x,
                                                                  amountMajor: (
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
                                            aria-label="Remove item"
                                            onClick={() =>
                                                setPayments(
                                                    payments.filter(
                                                        (_, j) => j !== idx,
                                                    ),
                                                )
                                            }
                                        >
                                            ✕
                                        </button>
                                    </div>
                                    {p.currency !==
                                        currentShop?.currency_code && (
                                        <div className="mt-2 flex items-center gap-2">
                                            <span className="shrink-0 text-xs text-gray-500">
                                                Rate →{' '}
                                                {currentShop?.currency_code}
                                            </span>
                                            <input
                                                type="number"
                                                step="0.000001"
                                                min="0"
                                                className="theme-input min-w-0 flex-1 px-2 py-1 text-xs"
                                                placeholder="Rate"
                                                value={p.rate}
                                                onChange={(e) =>
                                                    setPayments(
                                                        payments.map((x, j) =>
                                                            j === idx
                                                                ? {
                                                                      ...x,
                                                                      rate: (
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
                                        </div>
                                    )}
                                    {(p.method === 'wallet' ||
                                        p.method === 'credit') &&
                                        !customer && (
                                            <p className="mt-1 text-xs text-red-600">
                                                Select a customer first.
                                            </p>
                                        )}
                                </div>
                            ))}
                        </div>

                        <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1">
                            {allowCreditOverride && (
                                <label className="flex items-center gap-2 text-xs">
                                    <input
                                        type="checkbox"
                                        checked={allowOverride}
                                        onChange={(e) =>
                                            setAllowOverride(e.target.checked)
                                        }
                                    />
                                    Manager override: allow exceeding credit
                                    limit
                                </label>
                            )}
                            <label className="flex items-center gap-2 text-xs">
                                <input
                                    type="checkbox"
                                    checked={sendReceipt}
                                    onChange={(e) =>
                                        setSendReceipt(e.target.checked)
                                    }
                                />
                                Send receipt (WhatsApp/SMS)
                            </label>
                        </div>

                        <div className="mt-3 flex gap-2">
                            <button
                                className="flex-1 rounded-[3px] bg-[var(--theme-brass)] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[var(--theme-brass-hover)] disabled:opacity-50"
                                disabled={
                                    cart.length === 0 ||
                                    shortBy > 0 ||
                                    processing
                                }
                                onClick={checkout}
                            >
                                {processing
                                    ? 'Processing…'
                                    : resumeSale
                                      ? 'Complete held sale'
                                      : 'Complete sale'}
                            </button>
                            {!resumeSale && (
                                <button
                                    className={btnSecondary}
                                    disabled={cart.length === 0}
                                    onClick={hold}
                                >
                                    Hold
                                </button>
                            )}
                        </div>
                    </Card>
                </div>
            </div>

            <Modal
                open={!!variantProduct}
                title={variantProduct?.name || 'Choose variant'}
                onClose={() => setVariantProduct(null)}
            >
                <div className="space-y-2">
                    <button
                        type="button"
                        className="flex w-full items-center justify-between rounded-[3px] border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] px-3 py-2 text-left text-sm hover:border-[var(--theme-brass)]"
                        onClick={() => {
                            addToCart(variantProduct);
                            setVariantProduct(null);
                        }}
                    >
                        <span>Base product</span>
                        <span className="font-semibold">
                            {money(
                                variantProduct?.selling_price || 0,
                                currentShop,
                            )}
                        </span>
                    </button>
                    {(variantProduct?.variants || []).map((v: any) => (
                        <button
                            key={v.id}
                            type="button"
                            className="flex w-full items-center justify-between rounded-[3px] border border-[var(--theme-border-mid)] bg-[var(--theme-surface-card)] px-3 py-2 text-left text-sm hover:border-[var(--theme-brass)]"
                            onClick={() => {
                                addToCart(variantProduct, v);
                                setVariantProduct(null);
                            }}
                        >
                            <span>
                                {v.name}
                                {v.sku && (
                                    <span className="ml-2 text-xs text-gray-400">
                                        {v.sku}
                                    </span>
                                )}
                            </span>
                            <span className="font-semibold">
                                {money(v.selling_price, currentShop)}
                            </span>
                        </button>
                    ))}
                </div>
            </Modal>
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
