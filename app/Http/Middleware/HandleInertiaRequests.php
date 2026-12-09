<?php

namespace App\Http\Middleware;

use App\Enums\ShopRole;
use App\ShopContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $context = app(ShopContext::class);
        $shop = $context->get() ?? $context->resolveForUser();
        if ($shop) {
            $context->set($shop);
        }
        $role = $user?->currentShopRole();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'shops' => $user ? $user->teams->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'slug' => $t->slug,
                'role' => ShopRole::fromMixed($t->pivot?->role)?->value ?? $t->pivot?->role,
            ])->values() : [],
            'currentShop' => $shop ? [
                'id' => $shop->id, 'name' => $shop->name, 'slug' => $shop->slug,
                'currency_code' => $shop->currency_code, 'currency_symbol' => $shop->currency_symbol,
                'currency_decimals' => $shop->currency_decimals,
                'tax_inclusive' => (bool) $shop->tax_inclusive, 'tax_rate_bps' => (int) $shop->tax_rate_bps,
                'allow_negative_stock' => (bool) $shop->allow_negative_stock,
                'enabled_payment_methods' => $shop->enabledPaymentMethods(),
                'receipt_header' => $shop->receipt_header, 'receipt_footer' => $shop->receipt_footer,
                'receipt_paper' => $shop->receipt_paper,
                'address' => $shop->address, 'phone' => $shop->phone, 'email' => $shop->email,
            ] : null,
            'currentRole' => $role?->value,
            'permissions' => $role?->permissions() ?? [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'shopConfig' => [
                'currency_code' => config('shop.currency_code'),
                'currency_symbol' => config('shop.currency_symbol'),
                'currency_decimals' => config('shop.currency_decimals'),
                'payment_methods' => config('shop.payment_methods'),
                'allow_negative_stock' => config('shop.allow_negative_stock'),
            ],
        ];
    }
}
