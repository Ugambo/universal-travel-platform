<?php

namespace App\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencySetting;
use App\Modules\Customers\Models\Customer;
use App\Modules\Tenancy\TenantContext;

/**
 * Languages the platform ships translations for. An agency chooses which of
 * them its website offers (settings.localization.supported_languages); English
 * is always offered and is the fallback for anything not yet translated.
 */
final class Locales
{
    public const DEFAULT = 'en';

    public const SUPPORTED = ['en' => 'English', 'ha' => 'Hausa'];

    /** @return list<string> */
    public static function offered(?Agency $agency): array
    {
        if (! $agency) {
            return [self::DEFAULT];
        }
        $chosen = (array) (app(TenantContext::class)->runAs($agency, fn () => AgencySetting::query()
            ->where('group', 'localization')->where('key', 'supported_languages')->value('value')) ?? []);

        return array_values(array_unique([self::DEFAULT, ...array_intersect($chosen, array_keys(self::SUPPORTED))]));
    }

    /** The locale if this agency offers it, otherwise null. */
    public static function validFor(?Agency $agency, ?string $locale): ?string
    {
        return $locale !== null && in_array($locale, self::offered($agency), true) ? $locale : null;
    }

    /** The language to write to this customer in. */
    public static function forCustomer(?Customer $customer, ?Agency $agency = null): string
    {
        $agency ??= $customer?->agency;

        return self::validFor($agency, $customer?->locale) ?? self::DEFAULT;
    }
}
