<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockTransfer extends Model
{
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    public function stockTransferItems()
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function destinationShop()
    {
        return $this->belongsTo(Team::class, 'destination_shop_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
