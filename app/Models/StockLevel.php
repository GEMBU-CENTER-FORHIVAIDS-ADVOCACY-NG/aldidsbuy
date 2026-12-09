<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLevel extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'decimal:3', 'avg_cost' => 'integer'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getValueAttribute(): int
    {
        return (int) round(((float) $this->quantity) * $this->avg_cost);
    }

    public function isLowStock(): bool
    {
        return $this->product && $this->product->track_stock
            && (float) $this->quantity <= (float) $this->product->reorder_level;
    }
}
