<?php

namespace App\Modules\Bookings\Support;

/** Exact 2-decimal arithmetic on integer minor units (no floats). */
final class Money
{
    public static function toMinor(string|int|float|null $amount): int
    {
        $s = trim((string) ($amount ?? '0'));
        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new \InvalidArgumentException("Invalid amount: {$s}");
        }
        $minor = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$minor : $minor;
    }

    public static function format(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return $sign.intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
