<?php

namespace App\Models\Concerns;

use App\Models\Team;
use App\ShopContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant isolation: global scope on shop_id, auto-fill on create.
 * When no current shop is set (console, jobs, seeders) the scope is inactive
 * and shop_id must be provided explicitly — callers there are trusted.
 *
 * @mixin Model
 */
trait BelongsToShop
{
    protected static function bootBelongsToShop(): void
    {
        static::addGlobalScope('shop', function (Builder $builder) {
            $shopId = app(ShopContext::class)->id();
            if ($shopId !== null) {
                $builder->where($builder->getModel()->getTable().'.shop_id', $shopId);
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->getAttribute('shop_id'))) {
                $model->setAttribute('shop_id', app(ShopContext::class)->id());
            }
        });
    }

    public function shop()
    {
        return $this->belongsTo(Team::class, 'shop_id');
    }

    public function scopeForShop(Builder $query, int $shopId): Builder
    {
        return $query->where($query->getModel()->getTable().'.shop_id', $shopId);
    }

    public function scopeWithoutShopScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('shop');
    }
}
