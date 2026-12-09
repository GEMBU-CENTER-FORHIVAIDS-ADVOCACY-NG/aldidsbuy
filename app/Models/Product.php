<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use App\ShopContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToShop, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'cost_price' => 'integer',
        'selling_price' => 'integer',
        'tax_rate_bps' => 'integer',
        'reorder_level' => 'decimal:3',
        'is_active' => 'boolean',
        'track_stock' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(PriceTier::class);
    }

    public function stockLevel(): HasOne
    {
        return $this->hasOne(StockLevel::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function getQuantityOnHandAttribute(): float
    {
        return (float) ($this->stockLevel?->quantity ?? 0);
    }

    /** Find a product of the current shop by barcode/SKU/name (for scanner input). */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }
        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($term, $like) {
            $q->where('name', 'like', $like)
                ->orWhere('sku', $term)
                ->orWhere('barcode', $term)
                ->orWhereIn('id', ProductBarcode::query()
                    ->select('product_id')
                    ->where('barcode', $term)
                    ->orWhere('barcode', 'like', $like));
        });
    }

    public static function generateBarcode(?int $shopId = null): string
    {
        $shopId ??= app(ShopContext::class)->id();
        do {
            $code = '2'.str_pad((string) random_int(0, 99_999_999_999), 11, '0', STR_PAD_LEFT); // 12 digits + check digit = EAN-13
            // EAN-13 style check digit
            $sum = 0;
            for ($i = 0; $i < 12; $i++) {
                $sum += ((int) $code[$i]) * ($i % 2 === 0 ? 1 : 3);
            }
            $code .= (string) ((10 - ($sum % 10)) % 10);
        } while (static::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('barcode', $code)->exists());

        return $code;
    }

    public static function generateSku(?int $shopId = null): string
    {
        $shopId ??= app(ShopContext::class)->id();
        do {
            $sku = 'SKU-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        } while (static::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('sku', $sku)->exists());

        return $sku;
    }
}
