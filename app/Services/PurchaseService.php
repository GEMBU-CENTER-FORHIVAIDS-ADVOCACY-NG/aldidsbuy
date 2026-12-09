<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Audit;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(private StockService $stock, private PayableService $payables) {}

    public function createPo(int $shopId, Supplier|int $supplier, array $items, User $user, array $options = []): PurchaseOrder
    {
        return DB::transaction(function () use ($shopId, $supplier, $items, $user, $options) {
            $supplier = $supplier instanceof Supplier ? $supplier : Supplier::withoutGlobalScope('shop')->where('shop_id', $shopId)->findOrFail($supplier);
            $poNumber = $options['po_number'] ?? 'PO-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $total = 0;
            foreach ($items as $item) {
                $total += (int) round(((float) $item['quantity']) * (int) ($item['unit_cost'] ?? 0));
            }
            $currency = $options['currency'] ?? $supplier->shop->currency_code ?? 'NGN';

            $po = PurchaseOrder::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId, 'supplier_id' => $supplier->id, 'po_number' => $poNumber,
                'status' => $options['status'] ?? 'draft',
                'expected_at' => $options['expected_at'] ?? null,
                'total' => $total, 'currency' => $currency,
                'exchange_rate_micro' => $options['exchange_rate_micro'] ?? null,
                'base_total' => $options['base_total'] ?? $total,
                'notes' => $options['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($items as $item) {
                $po->purchaseOrderItems()->withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'], 'quantity_received' => 0,
                    'unit_cost' => (int) ($item['unit_cost'] ?? 0),
                ]);
            }
            Audit::log('purchase_order.created', $po, $user, $po->shop, ['total' => $total]);

            return $po;
        });
    }

    /**
     * Receive goods (full or partial): stock in via ledger, optional cost
     * update, and a supplier bill for the received value (Phase 8.1).
     *
     * @param  array  $items  [{purchase_order_item_id|product_id, quantity}]
     */
    public function receive(PurchaseOrder $po, array $items, User $user, bool $updateCost = true): GoodsReceipt
    {
        return DB::transaction(function () use ($po, $items, $user, $updateCost) {
            $po = PurchaseOrder::withoutGlobalScope('shop')->whereKey($po->id)->lockForUpdate()->firstOrFail();
            if ($po->status === 'cancelled') {
                throw new DomainException('Cannot receive against a cancelled purchase order.');
            }
            $receipt = GoodsReceipt::withoutGlobalScope('shop')->create([
                'shop_id' => $po->shop_id, 'purchase_order_id' => $po->id, 'status' => 'received', 'received_by' => $user->id,
            ]);

            $receivedValue = 0;
            foreach ($items as $item) {
                $qty = (float) ($item['quantity'] ?? 0);
                if ($qty <= 0) {
                    throw ValidationException::withMessages(['items' => 'Received quantity must be positive.']);
                }
                $poItem = $po->purchaseOrderItems()->withoutGlobalScope('shop')
                    ->when($item['purchase_order_item_id'] ?? null, fn ($q) => $q->whereKey($item['purchase_order_item_id']))
                    ->when(empty($item['purchase_order_item_id']), fn ($q) => $q->where('product_id', $item['product_id']))
                    ->first();
                if (! $poItem) {
                    throw ValidationException::withMessages(['items' => 'Item not on purchase order.']);
                }
                $remaining = (float) $poItem->quantity - (float) $poItem->quantity_received;
                if ($qty > $remaining + 0.0005) {
                    throw ValidationException::withMessages(['items' => "Cannot receive {$qty}; only {$remaining} outstanding."]);
                }
                $product = Product::withoutGlobalScope('shop')->withTrashed()->findOrFail($poItem->product_id);
                $this->stock->apply($po->shop_id, $product, $qty, 'purchase', (int) $poItem->unit_cost, $receipt, $user, "PO {$po->po_number}");
                if ($updateCost) {
                    $product->forceFill(['cost_price' => (int) $poItem->unit_cost])->save();
                }
                $poItem->forceFill(['quantity_received' => (float) $poItem->quantity_received + $qty])->save();
                $receivedValue += (int) round($qty * (int) $poItem->unit_cost);
            }

            $allReceived = $po->purchaseOrderItems()->withoutGlobalScope('shop')->get()
                ->every(fn ($i) => (float) $i->quantity_received >= (float) $i->quantity - 0.0005);
            $po->forceFill(['status' => $allReceived ? 'received' : 'ordered'])->save();

            if ($receivedValue > 0) {
                $this->payables->createBillFromReceipt($po, $receipt, $receivedValue, $user);
            }
            Audit::log('purchase_order.received', $receipt, $user, $po->shop, ['po_number' => $po->po_number, 'value' => $receivedValue]);

            return $receipt;
        });
    }
}
