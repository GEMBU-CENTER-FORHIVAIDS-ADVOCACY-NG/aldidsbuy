<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\SupplierBill;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use ShopAccess;

    public function __invoke(Request $request): Response
    {
        $shop = $this->shop($request);
        $shopId = $shop->id;

        $todaySales = Sale::query()->where('status', 'completed')
            ->whereDate('sold_at', today())->where('shop_id', $shopId);
        $todayTotal = (int) (clone $todaySales)->sum('total');
        $todayTax = (int) (clone $todaySales)->sum('tax');
        $todayCount = (int) (clone $todaySales)->count();
        $todayProfit = (int) DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.shop_id', $shopId)->where('sales.status', 'completed')
            ->whereDate('sales.sold_at', today())
            ->selectRaw('coalesce(sum(sale_items.line_total - sale_items.tax - sale_items.cost_price * sale_items.quantity),0) as profit')
            ->value('profit');

        $salesBetween = fn ($from, $to) => (int) Sale::query()->where('shop_id', $shopId)
            ->where('status', 'completed')->whereDate('sold_at', '>=', $from)
            ->whereDate('sold_at', '<=', $to)->sum('total');

        $lowStock = StockLevel::query()->with('product')
            ->where('shop_id', $shopId)
            ->whereHas('product', fn ($q) => $q->where('track_stock', true))
            ->get()
            ->filter(fn ($l) => $l->product && (float) $l->quantity <= (float) $l->product->reorder_level)
            ->take(10)->values();

        $topProducts = Sale::query()->where('shop_id', $shopId)->where('status', 'completed')
            ->with('saleItems')->get()->flatMap->saleItems
            ->groupBy('product_id')
            ->map(fn ($items) => [
                'product_name' => $items->first()->product_name,
                'quantity' => (float) $items->sum('quantity'),
                'revenue' => (int) $items->sum('line_total'),
            ])->sortByDesc('revenue')->take(5)->values();

        // 14-day series (zero-filled) with per-day profit for the combo chart.
        $salesByDay = Sale::query()->where('shop_id', $shopId)->where('status', 'completed')
            ->whereDate('sold_at', '>=', now()->subDays(13)->toDateString())
            ->selectRaw('date(sold_at) as day, sum(total) as total, count(*) as count')
            ->groupBy('day')->get()->keyBy('day');
        $profitByDay = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.shop_id', $shopId)->where('sales.status', 'completed')
            ->whereDate('sales.sold_at', '>=', now()->subDays(13)->toDateString())
            ->selectRaw('date(sales.sold_at) as day, coalesce(sum(sale_items.line_total - sale_items.tax - sale_items.cost_price * sale_items.quantity),0) as profit')
            ->groupBy('day')->pluck('profit', 'day');
        $series = collect(range(0, 13))->map(function ($offset) use ($salesByDay, $profitByDay) {
            $day = now()->subDays(13 - $offset)->toDateString();
            $row = $salesByDay->get($day);

            return [
                'day' => $day,
                'total' => (int) ($row->total ?? 0),
                'count' => (int) ($row->count ?? 0),
                'profit' => (int) ($profitByDay[$day] ?? 0),
            ];
        })->values();

        // Sales by payment method (last 14 days) for the donut.
        $paymentBreakdown = DB::table('sale_payments')->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sale_payments.shop_id', $shopId)->where('sales.status', 'completed')
            ->whereDate('sales.sold_at', '>=', now()->subDays(13)->toDateString())
            ->select('sale_payments.method', DB::raw('sum(coalesce(sale_payments.base_amount, sale_payments.amount)) as total_amount'), DB::raw('count(*) as payment_count'))
            ->groupBy('sale_payments.method')->orderByDesc('total_amount')->get()
            ->map(fn ($p) => ['method' => $p->method, 'total' => (int) $p->total_amount, 'count' => (int) $p->payment_count])
            ->values();

        // Stock value by category for the second donut (top 6 + Other).
        $inventoryValue = (int) StockLevel::query()->where('shop_id', $shopId)
            ->sum(DB::raw('quantity * avg_cost'));
        $stockByCategory = DB::table('stock_levels')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('stock_levels.shop_id', $shopId)
            ->selectRaw("coalesce(categories.name, 'Uncategorised') as label, coalesce(sum(stock_levels.quantity * stock_levels.avg_cost), 0) as value")
            ->groupBy('label')->orderByDesc('value')->limit(6)->get()
            ->map(fn ($r) => ['label' => $r->label, 'value' => (int) round((float) $r->value)]);
        $otherValue = $inventoryValue - (int) $stockByCategory->sum('value');
        if ($otherValue > 0) {
            $stockByCategory->push(['label' => 'Other', 'value' => $otherValue]);
        }

        $outstandingCredit = (int) abs(Wallet::withoutGlobalScope('shop')->where('shop_id', $shopId)
            ->where('balance', '<', 0)->sum(DB::raw('ABS(balance)')));
        $walletLiability = (int) Wallet::withoutGlobalScope('shop')->where('shop_id', $shopId)
            ->where('balance', '>', 0)->sum('balance');

        $returnsToday = SaleReturn::query()->where('shop_id', $shopId)->whereDate('created_at', today());

        return Inertia::render('dashboard', [
            'stats' => [
                'today_sales' => $todayTotal,
                'today_profit' => $todayProfit,
                'today_count' => $todayCount,
                'today_tax' => $todayTax,
                'sales_yesterday' => $salesBetween(today()->subDay()->toDateString(), today()->subDay()->toDateString()),
                'sales_7d' => $salesBetween(now()->subDays(6)->toDateString(), today()->toDateString()),
                'sales_prev_7d' => $salesBetween(now()->subDays(13)->toDateString(), now()->subDays(7)->toDateString()),
                'avg_basket' => $todayCount > 0 ? intdiv($todayTotal, $todayCount) : 0,
                'profit_margin' => ($todayTotal - $todayTax) > 0
                    ? round($todayProfit / ($todayTotal - $todayTax) * 100, 1) : 0.0,
                'low_stock_count' => StockLevel::query()->where('shop_id', $shopId)
                    ->whereHas('product', fn ($q) => $q->where('track_stock', true)->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level'))->count(),
                'out_of_stock_count' => StockLevel::query()->where('shop_id', $shopId)
                    ->whereHas('product', fn ($q) => $q->where('track_stock', true))->where('quantity', '<=', 0)->count(),
                'outstanding_credit' => $outstandingCredit,
                'wallet_liability' => $walletLiability,
                'payables_due' => (int) SupplierBill::query()->where('shop_id', $shopId)->sum('due_amount'),
                'customers' => Customer::query()->where('shop_id', $shopId)->count(),
                'new_customers_month' => Customer::query()->where('shop_id', $shopId)
                    ->whereDate('created_at', '>=', now()->startOfMonth()->toDateString())->count(),
                'products' => Product::query()->where('shop_id', $shopId)->count(),
                'inventory_value' => $inventoryValue,
                'inventory_units' => (float) StockLevel::query()->where('shop_id', $shopId)
                    ->whereHas('product', fn ($q) => $q->where('track_stock', true))->sum('quantity'),
                'held_sales' => Sale::query()->where('shop_id', $shopId)->where('status', 'held')->count(),
                'open_shifts' => Shift::query()->where('shop_id', $shopId)->where('status', 'open')->count(),
                'pending_transfers' => StockTransfer::withoutGlobalScope('shop')
                    ->where(fn ($q) => $q->where('shop_id', $shopId)->orWhere('destination_shop_id', $shopId))
                    ->whereIn('status', ['pending', 'in_transit'])->count(),
                'expiring_batches' => Batch::query()->where('shop_id', $shopId)->whereNotNull('expiry_date')
                    ->whereDate('expiry_date', '>=', today()->toDateString())
                    ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())->count(),
                'overdue_bills' => SupplierBill::query()->where('shop_id', $shopId)->where('status', 'overdue')->count(),
                'returns_today_count' => (int) (clone $returnsToday)->count(),
                'returns_today_value' => (int) (clone $returnsToday)->sum('total'),
            ],
            'series' => $series,
            'paymentBreakdown' => $paymentBreakdown,
            'stockByCategory' => $stockByCategory,
            'topProducts' => $topProducts,
            'lowStock' => $lowStock->map(fn ($l) => [
                'id' => $l->product_id, 'name' => $l->product?->name, 'sku' => $l->product?->sku,
                'quantity' => (float) $l->quantity, 'reorder_level' => (float) ($l->product?->reorder_level ?? 0),
            ]),
            'recentSales' => Sale::query()->with(['customer', 'cashier'])->where('shop_id', $shopId)
                ->latest('sold_at')->limit(5)->get()->map(fn ($s) => [
                    'id' => $s->id, 'invoice_no' => $s->invoice_no, 'total' => $s->total,
                    'customer' => $s->customer?->name, 'status' => $s->status, 'sold_at' => $s->sold_at,
                ]),
        ]);
    }
}
