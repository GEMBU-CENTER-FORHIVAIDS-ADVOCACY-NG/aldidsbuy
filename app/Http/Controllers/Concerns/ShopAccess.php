<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Team;
use App\Models\User;
use App\ShopContext;
use Illuminate\Http\Request;

trait ShopAccess
{
    protected function shop(Request $request): Team
    {
        $shop = $request->attributes->get('current_shop') ?? app(ShopContext::class)->get();
        abort_if(! $shop, 403, 'No current shop selected.');

        return $shop;
    }

    protected function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    protected function ensureShopPermission(Request $request, string $permission): void
    {
        abort_unless($this->user($request)->hasShopPermission($permission, $this->shop($request)), 403,
            'You do not have permission to do that in this shop.');
    }

    protected function can(Request $request, string $permission): bool
    {
        return $this->user($request)->hasShopPermission($permission, $this->shop($request));
    }
}
