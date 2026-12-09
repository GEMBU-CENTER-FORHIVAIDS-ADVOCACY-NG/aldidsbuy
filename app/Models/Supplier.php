<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use BelongsToShop, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'payment_terms_days' => 'integer'];

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** Amount owed in base minor units (sum of bill due amounts). */
    public function getBalanceOwedAttribute(): int
    {
        return (int) $this->bills->sum('due_amount');
    }
}
