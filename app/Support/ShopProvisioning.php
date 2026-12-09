<?php

namespace App\Support;

use App\Enums\ShopRole;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ShopProvisioning
{
    /** Create a shop for a user (as Owner) and make it their current shop. */
    public static function createForUser(User $user, string $name, array $overrides = []): Team
    {
        return DB::transaction(function () use ($user, $name, $overrides) {
            $team = Team::create(array_merge([
                'name' => $name,
                'currency_code' => config('shop.currency_code'),
                'currency_symbol' => config('shop.currency_symbol'),
                'currency_decimals' => config('shop.currency_decimals'),
                'tax_inclusive' => config('shop.tax.inclusive_by_default'),
                'tax_rate_bps' => config('shop.tax.rate_bps_default'),
                'created_by' => $user->id,
            ], $overrides));
            Membership::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => ShopRole::Owner->value]);
            $user->forceFill(['current_team_id' => $team->id])->save();

            return $team;
        });
    }
}
