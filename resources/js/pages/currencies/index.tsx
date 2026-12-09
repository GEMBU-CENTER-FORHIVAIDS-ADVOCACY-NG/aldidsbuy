import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Card,
    Field,
    PageHeader,
    btnPrimary,
    btnSecondary,
    inputCls,
} from '@/components/domain-ui';

export default function Index({ currencies, rates, baseCurrency }: any) {
    const [cur, setCur] = useState({
        code: '',
        name: '',
        symbol: '',
        decimals: 2,
    });
    const [rate, setRate] = useState({
        from_currency: 'USD',
        to_currency: baseCurrency,
        rate: '',
        effective_date: new Date().toISOString().slice(0, 10),
    });

    return (
        <>
            <Head title="Currencies" />
            <PageHeader
                title="Currencies & exchange rates"
                subtitle={`Base currency for this shop: ${baseCurrency}. All reports are in base currency; the rate used is stored on every foreign transaction.`}
            />
            <div className="grid gap-6 lg:grid-cols-2">
                <div className="space-y-6">
                    <Card className="p-5">
                        <h2 className="font-semibold">Currencies</h2>
                        <ul className="mt-3 divide-y text-sm">
                            {currencies.map((c: any) => (
                                <li
                                    key={c.id}
                                    className="flex justify-between py-2"
                                >
                                    <span>
                                        {c.code} — {c.name}
                                    </span>
                                    <span className="text-gray-500">
                                        {c.symbol} · {c.decimals} dp
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <form
                            className="mt-4 space-y-2 border-t pt-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/currencies', cur, {
                                    onSuccess: () =>
                                        setCur({
                                            code: '',
                                            name: '',
                                            symbol: '',
                                            decimals: 2,
                                        }),
                                });
                            }}
                        >
                            <div className="grid grid-cols-2 gap-2">
                                <input
                                    required
                                    maxLength={3}
                                    className={inputCls}
                                    placeholder="Code (USD)"
                                    value={cur.code}
                                    onChange={(e) =>
                                        setCur({
                                            ...cur,
                                            code: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value.toUpperCase(),
                                        })
                                    }
                                />
                                <input
                                    required
                                    className={inputCls}
                                    placeholder="Symbol ($)"
                                    value={cur.symbol}
                                    onChange={(e) =>
                                        setCur({
                                            ...cur,
                                            symbol: (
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
                                    placeholder="Name"
                                    value={cur.name}
                                    onChange={(e) =>
                                        setCur({
                                            ...cur,
                                            name: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                                <input
                                    type="number"
                                    min="0"
                                    max="3"
                                    className={inputCls}
                                    value={cur.decimals}
                                    onChange={(e) =>
                                        setCur({
                                            ...cur,
                                            decimals: Number(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            ),
                                        })
                                    }
                                />
                            </div>
                            <button className={btnSecondary}>
                                Add currency
                            </button>
                        </form>
                    </Card>
                </div>

                <Card className="h-fit p-5">
                    <h2 className="font-semibold">Exchange rates</h2>
                    <ul className="mt-3 divide-y text-sm">
                        {rates.map((r: any) => (
                            <li
                                key={r.id}
                                className="flex justify-between py-2"
                            >
                                <span>
                                    {r.from_currency} → {r.to_currency}
                                </span>
                                <span className="text-gray-500">
                                    {(r.rate_micro / 1_000_000).toLocaleString(
                                        undefined,
                                        { maximumFractionDigits: 6 },
                                    )}{' '}
                                    · {r.effective_date} · {r.source}
                                </span>
                            </li>
                        ))}
                        {rates.length === 0 && (
                            <li className="py-2 text-gray-500">
                                No rates yet. Foreign-currency payments need a
                                rate (or enter one at the POS).
                            </li>
                        )}
                    </ul>
                    <form
                        className="mt-4 space-y-2 border-t pt-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/currencies/rates', rate, {
                                onSuccess: () => setRate({ ...rate, rate: '' }),
                            });
                        }}
                    >
                        <div className="grid grid-cols-2 gap-2">
                            <Field label="From">
                                <input
                                    required
                                    maxLength={3}
                                    className={inputCls}
                                    value={rate.from_currency}
                                    onChange={(e) =>
                                        setRate({
                                            ...rate,
                                            from_currency: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value.toUpperCase(),
                                        })
                                    }
                                />
                            </Field>
                            <Field label="To">
                                <input
                                    required
                                    maxLength={3}
                                    className={inputCls}
                                    value={rate.to_currency}
                                    onChange={(e) =>
                                        setRate({
                                            ...rate,
                                            to_currency: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value.toUpperCase(),
                                        })
                                    }
                                />
                            </Field>
                            <Field label="Rate (1 from = rate to)">
                                <input
                                    required
                                    type="number"
                                    step="0.000001"
                                    min="0"
                                    className={inputCls}
                                    value={rate.rate}
                                    onChange={(e) =>
                                        setRate({
                                            ...rate,
                                            rate: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                            </Field>
                            <Field label="Effective">
                                <input
                                    required
                                    type="date"
                                    className={inputCls}
                                    value={rate.effective_date}
                                    onChange={(e) =>
                                        setRate({
                                            ...rate,
                                            effective_date: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                            </Field>
                        </div>
                        <button className={btnPrimary}>Save rate</button>
                    </form>
                    <p className="mt-3 text-xs text-gray-500">
                        Scheduled API updates: set EXCHANGE_RATE_API_URL and run
                        shop:update-exchange-rates (scheduled daily).
                    </p>
                </Card>
            </div>
        </>
    );
}
