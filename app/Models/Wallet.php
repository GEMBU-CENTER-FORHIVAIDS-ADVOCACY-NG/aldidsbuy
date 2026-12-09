<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['balance' => 'integer'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
