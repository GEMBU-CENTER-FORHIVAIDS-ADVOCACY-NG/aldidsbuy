<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use App\ShopContext;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    public static function log(string $event, ?Model $subject = null, ?User $user = null, ?Team $shop = null, array $properties = []): void
    {
        $user ??= auth()->user();
        $shop ??= app(ShopContext::class)->get();
        $properties['shop_id'] = $shop?->id ?? ($subject->getAttribute('shop_id') ?? null);

        activity($shop ? "shop_{$shop->id}" : 'system')
            ->causedBy($user)
            ->performedOn($subject)
            ->withProperties($properties)
            ->log($event);
    }
}
