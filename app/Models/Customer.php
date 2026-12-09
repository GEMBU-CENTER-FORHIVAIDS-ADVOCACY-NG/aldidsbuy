<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToShop, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['credit_limit' => 'integer', 'is_active' => 'boolean', 'whatsapp_opt_in' => 'boolean', 'sms_opt_in' => 'boolean'];

    protected static function booted(): void
    {
        // Store numbers in E.164 (e.g. 0806... -> +234806...) for messaging providers.
        static::saving(function (Customer $customer) {
            if ($customer->phone) {
                $normalized = Phone::normalize(
                    $customer->phone,
                    (string) config('shop.messaging.default_country_code', '234'),
                );
                if ($normalized !== null) {
                    $customer->phone = $normalized;
                }
            }
        });
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class);
    }
}
