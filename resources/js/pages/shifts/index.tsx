import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Badge,
    Card,
    Field,
    PageHeader,
    Pagination,
    btnPrimary,
    btnSecondary,
    inputCls,
    money,
    statusTone,
    toMinor,
    TotalsFooter,
} from '@/components/domain-ui';

export default function Index({ shifts, totals, openShift }: any) {
    const { currentShop } = usePage().props;
    const decimals = currentShop?.currency_decimals ?? 2;
    const [floatMajor, setFloatMajor] = useState('0');
    const [closeAmounts, setCloseAmounts] = useState<any>({});
    const [expense, setExpense] = useState({
        title: '',
        amountMajor: '',
        notes: '',
    });

    return (
        <>
            <Head title="Shifts" />
            <PageHeader
                title="Cash shifts"
                subtitle="Open a shift with a float, record expenses, then close against the counted cash."
            />
            <div className="grid gap-6 lg:grid-cols-3">
                <div className="space-y-4">
                    <Card className="p-5">
                        <h2 className="font-semibold">Your shift</h2>
                        {openShift ? (
                            <div className="mt-2 text-sm">
                                <p>
                                    Opened{' '}
                                    {new Date(
                                        openShift.opened_at,
                                    ).toLocaleString()}{' '}
                                    · Float{' '}
                                    {money(
                                        openShift.opening_float,
                                        currentShop,
                                    )}
                                </p>
                                <form
                                    className="mt-3 space-y-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post(
                                            `/shifts/${openShift.id}/close`,
                                            {
                                                closing_counted: toMinor(
                                                    closeAmounts[openShift.id],
                                                    decimals,
                                                ),
                                            },
                                        );
                                    }}
                                >
                                    <Field
                                        label={`Counted cash (${currentShop?.currency_symbol || ''})`}
                                    >
                                        <input
                                            required
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            className={inputCls}
                                            value={
                                                closeAmounts[openShift.id] || ''
                                            }
                                            onChange={(e) =>
                                                setCloseAmounts({
                                                    ...closeAmounts,
                                                    [openShift.id]: (
                                                        e.target as unknown as {
                                                            value: string;
                                                        }
                                                    ).value,
                                                })
                                            }
                                        />
                                    </Field>
                                    <button className={btnPrimary}>
                                        Close shift
                                    </button>
                                </form>
                            </div>
                        ) : (
                            <form
                                className="mt-2 space-y-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post('/shifts/open', {
                                        opening_float: toMinor(
                                            floatMajor,
                                            decimals,
                                        ),
                                    });
                                }}
                            >
                                <Field
                                    label={`Opening float (${currentShop?.currency_symbol || ''})`}
                                >
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        className={inputCls}
                                        value={floatMajor}
                                        onChange={(e) =>
                                            setFloatMajor(
                                                (
                                                    e.target as unknown as {
                                                        value: string;
                                                    }
                                                ).value,
                                            )
                                        }
                                    />
                                </Field>
                                <button className={btnPrimary}>
                                    Open shift
                                </button>
                            </form>
                        )}
                    </Card>

                    <Card className="p-5">
                        <h2 className="font-semibold">Record expense</h2>
                        <form
                            className="mt-3 space-y-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(
                                    '/shifts/expenses',
                                    {
                                        title: expense.title,
                                        amount: toMinor(
                                            expense.amountMajor,
                                            decimals,
                                        ),
                                        method: 'cash',
                                        notes: expense.notes,
                                    },
                                    {
                                        onSuccess: () =>
                                            setExpense({
                                                title: '',
                                                amountMajor: '',
                                                notes: '',
                                            }),
                                    },
                                );
                            }}
                        >
                            <Field label="Title">
                                <input
                                    required
                                    className={inputCls}
                                    value={expense.title}
                                    onChange={(e) =>
                                        setExpense({
                                            ...expense,
                                            title: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                            </Field>
                            <Field label="Amount">
                                <input
                                    required
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    className={inputCls}
                                    value={expense.amountMajor}
                                    onChange={(e) =>
                                        setExpense({
                                            ...expense,
                                            amountMajor: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                            </Field>
                            <Field label="Notes">
                                <input
                                    className={inputCls}
                                    value={expense.notes}
                                    onChange={(e) =>
                                        setExpense({
                                            ...expense,
                                            notes: (
                                                e.target as unknown as {
                                                    value: string;
                                                }
                                            ).value,
                                        })
                                    }
                                />
                            </Field>
                            <button className={btnSecondary}>
                                Record expense
                            </button>
                        </form>
                    </Card>
                </div>

                <Card className="overflow-x-auto lg:col-span-2">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-gray-500">
                            <tr>
                                <th className="px-4 py-3">Cashier</th>
                                <th className="px-4 py-3">Opened</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Float</th>
                                <th className="px-4 py-3 text-right">
                                    Expected
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Counted
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Variance
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shifts.data.map((s: any) => (
                                <tr
                                    key={s.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-4 py-3">
                                        {s.cashier?.name}
                                    </td>
                                    <td className="px-4 py-3 text-gray-600">
                                        {new Date(s.opened_at).toLocaleString()}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge tone={statusTone(s.status)}>
                                            {s.status}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {money(s.opening_float, currentShop)}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {s.expected_cash !== null
                                            ? money(
                                                  s.expected_cash,
                                                  currentShop,
                                              )
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {s.closing_counted !== null
                                            ? money(
                                                  s.closing_counted,
                                                  currentShop,
                                              )
                                            : '—'}
                                    </td>
                                    <td
                                        className={`px-4 py-3 text-right font-medium ${s.variance === null ? '' : s.variance < 0 ? 'text-red-600' : s.variance > 0 ? 'text-amber-600' : 'text-green-700'}`}
                                    >
                                        {s.variance !== null &&
                                        s.variance !== undefined
                                            ? money(s.variance, currentShop)
                                            : '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>

                        <TotalsFooter>
                            <td className="px-4 py-3" colSpan={3}>
                                Grand total — {totals.closed_count} closed
                                shift(s)
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.float, currentShop)}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.expected, currentShop)}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.counted, currentShop)}
                            </td>
                            <td className="px-4 py-3 text-right">
                                {money(totals.variance, currentShop)}
                            </td>
                        </TotalsFooter>
                    </table>
                    <div className="p-4">
                        <Pagination links={shifts.links} meta={shifts} />
                    </div>
                </Card>
            </div>
        </>
    );
}
