<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Batch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTake;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Services\PurchaseService;
use App\Services\StockService;
use App\Support\Audit;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    use ShopAccess;

    public function __construct(private StockService $stock, private PurchaseService $purchases) {}

    // ----- Stock overview & history -----

    public function index(Request $request): Response
    {
        $shopId = $this->shop($request)->id;
        $levels = StockLevel::query()->with(['product.category'])->where('shop_id', $shopId)
            ->whereHas('product', fn ($q) => $request->filled('search')
                ? $q->where('name', 'like', '%'.$request->input('search').'%')
                    ->orWhere('sku', 'like', '%'.$request->input('search').'%')
                    ->orWhere('barcode', $request->input('search'))
                : $q)
            ->when($request->boolean('low_stock'), fn ($q) => $q->whereHas('product',
                fn ($p) => $p->where('track_stock', true)->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level')))
            ->orderBy(
                fn ($q) => $q->select('name')->from('products')->whereColumn('products.id', 'stock_levels.product_id')
            )
            ->paginate($request->integer('per_page', 20))->withQueryString();

        $filteredTotals = StockLevel::query()->where('shop_id', $shopId)
            ->whereHas('product', fn ($q) => $request->filled('search')
                ? $q->where('name', 'like', '%'.$request->input('search').'%')
                    ->orWhere('sku', 'like', '%'.$request->input('search').'%')
                    ->orWhere('barcode', $request->input('search'))
                : $q)
            ->when($request->boolean('low_stock'), fn ($q) => $q->whereHas('product',
                fn ($p) => $p->where('track_stock', true)->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level')))
            // NB: aliases must not be `lines` (reserved word in MySQL) or `value`
            // (shadowed by the StockLevel `value` accessor).
            ->selectRaw('coalesce(sum(quantity), 0) as qty, coalesce(sum(quantity * avg_cost), 0) as stock_value, count(*) as line_count')
            ->first();

        return Inertia::render('inventory/index', [
            'levels' => $levels,
            'filteredTotals' => [
                'quantity' => (float) $filteredTotals->qty,
                'value' => (int) round((float) $filteredTotals->stock_value),
                'lines' => (int) $filteredTotals->line_count,
            ],
            'stats' => [
                'value' => (int) StockLevel::query()->where('shop_id', $shopId)->sum(DB::raw('quantity * avg_cost')),
                'low_stock' => StockLevel::query()->where('shop_id', $shopId)
                    ->whereHas('product', fn ($q) => $q->where('track_stock', true)->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level'))->count(),
                'products_tracked' => (int) StockLevel::query()->where('shop_id', $shopId)->count(),
            ],
            'recentMovements' => StockMovement::query()->with('product')->where('shop_id', $shopId)
                ->latest()->limit(10)->get(),
        ]);
    }

    public function history(Request $request, Product $product): Response
    {
        abort_unless($product->shop_id === $this->shop($request)->id, 404);
        $product->load('stockLevel');

        $t = $product->stockMovements()
            ->selectRaw('coalesce(sum(case when quantity > 0 then quantity else 0 end), 0) as qty_in,
                coalesce(abs(sum(case when quantity < 0 then quantity else 0 end)), 0) as qty_out,
                coalesce(sum(quantity), 0) as qty_net,
                coalesce(sum(case when quantity > 0 then quantity * unit_cost else 0 end), 0) as value_in,
                coalesce(abs(sum(case when quantity < 0 then quantity * unit_cost else 0 end)), 0) as value_out')
            ->first();

        return Inertia::render('inventory/history', [
            'product' => $product,
            'movements' => $product->stockMovements()->latest()->paginate(25)->withQueryString(),
            'totals' => [
                'qty_in' => (float) $t->qty_in,
                'qty_out' => (float) $t->qty_out,
                'qty_net' => (float) $t->qty_net,
                'value_in' => (int) round((float) $t->value_in),
                'value_out' => (int) round((float) $t->value_out),
            ],
        ]);
    }

    // ----- Adjustments -----
    public function adjustments(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('inventory/adjustments', [
            'adjustments' => StockAdjustment::query()->with('stockAdjustmentItems.product')
                ->where('shop_id', $shopId)->latest()->paginate(15)->withQueryString(),
            'products' => Product::query()->where('shop_id', $shopId)->where('is_active', true)->orderBy('name')->limit(200)->get(['id', 'name', 'sku']),
        ]);
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'stock.adjust');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'reason' => ['required', 'string', 'in:damage,theft,count_correction,expiry,other'],
            'note' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'not_in:0'], // signed delta
        ]);

        DB::transaction(function () use ($request, $data, $shopId) {
            $adjustment = StockAdjustment::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'reason' => $data['reason'], 'note' => $data['note'], 'created_by' => $this->user($request)->id,
            ]);
            $type = match ($data['reason']) {
                'damage' => 'damage',
                'expiry' => 'expiry',
                default => 'adjustment',
            };
            foreach ($data['items'] as $item) {
                $product = Product::query()->where('shop_id', $shopId)->findOrFail($item['product_id']);
                $adjustment->stockAdjustmentItems()->withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $product->id, 'quantity' => $item['quantity'],
                ]);
                $this->stock->apply($shopId, $product, (float) $item['quantity'], $type, 0, $adjustment, $this->user($request), $data['note']);
            }
            Audit::log('stock.adjusted', $adjustment, $this->user($request));
        });

        return redirect()->route('inventory.adjustments')->with('success', 'Stock adjustment posted.');
    }

    // ----- Purchase orders -----
    public function purchases(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('inventory/purchases', [
            'totals' => [
                'orders' => PurchaseOrder::query()->where('shop_id', $shopId)->count(),
                'grand_total' => (int) PurchaseOrder::query()->where('shop_id', $shopId)
                    ->where('status', '!=', 'cancelled')->sum('total'),
                'received_total' => (int) PurchaseOrder::query()->where('shop_id', $shopId)
                    ->where('status', 'received')->sum('total'),
            ],
            'orders' => PurchaseOrder::query()->with(['supplier', 'purchaseOrderItems.product'])
                ->where('shop_id', $shopId)->latest()->paginate(15)->withQueryString(),
            'suppliers' => Supplier::query()->where('shop_id', $shopId)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('shop_id', $shopId)->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'sku', 'cost_price']),
        ]);
    }

    public function storePurchase(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'purchases.manage');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'expected_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0'],
        ]);
        abort_unless(Supplier::withoutGlobalScope('shop')->whereKey($data['supplier_id'])->where('shop_id', $shopId)->exists(), 422, 'Supplier not in this shop.');

        $this->purchases->createPo($shopId, (int) $data['supplier_id'], $data['items'], $this->user($request), [
            'status' => 'ordered', 'expected_at' => $data['expected_at'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('inventory.purchases')->with('success', 'Purchase order created.');
    }

    public function markOrdered(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->ensureShopPermission($request, 'purchases.manage');
        abort_unless($order->shop_id === $this->shop($request)->id, 404);
        $order->update(['status' => 'ordered']);

        return back()->with('success', 'Purchase order marked ordered.');
    }

    public function cancelPurchase(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->ensureShopPermission($request, 'purchases.manage');
        abort_unless($order->shop_id === $this->shop($request)->id, 404);
        $order->update(['status' => 'cancelled']);

        return back()->with('success', 'Purchase order cancelled.');
    }

    public function receivePurchase(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->ensureShopPermission($request, 'purchases.manage');
        abort_unless($order->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'exists:purchase_order_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'update_cost' => ['sometimes', 'boolean'],
        ]);
        try {
            $this->purchases->receive($order, $data['items'], $this->user($request), $request->boolean('update_cost', true));
        } catch (ValidationException|DomainException $e) {
            return back()->withErrors(['items' => $e->getMessage()]);
        }

        return redirect()->route('inventory.purchases')->with('success', 'Goods received and stock updated.');
    }

    public function printPurchase(Request $request, PurchaseOrder $order): Response
    {
        abort_unless($order->shop_id === $this->shop($request)->id, 404);
        $order->load(['supplier', 'purchaseOrderItems.product']);

        return Inertia::render('inventory/purchase-print', ['order' => $order]);
    }

    // ----- Transfers -----
    public function transfers(Request $request): Response
    {
        $shop = $this->shop($request);
        $outgoing = StockTransfer::query()->with(['stockTransferItems.product', 'destinationShop'])
            ->where('shop_id', $shop->id)->latest()->get();
        $incoming = StockTransfer::withoutGlobalScope('shop')->with(['stockTransferItems.product', 'shop'])
            ->where('destination_shop_id', $shop->id)->latest()->get();

        return Inertia::render('inventory/transfers', [
            'outgoing' => $outgoing, 'incoming' => $incoming,
            'otherShops' => $this->user($request)->teams->where('id', '!=', $shop->id)->values(),
            'products' => Product::query()->where('shop_id', $shop->id)->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'sku']),
        ]);
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'stock.transfer');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'destination_shop_id' => ['required', 'exists:teams,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        abort_unless($this->user($request)->teams->contains('id', (int) $data['destination_shop_id']), 403, 'Not a member of destination shop.');
        abort_if((int) $data['destination_shop_id'] === $shopId, 422, 'Destination must differ from source.');

        DB::transaction(function () use ($request, $data, $shopId) {
            $transfer = StockTransfer::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'destination_shop_id' => $data['destination_shop_id'],
                'status' => 'pending', 'created_by' => $this->user($request)->id,
            ]);
            foreach ($data['items'] as $item) {
                $transfer->stockTransferItems()->withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $item['product_id'], 'quantity' => $item['quantity'],
                ]);
            }
        });

        return back()->with('success', 'Transfer created (pending). Dispatch it to deduct stock at source.');
    }

    public function dispatchTransfer(Request $request, int $transfer): RedirectResponse
    {
        $this->ensureShopPermission($request, 'stock.transfer');
        $transfer = StockTransfer::withoutGlobalScope('shop')->findOrFail($transfer);
        abort_unless($transfer->shop_id === $this->shop($request)->id, 404);

        DB::transaction(function () use ($request, $transfer) {
            if ($transfer->status !== 'pending') {
                throw ValidationException::withMessages(['transfer' => 'Only pending transfers can be dispatched.']);
            }
            foreach ($transfer->stockTransferItems()->withoutGlobalScope('shop')->get() as $item) {
                $product = Product::withoutGlobalScope('shop')->withTrashed()->findOrFail($item->product_id);
                $this->stock->apply($transfer->shop_id, $product, -(float) $item->quantity, 'transfer_out', 0, $transfer, $this->user($request), 'Transfer dispatch');
            }
            $transfer->update(['status' => 'in_transit']);
        });

        return back()->with('success', 'Transfer dispatched; stock deducted at source.');
    }

    public function receiveTransfer(Request $request, int $transfer): RedirectResponse
    {
        $shop = $this->shop($request);
        $transfer = StockTransfer::withoutGlobalScope('shop')->findOrFail($transfer);
        abort_unless((int) $transfer->destination_shop_id === $shop->id, 404);
        $this->ensureShopPermission($request, 'stock.transfer');

        DB::transaction(function () use ($request, $transfer, $shop) {
            $transfer = StockTransfer::withoutGlobalScope('shop')->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($transfer->status !== 'in_transit') {
                throw ValidationException::withMessages(['transfer' => 'Only in-transit transfers can be received.']);
            }
            foreach ($transfer->stockTransferItems()->withoutGlobalScope('shop')->get() as $item) {
                $sourceProduct = Product::withoutGlobalScope('shop')->withTrashed()->findOrFail($item->product_id);
                $destProduct = Product::withoutGlobalScope('shop')->where('shop_id', $shop->id)
                    ->where('sku', $sourceProduct->sku)->first()
                    ?? Product::withoutGlobalScope('shop')->create([
                        'shop_id' => $shop->id, 'name' => $sourceProduct->name, 'sku' => $sourceProduct->sku,
                        'barcode' => $sourceProduct->barcode && ! Product::withoutGlobalScope('shop')->where('shop_id', $shop->id)->where('barcode', $sourceProduct->barcode)->exists()
                            ? $sourceProduct->barcode : null,
                        'cost_price' => $sourceProduct->cost_price, 'selling_price' => $sourceProduct->selling_price,
                        'tax_rate_bps' => $sourceProduct->tax_rate_bps, 'reorder_level' => $sourceProduct->reorder_level,
                        'is_active' => true, 'track_stock' => $sourceProduct->track_stock,
                    ]);
                $this->stock->apply($shop->id, $destProduct, (float) $item->quantity, 'transfer_in', $sourceProduct->cost_price, $transfer, $this->user($request), 'Transfer received');
            }
            $transfer->update(['status' => 'received', 'received_by' => $this->user($request)->id]);
        });

        return back()->with('success', 'Transfer received into this shop.');
    }

    // ----- Stock takes -----
    public function stockTakes(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('inventory/stock-takes', [
            'stockTakes' => StockTake::query()->with('stockTakeItems.product')
                ->where('shop_id', $shopId)->latest()->paginate(10)->withQueryString(),
        ]);
    }

    public function storeStockTake(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'stock.take');
        $shopId = $this->shop($request)->id;

        DB::transaction(function () use ($request, $shopId) {
            $take = StockTake::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'status' => 'open', 'created_by' => $this->user($request)->id,
            ]);
            $levels = StockLevel::query()->where('shop_id', $shopId)->get();
            foreach ($levels as $level) {
                $take->stockTakeItems()->withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $level->product_id,
                    'system_quantity' => $level->quantity, 'counted_quantity' => null,
                ]);
            }
        });

        return back()->with('success', 'Stock take created; enter counts then approve.');
    }

    public function updateStockTake(Request $request, StockTake $take): RedirectResponse
    {
        $this->ensureShopPermission($request, 'stock.take');
        abort_unless($take->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*.stock_take_item_id' => ['required', 'exists:stock_take_items,id'],
            'counts.*.counted_quantity' => ['required', 'numeric', 'min:0'],
        ]);
        foreach ($data['counts'] as $count) {
            $take->stockTakeItems()->withoutGlobalScope('shop')->whereKey($count['stock_take_item_id'])
                ->update(['counted_quantity' => $count['counted_quantity']]);
        }
        $take->update(['status' => 'review']);

        return back()->with('success', 'Counts saved for review.');
    }

    public function approveStockTake(Request $request, StockTake $take): RedirectResponse
    {
        $this->ensureShopPermission($request, 'stock.take');
        abort_unless($take->shop_id === $this->shop($request)->id, 404);

        DB::transaction(function () use ($request, $take) {
            $take = StockTake::withoutGlobalScope('shop')->whereKey($take->id)->lockForUpdate()->firstOrFail();
            if ($take->status === 'approved') {
                throw ValidationException::withMessages(['take' => 'Already approved.']);
            }
            foreach ($take->stockTakeItems()->withoutGlobalScope('shop')->get() as $item) {
                if ($item->counted_quantity === null) {
                    continue;
                }
                $delta = (float) $item->counted_quantity - (float) $item->system_quantity;
                if (abs($delta) < 0.0005) {
                    continue;
                }
                $product = Product::withoutGlobalScope('shop')->withTrashed()->findOrFail($item->product_id);
                $this->stock->apply($take->shop_id, $product, $delta, 'adjustment', 0, $take, $this->user($request), 'Stock take count correction');
            }
            $take->update(['status' => 'approved']);
        });

        return back()->with('success', 'Stock take approved; variances posted.');
    }

    // ----- Batches / expiry -----
    public function batches(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('inventory/batches', [
            'totals' => [
                'quantity' => (float) Batch::query()->where('shop_id', $shopId)->sum('quantity'),
                'batches' => Batch::query()->where('shop_id', $shopId)->count(),
            ],
            'batches' => Batch::query()->with('product')->where('shop_id', $shopId)
                ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->paginate(25)->withQueryString(),
            'nearExpiry' => Batch::query()->with('product')->where('shop_id', $shopId)
                ->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())
                ->whereDate('expiry_date', '>=', now()->toDateString())->count(),
            'products' => Product::query()->where('shop_id', $shopId)->orderBy('name')->limit(500)->get(['id', 'name', 'sku']),
        ]);
    }

    public function storeBatch(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'inventory.manage');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'batch_no' => ['nullable', 'string', 'max:64'],
            'expiry_date' => ['nullable', 'date'],
            'quantity' => ['required', 'numeric', 'min:0'],
        ]);
        $product = Product::query()->where('shop_id', $shopId)->findOrFail($data['product_id']);

        DB::transaction(function () use ($request, $data, $product, $shopId) {
            $batch = Batch::withoutGlobalScope('shop')->create($data + ['shop_id' => $shopId]);
            if ((float) $data['quantity'] > 0) {
                $this->stock->apply($shopId, $product, (float) $data['quantity'], 'opening', (int) $product->cost_price, $batch, $this->user($request), 'Batch opening stock');
            }
        });

        return back()->with('success', 'Batch recorded.');
    }
}
