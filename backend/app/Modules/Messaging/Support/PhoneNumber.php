<?php

namespace App\Modules\Messaging\Support;

/** Turns what people type into an international number without "+", or null. */
final class PhoneNumber
{
    /** Trunk prefix "0" → country calling code, for the countries agencies are in so far. */
    private const CALLING_CODES = ['NG' => '234', 'GH' => '233', 'KE' => '254', 'GB' => '44', 'ZA' => '27'];

    public static function international(?string $phone, ?string $agencyCountry): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $raw = trim($phone);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($raw, '+')) {
            // already international
        } elseif (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && isset(self::CALLING_CODES[strtoupper((string) $agencyCountry)])) {
            $digits = self::CALLING_CODES[strtoupper((string) $agencyCountry)].substr($digits, 1);
        }

        return preg_match('/^[1-9]\d{9,14}$/', $digits) ? $digits : null;
    }
}
