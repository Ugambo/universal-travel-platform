<?php

namespace App\Modules\Payments\Support;

use App\Modules\Bookings\Support\Money;

/** Conversions between stored 2-decimal amounts and gateway minor units. */
final class Currency
{
    /** Currencies charged without a minor unit (Stripe's list). */
    public const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /** Three-decimal currencies cannot be represented by the 2-decimal amounts stored here. */
    public const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    public static function isZeroDecimal(string $currency): bool
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true);
    }

    /**
     * Amount in the gateway's smallest unit. For zero-decimal currencies the
     * stored amount must be whole; otherwise it is refused rather than rounded.
     */
    public static function toGatewayMinor(string $amount, string $currency): int
    {
        $cents = Money::toMinor($amount);
        if (self::isZeroDecimal($currency)) {
            if ($cents % 100 !== 0) {
                throw new \InvalidArgumentException("{$currency} amounts must be whole numbers.");
            }

            return intdiv($cents, 100);
        }

        return $cents;
    }

    /** Converts a gateway minor amount back to our cents. */
    public static function fromGatewayMinor(int $minor, string $currency): int
    {
        return self::isZeroDecimal($currency) ? $minor * 100 : $minor;
    }

    /** Converts a decimal major amount reported by a gateway (number or string) to cents without float rounding errors. */
    public static function majorToCents(int|float|string $amount): int
    {
        return Money::toMinor(is_string($amount) ? $amount : number_format((float) $amount, 2, '.', ''));
    }
}
