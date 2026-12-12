<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\SupplierBill;
use App\Models\Wallet;
use App\Services\DebtAgingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use ShopAccess;

    public function __construct(private DebtAgingService $aging) {}

    public function index(Request $request): Response
    {
        abort_unless($this->can($request, 'reports.view'), 403);
        $shopId = $this->shop($request)->id;
        $from = $request->input('from', now()->subDays(29)->toDateString());
        $to = $request->input('to', now()->toDateString());

        $salesQuery = Sale::query()->where('shop_id', $shopId)->where('status', 'completed')
            ->whereDate('sold_at', '>=', $from)->whereDate('sold_at', '<=', $to);

        $profitByProduct = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.shop_id', $shopId)->where('sales.status', 'completed')
            ->whereDate('sales.sold_at', '>=', $from)->whereDate('sales.sold_at', '<=', $to)
            ->select('sale_items.product_name', DB::raw('sum(sale_items.quantity) as qty'),
                DB::raw('sum(sale_items.line_total) as revenue'),
                DB::raw('sum(sale_items.line_total - sale_items.tax - sale_items.cost_price * sale_items.quantity) as profit'))
            ->groupBy('sale_items.product_name')->orderByDesc('profit')->limit(20)->get();

        $walletWallets = Wallet::withoutGlobalScope('shop')->where('shop_id', $shopId)->with('customer')->get();
        $debtors = $walletWallets->where('balance', '<', 0)->map(fn ($w) => [
            'name' => $w->customer?->name, 'phone' => $w->customer?->phone,
            'balance' => (int) $w->balance, 'aging' => $this->aging->bucketsForWallet($w),
        ])->values();

        $bills = SupplierBill::query()->where('shop_id', $shopId)->with('supplier')->get();
        $payableAging = ['current' => 0, '1-30' => 0, '31-60' => 0, '60+' => 0, 'total' => 0];
        foreach ($bills as $bill) {
            $due = (int) $bill->due_amount;
            $payableAging['total'] += $due;
            if ($due <= 0) {
                continue;
            }
            $daysOverdue = $bill->due_date ? (int) now()->diffInDays($bill->due_date, false) : -999;
            $key = $daysOverdue < 0 ? 'current' : ($daysOverdue <= 30 ? '1-30' : ($daysOverdue <= 60 ? '31-60' : '60+'));
            $payableAging[$key] += $due;
        }

        $shifts = Shift::query()->with('cashier')->where('shop_id', $shopId)
            ->whereDate('opened_at', '>=', $from)->whereDate('opened_at', '<=', $to)
            ->latest('opened_at')->limit(20)->get()
            ->map(fn ($s) => [
                'cashier' => $s->cashier?->name, 'status' => $s->status,
                'opening_float' => $s->opening_float, 'expected_cash' => $s->expected_cash,
                'closing_counted' => $s->closing_counted,
                'variance' => $s->closing_counted !== null && $s->expected_cash !== null ? (int) $s->closing_counted - (int) $s->expected_cash : null,
            ]);

        return Inertia::render('reports/index', [
            'filters' => ['from' => $from, 'to' => $to],
            'summary' => [
                'sales_total' => (int) (clone $salesQuery)->sum('total'),
                'sales_count' => (int) (clone $salesQuery)->count(),
                'discount' => (int) (clone $salesQuery)->sum('discount'),
                'tax' => (int) (clone $salesQuery)->sum('tax'),
                'due' => (int) (clone $salesQuery)->sum('due_amount'),
            ],
            'salesByDay' => (clone $salesQuery)->selectRaw('date(sold_at) as day, sum(total) as total, count(*) as count')
                ->groupBy('day')->orderBy('day')->get(),
            'salesByCashier' => Sale::query()->with('cashier')->where('shop_id', $shopId)->where('status', 'completed')
                ->whereDate('sold_at', '>=', $from)->whereDate('sold_at', '<=', $to)
                ->selectRaw('cashier_id, sum(total) as total, count(*) as count')->groupBy('cashier_id')->get()
                ->map(fn ($s) => ['cashier' => $s->cashier?->name, 'total' => (int) $s->total, 'count' => (int) $s->count]),
            'salesByPayment' => DB::table('sale_payments')->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->where('sale_payments.shop_id', $shopId)->where('sales.status', 'completed')
                ->whereDate('sales.sold_at', '>=', $from)->whereDate('sales.sold_at', '<=', $to)
                ->select('sale_payments.method', DB::raw('sum(coalesce(sale_payments.base_amount, sale_payments.amount)) as total'))
                ->groupBy('sale_payments.method')->get(),
            'profitByProduct' => $profitByProduct,
            'inventoryValuation' => [
                'total_value' => (int) StockLevel::query()->where('shop_id', $shopId)->sum(DB::raw('quantity * avg_cost')),
                'items' => StockLevel::query()->with('product')->where('shop_id', $shopId)
                    ->orderByDesc(DB::raw('quantity * avg_cost'))->limit(20)->get()
                    ->map(fn ($l) => ['name' => $l->product?->name, 'quantity' => (float) $l->quantity, 'avg_cost' => (int) $l->avg_cost, 'value' => (int) round(((float) $l->quantity) * $l->avg_cost)]),
            ],
            'lowStock' => Product::query()->with('stockLevel')->where('shop_id', $shopId)->where('is_active', true)
                ->whereHas('stockLevel', fn ($q) => $q->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level'))
                ->orderBy('name')->limit(50)->get()
                ->map(fn ($p) => ['name' => $p->name, 'sku' => $p->sku, 'quantity' => (float) ($p->stockLevel?->quantity ?? 0), 'reorder_level' => (float) $p->reorder_level]),
            'debtors' => $debtors,
            'walletLiability' => (int) $walletWallets->where('balance', '>', 0)->sum('balance'),
            'payableAging' => $payableAging,
            'shifts' => $shifts,
            'movements' => StockMovement::query()->with('product')->where('shop_id', $shopId)
                ->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
                ->latest()->limit(20)->get(),
            'allShops' => $this->allShopsSummary($request),
        ]);
    }

    private function allShopsSummary(Request $request): ?array
    {
        if ($this->user($request)->teams->count() < 2) {
            return null;
        }

        return $this->user($request)->teams->map(fn ($t) => [
            'name' => $t->name, 'currency' => $t->currency_code,
            'today_sales' => (int) Sale::withoutGlobalScope('shop')->where('shop_id', $t->id)
                ->where('status', 'completed')->whereDate('sold_at', today())->sum('total'),
        ])->values()->all();
    }

    public function export(Request $request, string $type): mixed
    {
        abort_unless($this->can($request, 'reports.view'), 403);
        ['title' => $title, 'header' => $header, 'rows' => $rows, 'totals' => $totals] = $this->buildReportData($request, $type);

        if ($request->query('format') === 'xlsx') {
            return $this->downloadXlsx("{$type}-report.xlsx", $header, $rows, $totals);
        }

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "{$type}-report.csv", ['Content-Type' => 'text/csv']);
    }

    /** PDF download for every report section (same data as the CSV export). */
    public function exportPdf(Request $request, string $type): mixed
    {
        abort_unless($this->can($request, 'reports.view'), 403);
        $data = $this->buildReportData($request, $type);
        $shop = $this->shop($request);

        // Format money columns (minor units) for humans in the PDF.
        $rows = array_map(function ($row) use ($data) {
            foreach ($data['money_columns'] as $col) {
                if (isset($row[$col]) && is_numeric($row[$col])) {
                    $row[$col] = $data['currency_symbol'].number_format(((int) $row[$col]) / 100, 2);
                }
            }

            return $row;
        }, $data['rows']);
        $totals = $data['totals'];
        foreach ($data['money_columns'] as $col) {
            if (isset($totals[$col]) && is_numeric($totals[$col])) {
                $totals[$col] = $data['currency_symbol'].number_format(((int) $totals[$col]) / 100, 2);
            }
        }

        $landscape = in_array($type, ['sales', 'payables', 'movements', 'shifts'], true);

        return Pdf::loadView('reports.pdf', [
            'title' => $data['title'],
            'shopName' => $shop->name,
            'period' => $data['from'].' to '.$data['to'],
            'generatedAt' => now()->format('Y-m-d H:i'),
            'header' => $data['header'],
            'rows' => $rows,
            'totals' => $totals,
        ])->setPaper('a4', $landscape ? 'landscape' : 'portrait')
            ->download("{$type}-report.pdf");
    }

    protected function downloadXlsx(string $filename, array $header, array $rows, array $totals = []): mixed
    {
        $writer = new \OpenSpout\Writer\XLSX\Writer;
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer->openToFile($tmp);
        $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues($header));
        foreach ($rows as $row) {
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
        }
        if (array_filter($totals, fn ($v) => $v !== '' && $v !== null) !== []) {
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(array_map(fn ($v) => $v ?? '', $totals)));
        }
        $writer->close();

        return response()->download($tmp, $filename)->deleteFileAfterSend(true);
    }

    /**
     * Single source for CSV + PDF exports of every report section.
     * Money columns are integer minor units; totals align with $header.
     *
     * @return array{title:string,header:array,rows:array,totals:array,money_columns:array,currency_symbol:string,from:string,to:string}
     */
    protected function buildReportData(Request $request, string $type): array
    {
        $shop = $this->shop($request);
        $shopId = $shop->id;
        $from = $request->input('from', now()->subDays(29)->toDateString());
        $to = $request->input('to', now()->toDateString());

        $rows = [];
        $header = [];
        $title = ucfirst($type).' report';
        $moneyColumns = [];
        $sumColumns = [];

        if ($type === 'sales') {
            $title = 'Sales report';
            $header = ['invoice_no', 'sold_at', 'customer', 'cashier', 'subtotal', 'discount', 'tax', 'total', 'paid', 'due', 'status'];
            $moneyColumns = [4, 5, 6, 7, 8, 9];
            $sumColumns = [4, 5, 6, 7, 8, 9];
            $sales = Sale::query()->with(['customer', 'cashier'])->where('shop_id', $shopId)
                ->whereDate('sold_at', '>=', $from)->whereDate('sold_at', '<=', $to)->orderBy('sold_at')->get();
            foreach ($sales as $s) {
                $rows[] = [$s->invoice_no, $s->sold_at, $s->customer?->name, $s->cashier?->name, $s->subtotal, $s->discount, $s->tax, $s->total, $s->paid_amount, $s->due_amount, $s->status];
            }
        } elseif ($type === 'cashiers') {
            $title = 'Sales by cashier';
            $header = ['cashier', 'sales_count', 'total'];
            $moneyColumns = [2];
            $sumColumns = [1, 2];
            $grouped = Sale::query()->with('cashier')->where('shop_id', $shopId)->where('status', 'completed')
                ->whereDate('sold_at', '>=', $from)->whereDate('sold_at', '<=', $to)
                ->selectRaw('cashier_id, count(*) as sale_count, sum(total) as total_amount')
                ->groupBy('cashier_id')->get();
            $payments = DB::table('sale_payments')->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->where('sale_payments.shop_id', $shopId)->where('sales.status', 'completed')
                ->whereDate('sales.sold_at', '>=', $from)->whereDate('sales.sold_at', '<=', $to)
                ->select('sale_payments.method', DB::raw('sum(coalesce(sale_payments.base_amount, sale_payments.amount)) as total_amount'))
                ->groupBy('sale_payments.method')->get();
            foreach ($grouped as $g) {
                $rows[] = [$g->cashier?->name ?? '—', (int) $g->sale_count, (int) $g->total_amount];
            }
            foreach ($payments as $p) {
                $rows[] = ['Payment: '.$p->method, '', (int) $p->total_amount];
            }
        } elseif ($type === 'profit') {
            $title = 'Profit by product';
            $header = ['product', 'quantity', 'revenue', 'tax', 'cost', 'profit'];
            $moneyColumns = [2, 3, 4, 5];
            $sumColumns = [1, 2, 3, 4, 5];
            $items = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.shop_id', $shopId)->where('sales.status', 'completed')
                ->whereDate('sales.sold_at', '>=', $from)->whereDate('sales.sold_at', '<=', $to)
                ->select('sale_items.product_name', DB::raw('sum(sale_items.quantity) as qty'), DB::raw('sum(sale_items.line_total) as revenue'), DB::raw('sum(sale_items.tax) as tax'), DB::raw('sum(sale_items.cost_price * sale_items.quantity) as cost'))
                ->groupBy('sale_items.product_name')->orderByDesc('revenue')->get();
            foreach ($items as $i) {
                $rows[] = [$i->product_name, (float) $i->qty, (int) $i->revenue, (int) $i->tax, (int) $i->cost, (int) $i->revenue - (int) $i->tax - (int) $i->cost];
            }
        } elseif ($type === 'inventory') {
            $title = 'Inventory valuation';
            $header = ['product', 'sku', 'quantity', 'avg_cost', 'value'];
            $moneyColumns = [3, 4];
            $sumColumns = [2, 4];
            foreach (StockLevel::query()->with('product')->where('shop_id', $shopId)->get() as $l) {
                $rows[] = [$l->product?->name, $l->product?->sku, $l->quantity, $l->avg_cost, (int) round(((float) $l->quantity) * $l->avg_cost)];
            }
        } elseif ($type === 'lowstock') {
            $title = 'Low stock & reorder';
            $header = ['product', 'sku', 'quantity_on_hand', 'reorder_level'];
            $sumColumns = [2];
            foreach (Product::query()->with('stockLevel')->where('shop_id', $shopId)->where('is_active', true)
                ->whereHas('stockLevel', fn ($q) => $q->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level'))
                ->orderBy('name')->get() as $p) {
                $rows[] = [$p->name, $p->sku, (float) ($p->stockLevel?->quantity ?? 0), (float) $p->reorder_level];
            }
        } elseif ($type === 'debtors') {
            $title = 'Debtors (outstanding credit)';
            $header = ['customer', 'phone', 'balance', 'credit_limit'];
            $moneyColumns = [2, 3];
            $sumColumns = [2];
            foreach (Customer::query()->with('wallet')->where('shop_id', $shopId)->whereHas('wallet', fn ($q) => $q->where('balance', '<', 0))->get() as $c) {
                $rows[] = [$c->name, $c->phone, (int) ($c->wallet?->balance ?? 0), $c->credit_limit];
            }
        } elseif ($type === 'payables') {
            $title = 'Supplier payables';
            $header = ['bill_no', 'supplier', 'total', 'paid', 'due', 'due_date', 'status', 'currency'];
            $moneyColumns = [2, 3, 4];
            $sumColumns = [2, 3, 4];
            foreach (SupplierBill::query()->with('supplier')->where('shop_id', $shopId)->orderBy('due_date')->get() as $b) {
                $rows[] = [$b->bill_no, $b->supplier?->name, $b->total, $b->paid_amount, $b->due_amount, $b->due_date, $b->status, $b->currency];
            }
        } elseif ($type === 'shifts') {
            $title = 'Shift reconciliation';
            $header = ['cashier', 'status', 'opened_at', 'closed_at', 'opening_float', 'expected_cash', 'closing_counted', 'variance'];
            $moneyColumns = [4, 5, 6, 7];
            $sumColumns = [4, 5, 6, 7];
            foreach (Shift::query()->with('cashier')->where('shop_id', $shopId)
                ->whereDate('opened_at', '>=', $from)->whereDate('opened_at', '<=', $to)->orderBy('opened_at')->get() as $s) {
                $variance = $s->closing_counted !== null && $s->expected_cash !== null ? (int) $s->closing_counted - (int) $s->expected_cash : '';
                $rows[] = [$s->cashier?->name, $s->status, $s->opened_at, $s->closed_at, $s->opening_float, $s->expected_cash, $s->closing_counted, $variance];
            }
        } elseif ($type === 'movements') {
            $title = 'Stock movements';
            $header = ['date', 'product', 'type', 'quantity', 'unit_cost', 'value'];
            $moneyColumns = [4, 5];
            $sumColumns = [3, 5];
            foreach (StockMovement::query()->with('product')->where('shop_id', $shopId)
                ->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->orderBy('created_at')->get() as $m) {
                $rows[] = [$m->created_at, $m->product?->name, $m->type, (float) $m->quantity, $m->unit_cost, (int) round(((float) $m->quantity) * $m->unit_cost)];
            }
        } else {
            abort(404);
        }

        $totals = array_fill(0, count($header), '');
        if ($rows !== [] && $sumColumns !== []) {
            $totals[0] = 'Grand total';
            foreach ($sumColumns as $col) {
                $totals[$col] = array_sum(array_map(fn ($r) => is_numeric($r[$col] ?? null) ? (float) $r[$col] : 0, $rows));
                if (in_array($col, $moneyColumns, true)) {
                    $totals[$col] = (int) round((float) $totals[$col]);
                }
            }
        }

        return [
            'title' => $title,
            'header' => $header,
            'rows' => $rows,
            'totals' => $totals,
            'money_columns' => $moneyColumns,
            'currency_symbol' => $shop->currency_symbol,
            'from' => $from,
            'to' => $to,
        ];
    }
}
