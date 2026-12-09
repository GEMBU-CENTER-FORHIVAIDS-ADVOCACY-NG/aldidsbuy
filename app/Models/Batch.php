<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['expiry_date' => 'date', 'quantity' => 'decimal:3'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
