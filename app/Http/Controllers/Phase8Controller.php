<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\MessageLog;
use App\Models\NotificationTemplate;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\MessageService;
use App\Services\MessagingReadiness;
use App\Services\PayableService;
use App\Services\ProviderBalanceService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class Phase8Controller extends Controller
{
    use ShopAccess;

    public function __construct(private PayableService $payables, private MessageService $messages) {}

    // ----- 8.1 Payables -----
    public function payables(Request $request): Response
    {
        abort_unless($this->can($request, 'payables.manage') || $this->can($request, 'reports.view'), 403);
        $shopId = $this->shop($request)->id;
        $this->payables->refreshOverdue($shopId);

        $billTotals = SupplierBill::query()->where('shop_id', $shopId)
            ->selectRaw('count(*) as bill_count, coalesce(sum(total), 0) as billed, coalesce(sum(paid_amount), 0) as paid, coalesce(sum(due_amount), 0) as due')
            ->first();

        return Inertia::render('payables/index', [
            'totals' => [
                'bills' => (int) $billTotals->bill_count,
                'billed' => (int) $billTotals->billed,
                'paid' => (int) $billTotals->paid,
                'due' => (int) $billTotals->due,
                'payments_total' => (int) SupplierPayment::query()->where('shop_id', $shopId)->sum('amount'),
            ],
            'bills' => SupplierBill::query()->with('supplier')->where('shop_id', $shopId)
                ->orderByRaw('due_amount > 0 desc')->orderBy('due_date')->paginate(20)->withQueryString(),
            'suppliers' => Supplier::query()->withSum('bills as outstanding', 'due_amount')
                ->where('shop_id', $shopId)->orderBy('name')->get(),
            'payments' => SupplierPayment::query()->with('supplier')->where('shop_id', $shopId)->latest('paid_at')->limit(20)->get(),
        ]);
    }

    public function recordSupplierPayment(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'payables.manage');
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', 'in:cash,card,transfer'],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
            'currency' => ['nullable', 'string', 'size:3'],
            'exchange_rate_micro' => ['nullable', 'integer', 'min:1'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.bill_id' => ['required_with:allocations', 'exists:supplier_bills,id'],
            'allocations.*.amount' => ['required_with:allocations', 'integer', 'min:1'],
        ]);
        $allocations = $data['allocations'] ?? [];
        $baseAmount = $data['amount'];
        if (($data['currency'] ?? null) && $data['currency'] !== $this->shop($request)->currency_code && ! empty($data['exchange_rate_micro'])) {
            $baseAmount = Money::divRound($data['amount'] * (int) $data['exchange_rate_micro'], 1_000_000);
        }
        $this->payables->recordPayment(
            $this->shop($request)->id, (int) $data['supplier_id'], $data['amount'], $this->user($request), $allocations,
            $data['method'], $data['reference'] ?? null, $data['note'] ?? null,
            ['currency' => $data['currency'] ?? $this->shop($request)->currency_code,
                'exchange_rate_micro' => $data['exchange_rate_micro'] ?? null, 'base_amount' => $baseAmount],
        );

        return back()->with('success', 'Supplier payment recorded.');
    }

    public function supplierStatement(Request $request, Supplier $supplier): Response
    {
        abort_unless($supplier->shop_id === $this->shop($request)->id, 404);
        $supplier->load(['bills', 'payments', 'purchaseOrders']);

        return Inertia::render('payables/supplier-statement', ['supplier' => $supplier]);
    }

    public function creditNote(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'payables.manage');
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->payables->applyCreditNote($this->shop($request)->id, (int) $data['supplier_id'], $data['amount'], $this->user($request), null, $data['note'] ?? null);

        return back()->with('success', 'Credit note applied.');
    }

    // ----- 8.3 Barcode labels -----
    public function labels(Request $request): Response
    {
        abort_unless($this->can($request, 'labels.print'), 403);
        $shopId = $this->shop($request)->id;

        // Bulk print from a goods receipt: ?items={productId}:{qty},{id}:{qty}
        $initialSelection = [];
        if ($request->filled('items')) {
            $quantities = [];
            foreach (explode(',', (string) $request->input('items')) as $pair) {
                [$id, $qty] = array_pad(explode(':', $pair, 2), 2, '0');
                if ((int) $id > 0 && (int) $qty > 0) {
                    $quantities[(int) $id] = ($quantities[(int) $id] ?? 0) + (int) $qty;
                }
            }
            $initialSelection = Product::query()->where('shop_id', $shopId)
                ->whereIn('id', array_keys($quantities))
                ->get(['id', 'name', 'sku', 'barcode', 'selling_price'])
                ->map(fn ($p) => ['product' => $p, 'qty' => $quantities[$p->id]])
                ->values()->all();
        }

        return Inertia::render('labels/index', [
            'products' => Product::query()->where('shop_id', $shopId)->where('is_active', true)
                ->when($request->filled('search'), fn ($q) => $q->search($request->input('search')))
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
            'filters' => $request->only(['search']),
            'initialSelection' => $initialSelection,
        ]);
    }

    // ----- 8.2 Messages -----
    public function messages(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('messages/index', [
            'templates' => NotificationTemplate::query()->where('shop_id', $shopId)->get(),
            'logs' => MessageLog::query()->with('customer')->where('shop_id', $shopId)
                ->latest()->paginate(25)->withQueryString(),
            'provider' => config('shop.messaging.provider'),
            'providerBalance' => app(ProviderBalanceService::class)->balance(),
            'readiness' => app(MessagingReadiness::class)->checks(),
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        abort_unless($this->can($request, 'messages.send'), 403);
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'channel' => ['required', 'string', 'in:sms,whatsapp'],
            'event' => ['required', 'string', 'max:32'],
            'body' => ['required', 'string', 'max:1000'],
        ]);
        NotificationTemplate::withoutGlobalScope('shop')->updateOrCreate(
            ['shop_id' => $shopId, 'channel' => $data['channel'], 'event' => $data['event']],
            ['body' => $data['body'], 'is_active' => true],
        );

        return back()->with('success', 'Template saved.');
    }

    /** Polled by React on the Messages page (latest logs for this shop). */
    public function messagesStatus(Request $request): JsonResponse
    {
        abort_unless($this->can($request, 'messages.send') || $this->can($request, 'reports.view'), 403);
        $shopId = $this->shop($request)->id;

        return response()->json([
            'logs' => MessageLog::query()->with('customer:id,name')->where('shop_id', $shopId)
                ->latest()->limit(25)->get()->map(fn ($l) => [
                    'id' => $l->id, 'customer_id' => $l->customer_id, 'to' => $l->to,
                    'channel' => $l->channel, 'status' => $l->status, 'error' => $l->error,
                    'attempts' => (int) $l->attempts, 'provider_id' => $l->provider_id,
                    'body' => $l->body, 'customer' => $l->customer,
                    'reference_type' => $l->reference_type, 'reference_id' => $l->reference_id,
                    'created_at' => $l->created_at?->toIso8601String(),
                    'sent_at' => $l->sent_at?->toIso8601String(),
                    'updated_at' => $l->updated_at?->toIso8601String(),
                ]),
            'checked_at' => now()->toIso8601String(),
        ]);
    }

    public function retryMessage(Request $request, MessageLog $log): RedirectResponse
    {
        abort_unless($log->shop_id === $this->shop($request)->id, 404);
        abort_unless($this->can($request, 'messages.send'), 403);
        $customer = $log->customer_id
            ? Customer::withoutGlobalScope('shop')->with('wallet')->where('shop_id', $log->shop_id)->find($log->customer_id)
            : null;

        if ($customer && $log->status === 'failed' && $this->messages->phoneLooksValid($log->to)) {
            $this->messages->queueSend((int) $log->shop_id, $customer, $log->channel, 'retry', [], $log->body, $log->reference_type, $log->reference_id !== null ? (int) $log->reference_id : null);

            return back()->with('success', 'Retry queued — watch its status update live.');
        }

        return back()->with('success', 'Message cannot be retried (opt-out or invalid phone).');
    }

    public function sendBulkReminders(Request $request): RedirectResponse
    {
        abort_unless($this->can($request, 'messages.send'), 403);
        $data = $request->validate([
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['integer', 'exists:customers,id'],
            'channel' => ['nullable', 'string', 'in:sms,whatsapp'],
        ]);
        $shopId = $this->shop($request)->id;
        $queued = 0;
        $logIds = [];
        foreach (Customer::withoutGlobalScope('shop')->where('shop_id', $shopId)->whereIn('id', $data['customer_ids'])->get() as $customer) {
            $logIds[] = $this->messages->queueDebtReminder($customer, $data['channel'] ?? 'sms')->id;
            $queued++;
        }

        return back()->with('success', "{$queued} reminder(s) queued.")->with('message_log_ids', $logIds);
    }

    // ----- 8.4 Currencies -----
    public function currencies(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('currencies/index', [
            'currencies' => Currency::query()->orderBy('code')->get(),
            'rates' => ExchangeRate::query()->where('shop_id', $shopId)->latest('effective_date')->limit(50)->get(),
            'baseCurrency' => $this->shop($request)->currency_code,
        ]);
    }

    public function storeCurrency(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'currencies.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'size:3', 'uppercase', Rule::unique('currencies', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['required', 'string', 'max:8'],
            'decimals' => ['nullable', 'integer', 'min:0', 'max:3'],
        ]);
        Currency::create($data + ['decimals' => $data['decimals'] ?? 2]);

        return back()->with('success', 'Currency added.');
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'currencies.manage');
        $data = $request->validate([
            'from_currency' => ['required', 'string', 'size:3'],
            'to_currency' => ['required', 'string', 'size:3'],
            'rate' => ['required', 'string'], // decimal string, e.g. "1550.25"
            'effective_date' => ['required', 'date'],
            'source' => ['nullable', 'string', 'in:manual,api'],
        ]);
        $rateMicro = (int) round(((float) $data['rate']) * 1_000_000);
        ExchangeRate::query()->create([
            'shop_id' => $this->shop($request)->id,
            'from_currency' => strtoupper($data['from_currency']), 'to_currency' => strtoupper($data['to_currency']),
            'rate_micro' => $rateMicro, 'effective_date' => $data['effective_date'], 'source' => $data['source'] ?? 'manual',
        ]);

        return back()->with('success', 'Exchange rate saved.');
    }

    // ----- Audit -----
    public function audit(Request $request): Response
    {
        $shopId = $this->shop($request)->id;
        $all = Activity::query()->with(['causer', 'subject'])->latest()->limit(500)->get()
            ->filter(fn ($a) => (int) ($a->properties['shop_id'] ?? 0) === $shopId)
            ->values();
        $page = $request->integer('page', 1);
        $perPage = 25;
        $slice = $all->slice(($page - 1) * $perPage, $perPage)->values();

        return Inertia::render('audit/index', [
            'activities' => [
                'data' => $slice->map(fn ($a) => [
                    'id' => $a->id, 'description' => $a->description, 'created_at' => $a->created_at,
                    'causer' => $a->causer?->name, 'subject_type' => $a->subject_type, 'subject_id' => $a->subject_id,
                    'properties' => $a->properties,
                ]),
                'current_page' => $page, 'per_page' => $perPage, 'total' => $all->count(),
                'last_page' => max(1, (int) ceil($all->count() / $perPage)),
            ],
        ]);
    }
}
