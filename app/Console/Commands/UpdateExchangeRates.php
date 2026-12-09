<?php

namespace App\Console\Commands;

use App\Models\ExchangeRate;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class UpdateExchangeRates extends Command
{
    protected $signature = 'shop:update-exchange-rates';

    protected $description = 'Fetch daily exchange rates from EXCHANGE_RATE_API_URL (Phase 8.4). No-op without config.';

    public function handle(): int
    {
        $url = config('shop.exchange_rates.api_url');
        if (! $url) {
            $this->warn('EXCHANGE_RATE_API_URL not configured; manual rate entry remains available.');

            return self::SUCCESS;
        }
        $response = Http::timeout(10)->get($url);
        if (! $response->ok()) {
            $this->error('Rate provider returned HTTP '.$response->status());

            return self::FAILURE;
        }
        $rates = $response->json('rates', []);
        $base = $response->json('base', 'USD');
        $count = 0;
        foreach (Team::cursor() as $team) {
            foreach ($rates as $code => $rate) {
                if ($code === $base || ! is_numeric($rate)) {
                    continue;
                }
                // Store <base> -> <code> at <rate> major-units per base unit.
                ExchangeRate::query()->create([
                    'shop_id' => $team->id, 'from_currency' => $base, 'to_currency' => $code,
                    'rate_micro' => (int) round(((float) $rate) * 1_000_000),
                    'effective_date' => today(), 'source' => 'api',
                ]);
                $count++;
            }
        }
        $this->info("Stored {$count} exchange rate(s).");

        return self::SUCCESS;
    }
}
