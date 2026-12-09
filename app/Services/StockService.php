<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Team;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class StockService
{
    /**
     * Single entry point for ALL stock changes. Runs in a transaction,
     * locks the stock_levels row, validates negative-stock policy,
     * appends to the ledger and maintains the weighted-average cost.
     *
     * @param  float|string  $delta  signed quantity (negative = out)
     */
    public function apply(
        int $shopId,
        Product|int $product,
        float|string $delta,
        string $type,
        int $unitCost = 0,
        ?Model $reference = null,
        ?User $user = null,
        ?string $note = null,
        bool $allowNegativeOverride = false,
    ): StockMovement {
        return DB::transaction(function () use ($shopId, $product, $delta, $type, $unitCost, $reference, $user, $note, $allowNegativeOverride) {
            $product = $product instanceof Product ? $product : Product::withoutGlobalScope('shop')
                ->where('shop_id', $shopId)->findOrFail($product);
            $qty = (float) $delta;

            $level = StockLevel::withoutGlobalScope('shop')
                ->where('shop_id', $shopId)->where('product_id', $product->id)->lockForUpdate()->first();
            if (! $level) {
                $level = StockLevel::withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $product->id, 'quantity' => 0, 'avg_cost' => $product->cost_price,
                ]);
                $level = StockLevel::withoutGlobalScope('shop')->whereKey($level->id)->lockForUpdate()->first();
            }

            $oldQty = (float) $level->quantity;
            $newQty = $oldQty + $qty;

            if ($product->track_stock && $newQty < -0.000001) {
                $shop = Team::find($shopId);
                $allowNegative = $allowNegativeOverride || ($shop?->allow_negative_stock ?? config('shop.allow_negative_stock', false));
                if (! $allowNegative) {
                    throw new DomainException("Insufficient stock for {$product->name}: have {$oldQty}, need ".abs($qty).'.');
                }
            }

            // Weighted-average cost on inbound movements.
            $avgCost = (int) $level->avg_cost;
            if ($qty > 0 && $unitCost > 0) {
                $denominator = $oldQty + $qty;
                $avgCost = $denominator > 0
                    ? Money::divRound((int) round($oldQty * 1000) * $avgCost + (int) round($qty * 1000) * $unitCost, (int) round($denominator * 1000))
                    : $unitCost;
            }
            if ($unitCost === 0) {
                $unitCost = $avgCost;
            }

            if ($product->track_stock) {
                $level->forceFill(['quantity' => $newQty, 'avg_cost' => $avgCost])->save();
            }

            $movement = StockMovement::withoutGlobalScope('shop')->create([
                'shop_id' => $shopId,
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => $qty,
                'unit_cost' => $unitCost,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => $user?->id,
                'note' => $note,
            ]);

            Audit::log("stock.{$type}", $movement, $user, Team::find($shopId), [
                'product_id' => $product->id, 'quantity' => $qty, 'quantity_after' => $newQty, 'note' => $note,
            ]);

            return $movement;
        });
    }

    public function levelFor(int $shopId, int $productId): ?StockLevel
    {
        return StockLevel::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('product_id', $productId)->first();
    }

    /** Ledger integrity: sum(stock_movements) must equal stock_levels for tracked products. */
    public function verifyLedger(int $shopId): array
    {
        $levels = StockLevel::withoutGlobalScope('shop')->where('shop_id', $shopId)->get();
        $problems = [];
        foreach ($levels as $level) {
            $product = Product::withoutGlobalScope('shop')->withTrashed()->find($level->product_id);
            if (! $product?->track_stock) {
                continue;
            }
            $sum = (float) StockMovement::withoutGlobalScope('shop')
                ->where('shop_id', $shopId)->where('product_id', $level->product_id)->sum('quantity');
            if (abs($sum - (float) $level->quantity) > 0.0005) {
                $problems[] = ['product_id' => $level->product_id, 'level' => (float) $level->quantity, 'ledger_sum' => $sum];
            }
        }

        return $problems;
    }
}
