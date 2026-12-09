<?php

namespace App\Http\Middleware;

use App\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCurrentShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(ShopContext::class);
        $context->clear();
        if ($request->user()) {
            $shop = $context->resolveForUser();
            $context->set($shop);
            $request->attributes->set('current_shop', $shop);
            $request->attributes->set('current_shop_role', $request->user()->currentShopRole());
        }

        return $next($request);
    }
}
