<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money arithmetic in integer minor units (poisha/cents), never floats.
 * All amounts cross the PHP <-> PostgreSQL boundary as decimal strings ("1234.50").
 */
final class Money
{
    public static function toMinor(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_float($value)) {
            $value = number_format($value, 2, '.', '');
        }

        $value = trim((string) $value);

        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $value, $m)) {
            throw new InvalidArgumentException("Invalid money value: {$value}");
        }

        $minor = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$minor : $minor;
    }

    public static function fromMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /** $percent is a decimal string such as "12.50". Rounds half up (non-negative amounts). */
    public static function percentOf(int $minor, string $percent): int
    {
        $basisPoints = self::toMinor($percent); // 12.50% -> 1250

        return intdiv($minor * $basisPoints + 5000, 10000);
    }
}
