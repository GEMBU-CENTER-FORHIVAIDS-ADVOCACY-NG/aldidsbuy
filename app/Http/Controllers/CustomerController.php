<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Customer;
use App\Models\Wallet;
use App\Services\DebtAgingService;
use App\Services\MessageService;
use App\Services\WalletService;
use App\Support\Audit;
use App\Support\Money;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    use ShopAccess;

    public function __construct(private WalletService $wallets, private DebtAgingService $aging, private MessageService $messages) {}

    public function index(Request $request): Response
    {
        $shopId = $this->shop($request)->id;
        $baseQuery = Customer::query()->where('shop_id', $shopId)
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->input('search').'%')
                ->orWhere('phone', 'like', '%'.$request->input('search').'%')))
            ->when($request->boolean('debtors'), fn ($q) => $q->whereHas('wallet', fn ($w) => $w->where('balance', '<', 0)));

        $filteredCustomerIds = (clone $baseQuery)->pluck('customers.id');
        $walletTotals = Wallet::withoutGlobalScope('shop')
            ->where('shop_id', $shopId)
            ->whereIn('customer_id', $filteredCustomerIds)
            ->selectRaw('coalesce(sum(balance), 0) as balance_total,
                coalesce(sum(case when balance < 0 then abs(balance) else 0 end), 0) as debt_total,
                coalesce(sum(case when balance > 0 then balance else 0 end), 0) as prepaid_total')
            ->first();
        $t = (object) [
            'customer_count' => $filteredCustomerIds->count(),
            'credit_limit_total' => Customer::withoutGlobalScope('shop')->whereIn('id', $filteredCustomerIds)->sum('credit_limit'),
            'balance_total' => $walletTotals->balance_total,
            'debt_total' => $walletTotals->debt_total,
            'prepaid_total' => $walletTotals->prepaid_total,
        ];

        $customers = (clone $baseQuery)->with('wallet')
            ->orderBy('name')->paginate($request->integer('per_page', 20))->withQueryString()
            ->through(fn ($c) => array_merge($c->toArray(), [
                'balance' => (int) ($c->wallet?->balance ?? 0),
            ]));

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'totals' => [
                'count' => (int) $t->customer_count,
                'credit_limit' => (int) $t->credit_limit_total,
                'balance' => (int) $t->balance_total,
                'debt' => (int) $t->debt_total,
                'prepaid' => (int) $t->prepaid_total,
            ],
            'filters' => $request->only(['search', 'debtors']),
            'canManage' => $this->can($request, 'customers.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->can($request, 'customers.create') || $this->can($request, 'customers.manage'), 403);
        $shopId = $this->shop($request)->id;
        $data = $this->validateCustomer($request, $shopId);
        $customer = Customer::withoutGlobalScope('shop')->create($data + ['shop_id' => $shopId]);
        $wallet = $this->wallets->walletFor($shopId, $customer);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => array_merge($customer->toArray(), [
                    'balance' => (int) $wallet->balance,
                    'available_credit' => (int) $wallet->balance + (int) $customer->credit_limit,
                ]),
            ], 201);
        }

        return redirect()->route('customers.index')->with('success', 'Customer created.');
    }

    public function show(Request $request, Customer $customer): Response
    {
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        $wallet = $this->wallets->walletFor($customer->shop_id, $customer);
        $query = $wallet->walletTransactions()->withoutGlobalScope('shop')->latest();
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }

        $t = (clone $query)->reorder()
            ->selectRaw('count(*) as tx_count,
                coalesce(sum(case when amount > 0 then amount else 0 end), 0) as credits,
                coalesce(abs(sum(case when amount < 0 then amount else 0 end)), 0) as debits,
                coalesce(sum(amount), 0) as net')
            ->first();

        return Inertia::render('customers/show', [
            'customer' => array_merge($customer->toArray(), ['balance' => (int) $wallet->balance]),
            'transactions' => $query->paginate(25)->withQueryString(),
            'txTotals' => [
                'count' => (int) $t->tx_count,
                'credits' => (int) $t->credits,
                'debits' => (int) $t->debits,
                'net' => (int) $t->net,
            ],
            'aging' => $this->aging->bucketsForWallet($wallet),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $this->ensureShopPermission($request, 'customers.manage');
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        $data = $this->validateCustomer($request, $customer->shop_id, $customer);
        $customer->update($data);

        return redirect()->route('customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        $this->ensureShopPermission($request, 'customers.manage');
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        $customer->delete(); // soft delete

        return redirect()->route('customers.index')->with('success', 'Customer deleted.');
    }

    public function topUp(Request $request, Customer $customer): RedirectResponse
    {
        $this->ensureShopPermission($request, 'wallet.topup');
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'], // minor units
            'method' => ['required', 'string', 'in:cash,card,transfer,pos'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $tx = $this->wallets->topUp($customer->shop_id, $customer, $data['amount'], $data['method'], null, $this->user($request), $data['note'] ?? null);
        $this->maybeNotify($customer, 'top_up', $tx);

        return back()->with('success', 'Wallet topped up.');
    }

    public function repay(Request $request, Customer $customer): RedirectResponse
    {
        $this->ensureShopPermission($request, 'wallet.repay');
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', 'in:cash,card,transfer,pos'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $tx = $this->wallets->repay($customer->shop_id, $customer, $data['amount'], $data['method'], null, $this->user($request), $data['note'] ?? null);
        $this->maybeNotify($customer, 'repayment', $tx);

        return back()->with('success', 'Repayment recorded.');
    }

    public function adjust(Request $request, Customer $customer): RedirectResponse
    {
        $this->ensureShopPermission($request, 'wallet.adjust');
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'not_in:0'], // signed minor units
            'note' => ['required', 'string', 'max:500'],
        ]);
        try {
            $this->wallets->apply($customer->shop_id, $customer, $data['amount'], 'adjustment', null, null, $this->user($request), $data['note']);
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }
        Audit::log('wallet.adjusted', $customer, $this->user($request), $this->shop($request), ['amount' => $data['amount'], 'note' => $data['note']]);

        return back()->with('success', 'Wallet adjusted.');
    }

    public function debtors(Request $request): Response
    {
        $shopId = $this->shop($request)->id;
        $wallets = Wallet::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('balance', '<', 0)
            ->with('customer')->orderBy('balance')->get();

        $rows = $wallets->map(function ($w) {
            $buckets = $this->aging->bucketsForWallet($w);

            return [
                'customer_id' => $w->customer_id, 'name' => $w->customer?->name, 'phone' => $w->customer?->phone,
                'balance' => (int) $w->balance, 'credit_limit' => (int) ($w->customer?->credit_limit ?? 0),
                'aging' => $buckets,
            ];
        });

        return Inertia::render('customers/debtors', [
            'debtors' => $rows,
            'totals' => [
                '0-30' => (int) $rows->sum(fn ($r) => $r['aging']['0-30']),
                '31-60' => (int) $rows->sum(fn ($r) => $r['aging']['31-60']),
                '61-90' => (int) $rows->sum(fn ($r) => $r['aging']['61-90']),
                '90+' => (int) $rows->sum(fn ($r) => $r['aging']['90+']),
                'total' => (int) $rows->sum(fn ($r) => abs($r['balance'])),
            ],
        ]);
    }

    public function sendReminder(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->shop_id === $this->shop($request)->id, 404);
        abort_unless($this->can($request, 'messages.send'), 403);
        $data = $request->validate(['channel' => ['nullable', 'string', 'in:sms,whatsapp']]);
        $log = $this->messages->sendDebtReminder($customer, $data['channel'] ?? 'sms');

        return back()->with('success', $log->status === 'sent' ? 'Reminder sent.' : "Reminder not sent: {$log->error}");
    }

    private function validateCustomer(Request $request, int $shopId, ?Customer $customer = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32',
                Rule::unique('customers', 'phone')->where('shop_id', $shopId)->ignore($customer?->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'credit_limit' => ['required', 'integer', 'min:0'],
            'credit_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'sms_opt_in' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function maybeNotify(Customer $customer, string $event, $tx): void
    {
        // Best-effort confirmation; never block the financial operation on messaging.
        try {
            $channel = $customer->whatsapp_opt_in ? 'whatsapp' : 'sms';
            $customer->loadMissing('wallet');
            $this->messages->send($customer->shop_id, $customer, $channel, $event, [
                'amount' => Money::format((int) $tx->amount),
            ]);
        } catch (\Throwable) {
            // logged via message_logs when possible; ignore otherwise
        }
    }
}
