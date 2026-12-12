<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\MessageLog;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\CurrencyService;
use App\Services\MessageService;
use App\Services\PayableService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase8Test extends TestCase
{
    use RefreshDatabase;

    private function bill($team, $supplier, int $total, string $due): SupplierBill
    {
        return SupplierBill::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'supplier_id' => $supplier->id,
            'bill_no' => 'BILL-'.uniqid(), 'total' => $total, 'paid_amount' => 0, 'due_amount' => $total,
            'due_date' => $due, 'status' => 'unpaid', 'currency' => 'NGN', 'base_total' => $total,
        ]);
    }

    public function test_supplier_payment_allocates_oldest_first_and_leaves_an_advance(): void
    {
        [$user, $team] = $this->makeShopUser();
        $supplier = Supplier::withoutGlobalScope('shop')->create(['shop_id' => $team->id, 'name' => 'Pay Co']);
        $old = $this->bill($team, $supplier, 100_00, '2026-01-01');
        $new = $this->bill($team, $supplier, 100_00, '2026-02-01');

        app(PayableService::class)->recordPayment($team->id, $supplier, 150_00, $user, [], 'cash');

        $this->assertSame('paid', $old->fresh()->status);
        $this->assertSame(0, (int) $old->fresh()->due_amount);
        $this->assertSame(50_00, (int) $new->fresh()->due_amount);
        $this->assertSame('partial', $new->fresh()->status);

        // Overpayment becomes an advance (no allocation against non-existent due).
        app(PayableService::class)->recordPayment($team->id, $supplier, 300_00, $user, [], 'transfer');
        $this->assertSame('paid', $new->fresh()->status);
        $this->assertSame(0, (int) $new->fresh()->due_amount);
    }

    public function test_credit_note_reduces_outstanding_bills(): void
    {
        [$user, $team] = $this->makeShopUser();
        $supplier = Supplier::withoutGlobalScope('shop')->create(['shop_id' => $team->id, 'name' => 'Return Co']);
        $bill = $this->bill($team, $supplier, 200_00, '2026-03-01');

        app(PayableService::class)->applyCreditNote($team->id, $supplier, 80_00, $user);

        $this->assertSame(120_00, (int) $bill->fresh()->total);
        $this->assertSame(120_00, (int) $bill->fresh()->due_amount);
    }

    public function test_currency_conversion_with_stored_rate_and_inverse(): void
    {
        [$user, $team] = $this->makeShopUser();
        ExchangeRate::query()->create([
            'shop_id' => $team->id, 'from_currency' => 'USD', 'to_currency' => 'NGN',
            'rate_micro' => 1500_000_000, 'effective_date' => today(), 'source' => 'manual',
        ]);
        $currencies = app(CurrencyService::class);

        // $100.00 (10000 cents) at 1500 NGN/USD = ₦150,000.00 = 15,000,000 kobo.
        $this->assertSame(15_000_000, $currencies->convert(100_00, 'USD', 'NGN', $team->id));
        $this->assertSame(100_00, $currencies->convert(15_000_000, 'NGN', 'USD', $team->id));
    }

    public function test_foreign_currency_pos_payment_stores_rate_and_base_amount(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, ['selling_price' => 150_00], 3);

        $result = app(SaleService::class)->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [[
                'method' => 'cash', 'amount' => 10, // $0.10
                'currency' => 'USD', 'exchange_rate_micro' => 1500_000_000,
            ]],
        ], $user);

        $payment = $result['sale']->salePayments()->withoutGlobalScope('shop')->first();
        $this->assertSame(150_00, (int) $payment->base_amount); // $0.10 × 1500 = ₦150
        $this->assertSame(1500_000_000, (int) $payment->exchange_rate_micro);
        $this->assertSame('completed', $result['sale']->status);
    }

    public function test_opt_out_is_always_respected_and_opted_in_customer_receives_message(): void
    {
        [$user, $team] = $this->makeShopUser();
        $optedOut = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'Opted Out', 'phone' => '+2348044444444',
            'credit_limit' => 0, 'sms_opt_in' => false, 'whatsapp_opt_in' => false,
        ]);
        $optedIn = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'Opted In', 'phone' => '+2348055555555',
            'credit_limit' => 0, 'sms_opt_in' => true, 'whatsapp_opt_in' => true,
        ]);
        $messages = app(MessageService::class);

        $skipped = $messages->send($team->id, $optedOut, 'sms', 'receipt', ['invoice' => 'INV-1']);
        $this->assertSame('skipped', $skipped->status);
        $this->assertStringContainsString('opted out', $skipped->error);

        $sent = $messages->send($team->id, $optedIn, 'sms', 'receipt', ['invoice' => 'INV-1']);
        $this->assertSame('sent', $sent->status);
        $this->assertSame(2, MessageLog::withoutGlobalScope('shop')->count());
    }

    public function test_report_pdf_and_csv_exports_for_all_sections(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, ['selling_price' => 150_00], 10);
        app(SaleService::class)->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 300_00]],
        ], $user);
        $this->makeProduct($team, ['name' => 'LowStockWidget', 'reorder_level' => 50], 1);

        foreach (['sales', 'profit', 'inventory', 'lowstock', 'debtors', 'payables', 'shifts', 'movements', 'cashiers'] as $type) {
            $pdf = $this->actingAs($user)->get("/reports/export/{$type}/pdf")->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), "PDF export failed for {$type}");
            $this->actingAs($user)->get("/reports/export/{$type}")->assertOk();
        }

        // Date filter must scope the exports (CSV shows no rows outside the range).
        $futureCsv = $this->actingAs($user)->get('/reports/export/sales?from=2999-01-01&to=2999-01-31')->assertOk();
        $this->assertStringNotContainsString('INV-', $futureCsv->streamedContent());
        $futurePdf = $this->actingAs($user)->get('/reports/export/sales/pdf?from=2999-01-01&to=2999-01-31')->assertOk();
        $this->assertStringStartsWith('%PDF', $futurePdf->getContent());
        $todayCsv = $this->actingAs($user)->get('/reports/export/sales?from='.now()->toDateString().'&to='.now()->toDateString())->assertOk();
        $this->assertStringContainsString('INV-', $todayCsv->streamedContent());

        $lowstock = $this->actingAs($user)->get('/reports/export/lowstock');
        $this->assertStringContainsString('LowStockWidget', $lowstock->streamedContent());
    }

    public function test_labels_page_is_paginated_and_searchable(): void
    {
        [$user, $team] = $this->makeShopUser();
        for ($i = 1; $i <= 25; $i++) {
            $this->makeProduct($team, ['name' => sprintf('LabelItem%02d', $i)]);
        }

        $page1 = $this->actingAs($user)->get('/labels')->assertOk()->viewData('page');
        $this->assertSame(20, count($page1['props']['products']['data']));
        $this->assertSame(25, $page1['props']['products']['total']);
        $this->assertSame(2, $page1['props']['products']['last_page']);

        $page2 = $this->actingAs($user)->get('/labels?page=2')->assertOk()->viewData('page');
        $this->assertSame(5, count($page2['props']['products']['data']));
        $this->assertSame(2, $page2['props']['products']['current_page']);

        $search = $this->actingAs($user)->get('/labels?search=LabelItem05')->assertOk()->viewData('page');
        $this->assertSame(1, $search['props']['products']['total']);

        // Bulk print from a goods receipt preselects quantities.
        $first = \App\Models\Product::query()->where('shop_id', $team->id)->orderBy('name')->first();
        $bulk = $this->actingAs($user)->get('/labels?items='.$first->id.':7')->assertOk()->viewData('page');
        $this->assertCount(1, $bulk['props']['initialSelection']);
        $this->assertSame(7, $bulk['props']['initialSelection'][0]['qty']);
        $this->assertSame($first->id, $bulk['props']['initialSelection'][0]['product']['id']);
    }

    public function test_dashboard_kpis_and_chart_data(): void
    {
        [$user, $team] = $this->makeShopUser();
        $category = Category::withoutGlobalScope('shop')->create(['shop_id' => $team->id, 'name' => 'Groceries']);
        $product = $this->makeProduct($team, ['category_id' => $category->id, 'selling_price' => 150_00], 10);
        app(SaleService::class)->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 300_00]],
        ], $user);

        $page = $this->actingAs($user)->get('/dashboard')->assertOk()->viewData('page');
        $props = $page['props'];
        $this->assertSame(300_00, $props['stats']['today_sales']);
        $this->assertSame(300_00, $props['stats']['avg_basket']);
        $this->assertSame(300_00, $props['stats']['sales_7d']);
        $this->assertCount(14, $props['series']);
        $today = collect($props['series'])->firstWhere('day', now()->toDateString());
        $this->assertSame(300_00, (int) $today['total']);
        $this->assertSame('cash', $props['paymentBreakdown'][0]['method']);
        $this->assertSame(300_00, (int) $props['paymentBreakdown'][0]['total']);
        $this->assertSame('Groceries', $props['stockByCategory'][0]['label']);
        $this->assertGreaterThan(0, $props['stockByCategory'][0]['value']);
    }

    public function test_labels_and_payables_pages_load(): void
    {
        [$user, $team] = $this->makeShopUser();
        $this->makeProduct($team, ['barcode' => '1234567890128']);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/labels')->assertOk();
        $this->actingAs($user)->get('/payables')->assertOk();
        $this->actingAs($user)->get('/messages')->assertOk();
        $this->actingAs($user)->get('/currencies')->assertOk();
        $this->actingAs($user)->get('/audit')->assertOk();
    }
}
