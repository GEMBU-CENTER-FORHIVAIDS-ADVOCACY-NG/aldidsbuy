<?php

namespace App\Support;

/**
 * Integer minor-unit money helpers. Floats are never used for stored money;
 * a float only appears transiently when formatting for display.
 */
class Money
{
    /** Format minor units for display, e.g. 150000 -> "₦1,500.00". */
    public static function format(int $minor, ?string $symbol = null, int $decimals = 2): string
    {
        $symbol ??= config('shop.currency_symbol', '₦');
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);
        $divisor = 10 ** $decimals;
        $whole = intdiv($abs, $divisor);
        $fraction = $abs % $divisor;

        return $sign.$symbol.number_format($whole, 0, '', ',')
            .($decimals > 0 ? '.'.str_pad((string) $fraction, $decimals, '0', STR_PAD_LEFT) : '');
    }

    /** Parse a major-unit decimal string ("1500.50") into minor units. */
    public static function parse(string $amount, int $decimals = 2): int
    {
        $amount = trim(str_replace([',', '₦', '$', ' '], '', $amount));
        $negative = str_starts_with($amount, '-');
        $amount = ltrim($amount, '+-');
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $decimals), $decimals, '0');
        $value = ((int) ($whole === '' ? '0' : $whole)) * (10 ** $decimals) + (int) $fraction;

        return $negative ? -$value : $value;
    }

    /** $bps basis points of $minor, rounded half-up, integer math only. */
    public static function percent(int $minor, int $bps): int
    {
        return self::divRound($minor * $bps, 10_000);
    }

    /** Tax portion contained in a tax-inclusive total: total - total/(1+r). */
    public static function taxInclusivePortion(int $totalMinor, int $rateBps): int
    {
        if ($rateBps <= 0) {
            return 0;
        }

        return $totalMinor - self::divRound($totalMinor * 10_000, 10_000 + $rateBps);
    }

    /** Integer division rounding half-up (handles negatives symmetrically). */
    public static function divRound(int $numerator, int $denominator): int
    {
        $sign = ((($numerator < 0) xor ($denominator < 0)) ? -1 : 1);
        $n = abs($numerator);
        $d = abs($denominator);
        $q = intdiv($n, $d);

        if (($n % $d) * 2 >= $d) {
            $q++;
        }

        return $sign * $q;
    }
}
