<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ProviderBalanceService
{
    /**
     * Current provider balance as a display string, or null when the
     * provider is not configured / exposes no balance API (Meta WhatsApp).
     * Cached for 5 minutes so page loads don't call the API every visit.
     */
    public function balance(): ?string
    {
        if (config('shop.messaging.provider') !== 'termii' || ! config('shop.messaging.termii.api_key')) {
            return null;
        }

        return Cache::remember('provider-balance:termii', 300, function () {
            try {
                $response = Http::timeout(5)->get('https://api.ng.termii.com/api/check-balance', [
                    'api_key' => config('shop.messaging.termii.api_key'),
                ]);
            } catch (\Throwable) {
                return null;
            }

            if (! $response->successful()) {
                return null;
            }

            $balance = $response->json('balance');

            return is_numeric($balance) ? number_format((float) $balance, 2) : null;
        });
    }
}
