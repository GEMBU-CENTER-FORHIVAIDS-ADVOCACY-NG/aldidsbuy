<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockLevel;
use App\Models\Team;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Audit;
use App\Support\Money;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private StockService $stock,
        private WalletService $wallets,
        private CurrencyService $currencies,
    ) {}

    /**
     * Create a sale in ONE transaction: validate -> price/tax -> deduct stock ->
     * record payments -> update wallet -> assign invoice number. Any failure
     * rolls everything back. Safe to retry with the same idempotency key.
     *
     * $data: customer_id?, items[{product_id,quantity,unit_price?,discount?,discount_bps?}],
     *        payments[{method,amount,reference?,currency?}], discount (cart, minor),
     *        status (completed|held), idempotency_key?, shift_id?, allow_credit_override?
     *
     * @return array{sale: Sale, change: int}
     */
    public function create(int $shopId, array $data, User $cashier): array
    {
        return DB::transaction(function () use ($shopId, $data, $cashier) {
            if (! empty($data['idempotency_key'])) {
                $existing = Sale::withoutGlobalScope('shop')
                    ->where('shop_id', $shopId)->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    return ['sale' => $existing, 'change' => 0];
                }
            }

            $shop = Team::whereKey($shopId)->lockForUpdate()->firstOrFail();
            $status = $data['status'] ?? 'completed';
            $customer = ! empty($data['customer_id'])
                ? Customer::withoutGlobalScope('shop')->where('shop_id', $shopId)->find($data['customer_id'])
                : null;
            if (! empty($data['customer_id']) && ! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Customer not found in this shop.']);
            }

            $lines = $this->priceLines($shop, $data['items'] ?? [], (int) ($data['discount'] ?? 0));

            $sale = Sale::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId,
                'customer_id' => $customer?->id,
                'cashier_id' => $cashier->id,
                'shift_id' => $data['shift_id'] ?? null,
                'subtotal' => $lines['subtotal'],
                'discount' => $lines['discount'],
                'tax' => $lines['tax'],
                'total' => $lines['total'],
                'paid_amount' => 0,
                'due_amount' => $status === 'held' ? 0 : $lines['total'],
                'status' => $status,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'currency' => $shop->currency_code,
                'sold_at' => $status === 'held' ? null : now(),
            ]);

            foreach ($lines['items'] as $line) {
                SaleItem::withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'sale_id' => $sale->id,
                    'product_id' => $line['product']->id, 'product_name' => $line['name_snapshot'],
                    'variant_id' => $line['variant_id'], 'variant_name' => $line['variant_name'],
                    'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'],
                    'cost_price' => $line['cost_price'], 'discount' => $line['discount'],
                    'tax' => $line['tax'], 'line_total' => $line['line_total'],
                ]);
            }

            if ($status === 'held') {
                Audit::log('sale.held', $sale, $cashier, $shop, ['total' => $sale->total]);

                return ['sale' => $sale, 'change' => 0];
            }

            $change = $this->finalize($shop, $sale, $customer, $data['payments'] ?? [], $cashier, (bool) ($data['allow_credit_override'] ?? false));

            return ['sale' => $sale->refresh(), 'change' => $change];
        });
    }

    /** Complete a held/draft sale, deducting stock and applying payments. */
    public function completeHeld(Sale $sale, array $payments, User $cashier, bool $allowCreditOverride = false): array
    {
        return DB::transaction(function () use ($sale, $payments, $cashier, $allowCreditOverride) {
            $locked = Sale::withoutGlobalScope('shop')->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['held', 'draft'], true)) {
                throw new DomainException('Only a held sale can be completed.');
            }
            $shop = Team::whereKey($locked->shop_id)->lockForUpdate()->firstOrFail();
            $customer = $locked->customer_id
                ? Customer::withoutGlobalScope('shop')->find($locked->customer_id) : null;
            $locked->forceFill(['status' => 'completed', 'sold_at' => now()])->save();
            $change = $this->finalize($shop, $locked, $customer, $payments, $cashier, $allowCreditOverride);

            return ['sale' => $locked->refresh(), 'change' => $change];
        });
    }

    /** @return int change due in shop currency minor units */
    private function finalize(Team $shop, Sale $sale, ?Customer $customer, array $payments, User $cashier, bool $allowCreditOverride): int
    {
        // Invoice number: sequential, gap-free per shop (shop row locked by caller tx).
        if (! $sale->invoice_no) {
            $shop->forceFill(['invoice_counter' => (int) $shop->invoice_counter + 1])->save();
            $sale->forceFill(['invoice_no' => 'INV-'.str_pad((string) $shop->invoice_counter, 6, '0', STR_PAD_LEFT)])->save();
        }

        // Deduct stock (throws -> whole checkout rolls back).
        foreach ($sale->saleItems()->withoutGlobalScope('shop')->get() as $item) {
            $product = Product::withoutGlobalScope('shop')->withTrashed()->findOrFail($item->product_id);
            if ($product->track_stock) {
                $this->stock->apply($shop->id, $product, -(float) $item->quantity, 'sale', (int) $item->cost_price, $sale, $cashier, "Invoice {$sale->invoice_no}");
            }
        }

        $remaining = (int) $sale->total;
        $due = 0;
        $change = 0;
        $enabled = $shop->enabledPaymentMethods();

        foreach ($payments as $payment) {
            $method = $payment['method'] ?? 'cash';
            if (! in_array($method, $enabled, true)) {
                throw ValidationException::withMessages(['payments' => "Payment method {$method} is not enabled for this shop."]);
            }
            $amount = (int) ($payment['amount'] ?? 0);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['payments' => 'Payment amounts must be positive.']);
            }

            $currency = $payment['currency'] ?? $shop->currency_code;
            $rateMicro = (int) ($payment['exchange_rate_micro'] ?? 0) ?: null;
            $baseAmount = $amount;
            if ($currency !== $shop->currency_code && in_array($method, ['cash', 'card', 'transfer'], true)) {
                if (! $rateMicro) {
                    $converted = $this->currencies->convertWithRate($amount, $currency, $shop->currency_code, $shop->id);
                    $baseAmount = $converted['base_amount'];
                    $rateMicro = $converted['exchange_rate_micro'];
                } else {
                    $baseAmount = Money::divRound($amount * $rateMicro, 1_000_000);
                }
            }

            $applied = min($baseAmount, $remaining);
            if ($applied <= 0) {
                continue;
            }
            $appliedForeign = $currency !== $shop->currency_code && $rateMicro
                ? Money::divRound($applied * 1_000_000, $rateMicro) : $applied;
            if ($baseAmount > $applied) {
                $change += $baseAmount - $applied;
            }

            if ($method === 'wallet') {
                if (! $customer) {
                    throw ValidationException::withMessages(['payments' => 'A customer is required for wallet payments.']);
                }
                $this->wallets->debitForSale($shop->id, $customer, $applied, 'sale_payment', $sale, $cashier, "Invoice {$sale->invoice_no}", $allowCreditOverride);
            } elseif ($method === 'credit') {
                if (! $customer) {
                    throw ValidationException::withMessages(['payments' => 'A customer is required for credit sales.']);
                }
                $this->wallets->debitForSale($shop->id, $customer, $applied, 'credit_sale', $sale, $cashier, "Invoice {$sale->invoice_no}", $allowCreditOverride);
                $due += $applied;
            }

            $sale->salePayments()->withoutGlobalScope('shop')->create([
                'shop_id' => $shop->id, 'method' => $method, 'amount' => $appliedForeign,
                'reference' => $payment['reference'] ?? null, 'currency' => $currency,
                'exchange_rate_micro' => $rateMicro, 'base_amount' => $applied,
            ]);
            $remaining -= $applied;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages(['payments' => "Payments short by {$remaining} minor units. Add cash/card/wallet/credit to cover the total."]);
        }

        $sale->forceFill([
            'status' => 'completed',
            'paid_amount' => (int) $sale->total - $due,
            'due_amount' => $due,
            'base_total' => (int) $sale->total,
            'sold_at' => $sale->sold_at ?? now(),
        ])->save();

        Audit::log('sale.completed', $sale, $cashier, $shop, ['total' => $sale->total, 'due' => $due, 'invoice_no' => $sale->invoice_no]);

        return $change;
    }

    private function priceLines(Team $shop, array $items, int $cartDiscount): array
    {
        if (empty($items)) {
            throw ValidationException::withMessages(['items' => 'A sale needs at least one item.']);
        }
        $ids = array_map(fn ($i) => (int) ($i['product_id'] ?? 0), $items);
        $products = Product::withoutGlobalScope('shop')->withTrashed()
            ->where('shop_id', $shop->id)->whereIn('id', $ids)->get()->keyBy('id');
        $levels = StockLevel::withoutGlobalScope('shop')->where('shop_id', $shop->id)
            ->whereIn('product_id', $ids)->get()->keyBy('product_id');
        $variantIds = array_map(fn ($i) => (int) ($i['variant_id'] ?? 0), $items);
        $variants = ProductVariant::withoutGlobalScope('shop')
            ->where('shop_id', $shop->id)->whereIn('id', array_filter($variantIds))->get()->keyBy('id');
        $priceTiers = PriceTier::withoutGlobalScope('shop')
            ->where('shop_id', $shop->id)->whereIn('product_id', $ids)->get()
            ->groupBy('product_id');

        $lines = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $product = $products->get((int) ($item['product_id'] ?? 0));
            if (! $product) {
                throw ValidationException::withMessages(['items' => 'A product does not belong to this shop.']);
            }
            $qty = (float) ($item['quantity'] ?? 0);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['items' => "Quantity for {$product->name} must be positive."]);
            }
            $variant = ! empty($item['variant_id']) ? $variants->get((int) $item['variant_id']) : null;
            if (! empty($item['variant_id']) && (! $variant || (int) $variant->product_id !== (int) $product->id)) {
                throw ValidationException::withMessages(['items' => "Variant does not belong to {$product->name}."]);
            }

            if (isset($item['unit_price'])) {
                $unitPrice = (int) $item['unit_price'];
            } elseif ($variant) {
                $unitPrice = (int) $variant->selling_price;
            } else {
                // Price tiers: highest tier whose minimum quantity is met wins.
                $tier = ($priceTiers->get($product->id) ?? collect())
                    ->filter(fn ($t) => (float) $t->min_quantity <= $qty)
                    ->sortByDesc('min_quantity')->first();
                $unitPrice = $tier ? (int) $tier->price : (int) $product->selling_price;
            }
            $gross = Money::divRound((int) round($qty * 1000) * $unitPrice, 1000);
            $lineDiscount = isset($item['discount']) ? (int) $item['discount']
                : (isset($item['discount_bps']) ? Money::percent($gross, (int) $item['discount_bps']) : 0);
            $lineDiscount = min($lineDiscount, $gross);
            $subtotal += $gross;
            $lines[] = [
                'product' => $product, 'quantity' => $qty, 'unit_price' => $unitPrice,
                'variant_id' => $variant?->id, 'variant_name' => $variant?->name,
                'name_snapshot' => $variant ? $product->name.' — '.$variant->name : $product->name,
                'cost_price' => $variant && (int) $variant->cost_price > 0
                    ? (int) $variant->cost_price
                    : (int) ($levels->get($product->id)?->avg_cost ?? $product->cost_price),
                'gross' => $gross, 'discount' => $lineDiscount, 'net' => $gross - $lineDiscount,
            ];
        }

        // Allocate cart-level discount proportionally (remainder to last line).
        $netTotal = array_sum(array_column($lines, 'net'));
        $cartDiscount = min(max($cartDiscount, 0), $netTotal);
        if ($cartDiscount > 0 && $netTotal > 0) {
            $allocated = 0;
            foreach ($lines as $idx => $line) {
                $share = $idx === array_key_last($lines)
                    ? $cartDiscount - $allocated
                    : intdiv($cartDiscount * $line['net'], $netTotal);
                $allocated += $share;
                $lines[$idx]['discount'] += $share;
                $lines[$idx]['net'] -= $share;
            }
        }

        $taxTotal = 0;
        $total = 0;
        $discountTotal = 0;
        foreach ($lines as $idx => $line) {
            $bps = (int) $line['product']->tax_rate_bps;
            if ($shop->tax_inclusive) {
                $tax = Money::taxInclusivePortion($line['net'], $bps);
                $lineTotal = $line['net'];
            } else {
                $tax = Money::percent($line['net'], $bps);
                $lineTotal = $line['net'] + $tax;
            }
            $lines[$idx]['tax'] = $tax;
            $lines[$idx]['line_total'] = $lineTotal;
            $taxTotal += $tax;
            $total += $lineTotal;
            $discountTotal += $line['discount'];
        }

        return ['items' => $lines, 'subtotal' => $subtotal, 'discount' => $discountTotal, 'tax' => $taxTotal, 'total' => $total];
    }

    public function void(Sale $sale, User $user, ?string $reason = null): Sale
    {
        return DB::transaction(function () use ($sale, $user, $reason) {
            $sale = Sale::withoutGlobalScope('shop')->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status === 'void') {
                throw new DomainException('Sale is already void.');
            }
            $shop = Team::find($sale->shop_id);

            if ($sale->status === 'completed' || $sale->status === 'refunded') {
                foreach ($sale->saleItems()->withoutGlobalScope('shop')->get() as $item) {
                    $product = Product::withoutGlobalScope('shop')->withTrashed()->find($item->product_id);
                    if ($product?->track_stock) {
                        $this->stock->apply($sale->shop_id, $product, (float) $item->quantity, 'sale_return', (int) $item->cost_price, $sale, $user, 'Void sale '.($reason ?? ''));
                    }
                }
                $txs = WalletTransaction::withoutGlobalScope('shop')
                    ->where('shop_id', $sale->shop_id)->where('reference_type', $sale->getMorphClass())
                    ->where('reference_id', $sale->id)->whereIn('type', ['sale_payment', 'credit_sale'])->get();
                foreach ($txs as $tx) {
                    $this->wallets->reverse($tx, $user, 'Void sale '.$sale->invoice_no);
                }
            }

            $sale->forceFill(['status' => 'void'])->save();
            Audit::log('sale.void', $sale, $user, $shop, ['reason' => $reason, 'invoice_no' => $sale->invoice_no]);

            return $sale;
        });
    }

    /**
     * @param  array  $items  [{product_id, quantity, amount?}]
     */
    public function returnSale(Sale $sale, array $items, string $refundMethod, bool $restock, User $user, ?string $reason = null): SaleReturn
    {
        return DB::transaction(function () use ($sale, $items, $refundMethod, $restock, $user, $reason) {
            $sale = Sale::withoutGlobalScope('shop')->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (! in_array($sale->status, ['completed', 'refunded'], true)) {
                throw new DomainException('Only completed sales can be returned.');
            }
            $refundToWallet = $refundMethod === 'wallet';
            if ($refundToWallet && ! $sale->customer_id) {
                throw ValidationException::withMessages(['refund_method' => 'Walk-in sales cannot refund to a wallet.']);
            }

            $return = SaleReturn::withoutGlobalScope('shop')->create([
                'shop_id' => $sale->shop_id, 'sale_id' => $sale->id, 'reason' => $reason,
                'total' => 0, 'refund_method' => $refundMethod, 'restock' => $restock, 'processed_by' => $user->id,
            ]);

            $total = 0;
            foreach ($items as $item) {
                $qty = (float) ($item['quantity'] ?? 0);
                if ($qty <= 0) {
                    throw ValidationException::withMessages(['items' => 'Return quantity must be positive.']);
                }
                $saleItem = $sale->saleItems()->withoutGlobalScope('shop')
                    ->where('product_id', $item['product_id'])->first();
                if (! $saleItem) {
                    throw ValidationException::withMessages(['items' => 'Product was not on this sale.']);
                }
                $alreadyReturned = (float) SaleReturnItem::withoutGlobalScope('shop')
                    ->whereHas('saleReturn', fn ($q) => $q->where('sale_id', $sale->id))
                    ->where('product_id', $item['product_id'])->sum('quantity');
                if ($qty + $alreadyReturned > (float) $saleItem->quantity + 0.0005) {
                    throw ValidationException::withMessages(['items' => "Return quantity exceeds sold quantity for {$saleItem->product_name}."]);
                }
                $amount = isset($item['amount']) ? (int) $item['amount']
                    : Money::divRound((int) round($qty * 1000) * (int) $saleItem->line_total, (int) round(((float) $saleItem->quantity) * 1000));
                $total += $amount;

                SaleReturnItem::withoutGlobalScope('shop')->create([
                    'shop_id' => $sale->shop_id, 'sale_return_id' => $return->id,
                    'product_id' => $item['product_id'], 'quantity' => $qty, 'amount' => $amount,
                ]);

                if ($restock) {
                    $product = Product::withoutGlobalScope('shop')->withTrashed()->find($item['product_id']);
                    if ($product?->track_stock) {
                        $this->stock->apply($sale->shop_id, $product, $qty, 'sale_return', (int) $saleItem->cost_price, $return, $user, 'Sale return');
                    }
                }
            }

            $return->forceFill(['total' => $total])->save();

            if ($refundToWallet && $total > 0) {
                $customer = Customer::withoutGlobalScope('shop')->findOrFail($sale->customer_id);
                $this->wallets->refund($sale->shop_id, $customer, $total, $return, $user, 'Sale return refund');
            }

            Audit::log('sale.return', $return, $user, Team::find($sale->shop_id), ['sale_id' => $sale->id, 'total' => $total]);

            return $return;
        });
    }
}
