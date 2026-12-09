<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['subtotal' => 'integer', 'discount' => 'integer', 'tax' => 'integer', 'total' => 'integer', 'paid_amount' => 'integer', 'due_amount' => 'integer', 'sold_at' => 'datetime', 'base_total' => 'integer'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function saleItems()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function salePayments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function saleReturns()
    {
        return $this->hasMany(SaleReturn::class);
    }
}
