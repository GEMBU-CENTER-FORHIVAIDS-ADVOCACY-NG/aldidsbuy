<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Support\Money;
use Carbon\CarbonInterface;
use DomainException;

/** Integer-minor-unit conversion. rate_micro = rate * 1_000_000. History stores the rate used. */
class CurrencyService
{
    public function convert(int $minor, string $from, string $to, ?int $shopId = null, ?CarbonInterface $date = null): int
    {
        if ($from === $to) {
            return $minor;
        }
        $fromDecimals = $this->decimalsFor($from);
        $toDecimals = $this->decimalsFor($to);

        $direct = $this->directRateMicro($from, $to, $shopId, $date);
        if ($direct !== null) {
            return Money::divRound($minor * $direct * (10 ** $toDecimals), 1_000_000 * (10 ** $fromDecimals));
        }
        // Inverse: divide by the stored rate in a single rounding step (no 6dp loss).
        $inverse = $this->directRateMicro($to, $from, $shopId, $date);
        if ($inverse !== null && $inverse > 0) {
            return Money::divRound($minor * 1_000_000 * (10 ** $toDecimals), $inverse * (10 ** $fromDecimals));
        }

        throw new DomainException("No exchange rate {$from}->{$to}.");
    }

    private function directRateMicro(string $from, string $to, ?int $shopId, ?CarbonInterface $date): ?int
    {
        $query = ExchangeRate::query();
        if ($shopId !== null) {
            $query->where(fn ($q) => $q->where('shop_id', $shopId)->orWhereNull('shop_id'));
        }
        $record = $query->where('from_currency', $from)->where('to_currency', $to)
            ->when($date, fn ($q) => $q->whereDate('effective_date', '<=', $date->toDateString()))
            ->orderByDesc('effective_date')->first();

        return $record ? (int) $record->rate_micro : null;
    }

    public function convertWithRate(int $minor, string $from, string $to, ?int $shopId = null, ?CarbonInterface $date = null): array
    {
        return ['base_amount' => $this->convert($minor, $from, $to, $shopId, $date), 'exchange_rate_micro' => $this->rateMicro($from, $to, $shopId, $date)];
    }

    public function rateMicro(string $from, string $to, ?int $shopId = null, ?CarbonInterface $date = null): ?int
    {
        if ($from === $to) {
            return 1_000_000;
        }
        $query = ExchangeRate::query();
        if ($shopId !== null) {
            $query->where(fn ($q) => $q->where('shop_id', $shopId)->orWhereNull('shop_id'));
        }
        $record = (clone $query)
            ->where('from_currency', $from)->where('to_currency', $to)
            ->when($date, fn ($q) => $q->whereDate('effective_date', '<=', $date->toDateString()))
            ->orderByDesc('effective_date')->first();
        if ($record) {
            return (int) $record->rate_micro;
        }
        // Inverse rate.
        $inverse = (clone $query)
            ->where('from_currency', $to)->where('to_currency', $from)
            ->when($date, fn ($q) => $q->whereDate('effective_date', '<=', $date->toDateString()))
            ->orderByDesc('effective_date')->first();
        if ($inverse && (int) $inverse->rate_micro > 0) {
            // Represent inverse as a micro rate rounded to 6dp of the true inverse:
            // rate_micro_inverse = round(1e12 / rate_micro)
            return Money::divRound(1_000_000_000_000, (int) $inverse->rate_micro);
        }

        return null;
    }

    public function currency(string $code): ?Currency
    {
        return Currency::where('code', $code)->first();
    }

    public function decimalsFor(string $code): int
    {
        return $this->currency($code)?->decimals ?? 2;
    }

    public function format(int $minor, string $code): string
    {
        $currency = $this->currency($code);

        return Money::format($minor, $currency?->symbol ?? $code, $currency?->decimals ?? 2);
    }
}
