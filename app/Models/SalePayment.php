<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'integer', 'base_amount' => 'integer'];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
}
