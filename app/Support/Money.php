<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is stored and calculated as integer minor units (kobo) inside wallet
 * services. Only the edges (forms, Eloquent decimal columns) use major units.
 */
final class Money
{
    public static function minor(int|float|string $amount): int
    {
        if (is_int($amount)) {
            return $amount;
        }

        $value = trim((string) $amount);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $value, $matches)) {
            throw new InvalidArgumentException('Invalid monetary amount: '.$value);
        }

        $minor = ((int) $matches[2] * 100) + (int) str_pad($matches[3] ?? '', 2, '0');

        return ($matches[1] ?? '') === '-' ? -$minor : $minor;
    }

    public static function major(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function format(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $absolute = abs($minor);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }
}
