<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\MessageLog;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Services\MessageService;
use App\Services\SaleService;
use App\Support\Audit;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    use ShopAccess;

    public function __construct(private SaleService $sales, private MessageService $messages) {}

    public function index(Request $request): Response
    {
        $shop = $this->shop($request);
        abort_unless($this->can($request, 'sales.create'), 403);

        // Paginated product grid (search filters server-side; cart state is
        // preserved client-side across page changes via Inertia preserveState).
        $products = Product::query()->with(['stockLevel', 'unit', 'variants', 'priceTiers'])->where('shop_id', $shop->id)
            ->where('is_active', true)
            ->when($request->filled('search'), fn ($q) => $q->search($request->input('search')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString()
            ->through(fn ($p) => $this->productPayload($p));

        return Inertia::render('pos/index', [
            'products' => $products,
            'categories' => Category::query()->where('shop_id', $shop->id)
                ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['search', 'category_id']),
            'customers' => Customer::query()->with('wallet')->where('shop_id', $shop->id)->where('is_active', true)
                ->orderBy('name')->limit(200)->get()->map(fn ($c) => [
                    'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone,
                    'credit_limit' => (int) $c->credit_limit,
                    'balance' => (int) ($c->wallet?->balance ?? 0),
                    'available_credit' => (int) ($c->wallet?->balance ?? 0) + (int) $c->credit_limit,
                ]),
            'heldSales' => Sale::query()->with(['saleItems', 'customer'])->where('shop_id', $shop->id)
                ->where('status', 'held')->latest()->get(),
            'openShift' => Shift::query()->where('shop_id', $shop->id)->where('status', 'open')
                ->where('cashier_id', $this->user($request)->id)->latest()->first(),
            'paymentMethods' => $shop->enabledPaymentMethods(),
            'allowCreditOverride' => $this->can($request, 'sales.void'), // managers/owners may override credit limits
            'lastSaleId' => session('sale_id'),
        ]);
    }

    public function hardware(Request $request): Response
    {
        abort_unless($this->can($request, 'sales.create') || $this->can($request, 'shop.settings'), 403);

        return Inertia::render('pos/hardware');
    }

    /** Record a manual cash-drawer opening ("no sale") in the audit trail. */
    public function drawerOpened(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.create');
        $shop = $this->shop($request);
        Audit::log('drawer.opened', $shop, $this->user($request), $shop, ['source' => 'pos-hardware-page']);

        return back()->with('success', 'Drawer opening logged to the audit trail.');
    }

    public function checkout(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.create');
        $data = $this->validateSalePayload($request);
        $shop = $this->shop($request);

        try {
            $result = $this->sales->create($shop->id, $data + [
                'shift_id' => $this->openShiftId($request),
                'allow_credit_override' => $request->boolean('allow_credit_override') && $this->can($request, 'sales.void'),
            ], $this->user($request));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (DomainException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        $sale = $result['sale'];
        $receiptLog = null;
        if ($request->boolean('send_receipt') && $sale->customer_id) {
            $receiptLog = $this->messages->queueReceipt($sale, $request->input('receipt_channel', 'whatsapp'));
        }

        return redirect()->route('sales.show', $sale)
            ->with('sale_id', $sale->id)
            ->with('receipt_log_id', $receiptLog?->id)
            ->with('success', "Sale {$sale->invoice_no} completed. Change due: {$result['change']}");
    }

    public function hold(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.create');
        $data = $this->validateSalePayload($request, held: true);
        $shop = $this->shop($request);
        try {
            $this->sales->create($shop->id, $data + ['status' => 'held'], $this->user($request));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (DomainException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        return redirect()->route('pos.index')->with('success', 'Sale held.');
    }

    public function resume(Request $request, Sale $sale): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.create');
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'payments' => ['required', 'array'],
            'payments.*.method' => ['required', 'string'],
            'payments.*.amount' => ['required', 'integer', 'min:1'],
            'allow_credit_override' => ['sometimes', 'boolean'],
        ]);
        try {
            $this->sales->completeHeld($sale, $data['payments'], $this->user($request),
                $request->boolean('allow_credit_override') && $this->can($request, 'sales.void'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (DomainException $e) {
            return back()->withErrors(['sale' => $e->getMessage()]);
        }

        return redirect()->route('pos.index')->with('success', 'Held sale completed.');
    }

    public function discardHeld(Request $request, Sale $sale): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.create');
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        if ($sale->status === 'held') {
            $this->sales->void($sale, $this->user($request), 'Discarded held cart');
        }

        return back()->with('success', 'Held sale discarded.');
    }

    // ----- Sales history -----
    public function salesIndex(Request $request): Response
    {
        abort_unless($this->can($request, 'sales.view') || $this->can($request, 'sales.create'), 403);
        $shopId = $this->shop($request)->id;
        $sales = Sale::query()->with(['customer', 'cashier', 'salePayments'])
            ->where('shop_id', $shopId)
            ->when($request->filled('search'), fn ($q) => $q->where('invoice_no', 'like', '%'.$request->input('search').'%'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->filled('cashier_id'), fn ($q) => $q->where('cashier_id', $request->integer('cashier_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('sold_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('sold_at', '<=', $request->input('to')));

        $t = (clone $sales)->reorder()
            ->selectRaw('count(*) as sale_count, coalesce(sum(total), 0) as total_amount, coalesce(sum(paid_amount), 0) as paid_amount, coalesce(sum(due_amount), 0) as due_amount, coalesce(sum(discount), 0) as discount_amount, coalesce(sum(tax), 0) as tax_amount')
            ->first();

        $sales = $sales->latest('sold_at')->paginate($request->integer('per_page', 20))->withQueryString();

        return Inertia::render('sales/index', [
            'sales' => $sales,
            'totals' => [
                'count' => (int) $t->sale_count,
                'total' => (int) $t->total_amount,
                'paid' => (int) $t->paid_amount,
                'due' => (int) $t->due_amount,
                'discount' => (int) $t->discount_amount,
                'tax' => (int) $t->tax_amount,
            ],
            'filters' => $request->only(['search', 'status', 'customer_id', 'cashier_id', 'from', 'to']),
            'canVoid' => $this->can($request, 'sales.void'),
            'canReturn' => $this->can($request, 'sales.return'),
        ]);
    }

    public function saleShow(Request $request, Sale $sale): Response
    {
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        $sale->load(['saleItems', 'salePayments', 'customer', 'cashier', 'saleReturns.saleReturnItems']);

        $receiptLog = session('receipt_log_id')
            ? MessageLog::withoutGlobalScope('shop')
                ->where('shop_id', $sale->shop_id)->find(session('receipt_log_id'))
            : $this->messages->latestForReference((int) $sale->shop_id, Sale::class, (int) $sale->id);

        return Inertia::render('sales/show', $this->salePayload($sale) + [
            'shop' => $this->shop($request),
            'canVoid' => $this->can($request, 'sales.void'),
            'canReturn' => $this->can($request, 'sales.return'),
            'canCreate' => $this->can($request, 'sales.create'),
            'canSendMessage' => $this->can($request, 'messages.send'),
            'receiptLog' => $receiptLog ? $this->messagePayload($receiptLog) : null,
        ]);
    }

    public function voidSale(Request $request, Sale $sale): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.void');
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        try {
            $this->sales->void($sale, $this->user($request), $data['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['sale' => $e->getMessage()]);
        }

        return redirect()->route('sales.index')->with('success', 'Sale voided; stock and wallet entries reversed.');
    }

    public function returnSale(Request $request, Sale $sale): RedirectResponse
    {
        $this->ensureShopPermission($request, 'sales.return');
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'refund_method' => ['required', 'string', 'in:wallet,cash'],
            'restock' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.amount' => ['nullable', 'integer', 'min:0'],
        ]);
        try {
            $this->sales->returnSale($sale, $data['items'], $data['refund_method'], $request->boolean('restock', true), $this->user($request), $data['reason'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (DomainException $e) {
            return back()->withErrors(['sale' => $e->getMessage()]);
        }

        return back()->with('success', 'Return processed.');
    }

    public function sendReceipt(Request $request, Sale $sale): RedirectResponse
    {
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        abort_unless($this->can($request, 'messages.send'), 403);
        $data = $request->validate(['channel' => ['nullable', 'string', 'in:sms,whatsapp']]);
        $log = $this->messages->queueReceipt($sale, $data['channel'] ?? 'whatsapp');

        return back()
            ->with('receipt_log_id', $log?->id)
            ->with('success', $log ? 'Receipt queued — sending in the background.' : 'Receipt not queued: no customer on this sale.');
    }

    /** Polled by React while a queued receipt is delivered. */
    public function receiptStatus(Request $request, Sale $sale): JsonResponse
    {
        abort_unless($sale->shop_id === $this->shop($request)->id, 404);
        abort_unless($this->can($request, 'messages.send') || $this->can($request, 'sales.view') || $this->can($request, 'sales.create'), 403);

        $log = $request->filled('log_id')
            ? MessageLog::withoutGlobalScope('shop')->where('shop_id', $sale->shop_id)->find($request->integer('log_id'))
            : $this->messages->latestForReference((int) $sale->shop_id, Sale::class, (int) $sale->id);

        return response()->json([
            'status' => $log?->status ?? 'none',
            'receipt_log' => $log ? $this->messagePayload($log) : null,
        ]);
    }

    private function messagePayload(MessageLog $log): array
    {
        return [
            'id' => $log->id, 'channel' => $log->channel, 'to' => $log->to,
            'status' => $log->status, 'error' => $log->error,
            'attempts' => (int) $log->attempts, 'provider_id' => $log->provider_id,
            'sent_at' => $log->sent_at?->toIso8601String(),
            'created_at' => $log->created_at?->toIso8601String(),
            'updated_at' => $log->updated_at?->toIso8601String(),
        ];
    }

    // ----- Shifts -----
    public function shifts(Request $request): Response
    {
        $shopId = $this->shop($request)->id;
        $shifts = Shift::query()->with('cashier')->where('shop_id', $shopId)->latest()->paginate(15)->withQueryString()
            ->through(fn ($s) => array_merge($s->toArray(), [
                'expected_cash' => $s->status === 'open' ? $this->expectedCash($s) : $s->expected_cash,
            ]));

        $closed = Shift::query()->where('shop_id', $shopId)->where('status', 'closed')->selectRaw(
            'count(*) as closed_count, coalesce(sum(opening_float), 0) as float_total, coalesce(sum(expected_cash), 0) as expected_total, coalesce(sum(closing_counted), 0) as counted_total'
        )->first();

        return Inertia::render('shifts/index', [
            'shifts' => $shifts,
            'totals' => [
                'closed_count' => (int) $closed->closed_count,
                'float' => (int) $closed->float_total,
                'expected' => (int) $closed->expected_total,
                'counted' => (int) $closed->counted_total,
                'variance' => (int) $closed->counted_total - (int) $closed->expected_total,
            ],
            'openShift' => Shift::query()->where('shop_id', $shopId)->where('status', 'open')
                ->where('cashier_id', $this->user($request)->id)->first(),
            'canManage' => $this->can($request, 'shifts.manage') || $this->can($request, 'sales.create'),
        ]);
    }

    public function openShift(Request $request): RedirectResponse
    {
        abort_unless($this->can($request, 'sales.create') || $this->can($request, 'shifts.manage'), 403);
        $shopId = $this->shop($request)->id;
        $data = $request->validate(['opening_float' => ['required', 'integer', 'min:0']]);
        abort_if(Shift::query()->where('shop_id', $shopId)->where('status', 'open')->where('cashier_id', $this->user($request)->id)->exists(),
            422, 'You already have an open shift.');

        Shift::query()->create([
            'shop_id' => $shopId, 'cashier_id' => $this->user($request)->id, 'status' => 'open',
            'opening_float' => $data['opening_float'], 'opened_at' => now(),
        ]);

        return back()->with('success', 'Shift opened.');
    }

    public function closeShift(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($shift->shop_id === $this->shop($request)->id, 404);
        abort_unless($shift->cashier_id === $this->user($request)->id || $this->can($request, 'shifts.manage'), 403);
        $data = $request->validate(['closing_counted' => ['required', 'integer', 'min:0']]);
        abort_if($shift->status !== 'open', 422, 'Shift is not open.');

        $shift->update([
            'status' => 'closed', 'closing_counted' => $data['closing_counted'],
            'expected_cash' => $this->expectedCash($shift), 'closed_at' => now(),
        ]);

        return back()->with('success', 'Shift closed. Variance: '.($data['closing_counted'] - $this->expectedCash($shift->refresh())));
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        abort_unless($this->can($request, 'shifts.manage') || $this->can($request, 'sales.create'), 403);
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['nullable', 'string', 'in:cash,card,transfer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        Expense::query()->create($data + [
            'shop_id' => $shopId, 'user_id' => $this->user($request)->id,
            'shift_id' => $this->openShiftId($request), 'spent_on' => today(),
        ]);

        return back()->with('success', 'Expense recorded.');
    }

    private function expectedCash(Shift $shift): int
    {
        $cashSales = (int) SalePayment::withoutGlobalScope('shop')
            ->where('shop_id', $shift->shop_id)->where('method', 'cash')
            ->whereHas('sale', fn ($q) => $q->where('shift_id', $shift->id)->where('status', 'completed'))
            ->sum('amount');
        $cashExpenses = (int) Expense::query()->where('shop_id', $shift->shop_id)->where('shift_id', $shift->id)
            ->where('method', 'cash')->sum('amount');

        return (int) $shift->opening_float + $cashSales - $cashExpenses;
    }

    private function openShiftId(Request $request): ?int
    {
        return Shift::query()->where('shop_id', $this->shop($request)->id)->where('status', 'open')
            ->where('cashier_id', $this->user($request)->id)->latest()->first()?->id;
    }

    private function productPayload(Product $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode,
            'image_path' => $p->image_path,
            'selling_price' => $p->selling_price, 'cost_price' => $p->cost_price,
            'tax_rate_bps' => $p->tax_rate_bps, 'track_stock' => $p->track_stock,
            'quantity' => (float) ($p->stockLevel?->quantity ?? 0), 'unit' => $p->unit?->name,
            'variants' => $p->relationLoaded('variants') ? $p->variants->map(fn ($v) => [
                'id' => $v->id, 'name' => $v->name, 'sku' => $v->sku,
                'selling_price' => $v->selling_price, 'cost_price' => $v->cost_price,
            ])->values() : [],
            'price_tiers' => $p->relationLoaded('priceTiers') ? $p->priceTiers->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name,
                'min_quantity' => (float) $t->min_quantity, 'price' => $t->price,
            ])->values() : [],
        ];
    }

    private function salePayload(Sale $sale): array
    {
        return ['sale' => $sale];
    }

    private function validateSalePayload(Request $request, bool $held = false): array
    {
        $rules = [
            'customer_id' => ['nullable', 'exists:customers,id'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['nullable', 'integer', 'min:0'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.discount_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
        if (! $held) {
            $rules['payments'] = ['required', 'array', 'min:1'];
            $rules['payments.*.method'] = ['required', 'string'];
            $rules['payments.*.amount'] = ['required', 'integer', 'min:1'];
            $rules['payments.*.reference'] = ['nullable', 'string', 'max:255'];
            $rules['payments.*.currency'] = ['nullable', 'string', 'size:3'];
            $rules['payments.*.exchange_rate_micro'] = ['nullable', 'integer', 'min:1'];
        }

        return $request->validate($rules);
    }
}
