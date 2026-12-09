<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayableService
{
    /** A bill is raised automatically when goods are received. Base total = shop currency. */
    public function createBillFromReceipt(PurchaseOrder $po, GoodsReceipt $receipt, int $receivedValueBase, User $user): SupplierBill
    {
        $shop = $po->shop;
        $supplier = Supplier::withoutGlobalScope('shop')->findOrFail($po->supplier_id);
        $billNo = 'BILL-'.$po->po_number.'-'.str_pad((string) ($po->bills()->withoutGlobalScope('shop')->count() + $receipt->id % 1000), 3, '0', STR_PAD_LEFT);
        // Values are stored in shop base currency when PO currency == base; otherwise keep PO currency total + base_total.
        $total = $po->currency === ($shop?->currency_code ?? 'NGN') ? $receivedValueBase : $receivedValueBase;

        $bill = SupplierBill::withoutGlobalScope('shop')->create([
            'shop_id' => $po->shop_id, 'supplier_id' => $supplier->id, 'purchase_order_id' => $po->id,
            'bill_no' => $billNo, 'total' => $total, 'paid_amount' => 0, 'due_amount' => $total,
            'due_date' => now()->addDays((int) $supplier->payment_terms_days)->toDateString(),
            'status' => 'unpaid', 'currency' => $po->currency,
            'exchange_rate_micro' => $po->exchange_rate_micro, 'base_total' => $receivedValueBase,
        ]);
        Audit::log('supplier_bill.created', $bill, $user, $shop, ['total' => $total]);

        return $bill;
    }

    /**
     * Record a payment and allocate it (oldest bills first unless $allocations given).
     * Unallocated remainder is an advance (payment row with no allocations).
     */
    public function recordPayment(int $shopId, Supplier|int $supplier, int $amount, User $user, array $allocations = [], string $method = 'cash', ?string $reference = null, ?string $note = null, array $currencyData = []): SupplierPayment
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Payment amount must be positive.']);
        }

        return DB::transaction(function () use ($shopId, $supplier, $amount, $user, $allocations, $method, $reference, $note, $currencyData) {
            $supplier = $supplier instanceof Supplier ? $supplier : Supplier::withoutGlobalScope('shop')->where('shop_id', $shopId)->findOrFail($supplier);

            $payment = SupplierPayment::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'supplier_id' => $supplier->id, 'amount' => $amount,
                'method' => $method, 'reference' => $reference, 'note' => $note,
                'currency' => $currencyData['currency'] ?? 'NGN',
                'exchange_rate_micro' => $currencyData['exchange_rate_micro'] ?? null,
                'base_amount' => $currencyData['base_amount'] ?? $amount,
                'paid_at' => now(), 'user_id' => $user->id,
            ]);

            if (empty($allocations)) {
                $remaining = $amount;
                $bills = SupplierBill::withoutGlobalScope('shop')->where('supplier_id', $supplier->id)
                    ->where('due_amount', '>', 0)->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')
                    ->lockForUpdate()->get();
                foreach ($bills as $bill) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $apply = min($remaining, (int) $bill->due_amount);
                    $allocations[] = ['bill' => $bill, 'amount' => $apply];
                    $remaining -= $apply;
                }
            } else {
                $resolved = [];
                foreach ($allocations as $a) {
                    $bill = $a['bill'] instanceof SupplierBill ? $a['bill']
                        : SupplierBill::withoutGlobalScope('shop')->whereKey($a['bill_id'])->lockForUpdate()->firstOrFail();
                    $resolved[] = ['bill' => $bill, 'amount' => (int) $a['amount']];
                }
                $allocations = $resolved;
            }

            $allocatedTotal = 0;
            foreach ($allocations as $a) {
                $bill = $a['bill'];
                $apply = min((int) $a['amount'], (int) $bill->due_amount);
                if ($apply <= 0) {
                    continue;
                }
                $payment->allocations()->withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'supplier_bill_id' => $bill->id, 'amount' => $apply,
                ]);
                $bill->forceFill([
                    'paid_amount' => (int) $bill->paid_amount + $apply,
                    'due_amount' => (int) $bill->due_amount - $apply,
                    'status' => ((int) $bill->due_amount - $apply) <= 0 ? 'paid' : 'partial',
                ])->save();
                $allocatedTotal += $apply;
            }

            Audit::log('supplier_payment.recorded', $payment, $user, $supplier->shop, ['amount' => $amount, 'allocated' => $allocatedTotal]);

            return $payment;
        });
    }

    /** Credit note from a purchase return: reduces oldest outstanding bills. */
    public function applyCreditNote(int $shopId, Supplier|int $supplier, int $amount, User $user, ?int $purchaseOrderId = null, ?string $note = null): SupplierReturn
    {
        return DB::transaction(function () use ($shopId, $supplier, $amount, $user, $purchaseOrderId, $note) {
            $supplier = $supplier instanceof Supplier ? $supplier : Supplier::withoutGlobalScope('shop')->where('shop_id', $shopId)->findOrFail($supplier);
            $credit = SupplierReturn::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'supplier_id' => $supplier->id, 'purchase_order_id' => $purchaseOrderId,
                'total' => $amount, 'note' => $note, 'created_by' => $user->id,
            ]);
            $remaining = $amount;
            $bills = SupplierBill::withoutGlobalScope('shop')->where('supplier_id', $supplier->id)
                ->where('due_amount', '>', 0)->orderBy('due_date')->lockForUpdate()->get();
            foreach ($bills as $bill) {
                if ($remaining <= 0) {
                    break;
                }
                $apply = min($remaining, (int) $bill->due_amount);
                $bill->forceFill([
                    'total' => (int) $bill->total - $apply,
                    'due_amount' => (int) $bill->due_amount - $apply,
                    'status' => ((int) $bill->due_amount - $apply) <= 0 ? 'paid' : ((int) $bill->paid_amount > 0 ? 'partial' : 'unpaid'),
                ])->save();
                $remaining -= $apply;
            }
            Audit::log('supplier_credit_note', $credit, $user, $supplier->shop, ['amount' => $amount]);

            return $credit;
        });
    }

    public function refreshOverdue(int $shopId): int
    {
        return SupplierBill::withoutGlobalScope('shop')->where('shop_id', $shopId)
            ->where('status', '!=', 'paid')->whereDate('due_date', '<', now()->toDateString())
            ->update(['status' => 'overdue']);
    }
}
