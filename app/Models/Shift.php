<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['opening_float' => 'integer', 'closing_counted' => 'integer', 'expected_cash' => 'integer', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }
}
