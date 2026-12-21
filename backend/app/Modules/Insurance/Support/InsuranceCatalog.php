<?php

namespace App\Modules\Insurance\Support;

/** Vocabularies for travel insurance. */
final class InsuranceCatalog
{
    public const PLAN_TYPES = [
        'single_trip' => 'Single trip',
        'annual_multi_trip' => 'Annual multi-trip',
        'student' => 'Student / study abroad',
        'pilgrimage' => 'Hajj & Umrah',
        'business' => 'Business travel',
        'other' => 'Other',
    ];

    public const REGIONS = [
        'worldwide' => 'Worldwide',
        'worldwide_excl_americas' => 'Worldwide excluding USA, Canada and Caribbean',
        'schengen' => 'Schengen area',
        'europe' => 'Europe',
        'africa' => 'Africa',
        'middle_east' => 'Middle East',
        'asia' => 'Asia',
        'americas' => 'Americas',
        'oceania' => 'Oceania',
        'domestic' => 'Domestic (home country)',
    ];

    public const PRICE_BASIS = [
        'per_traveller' => 'per traveller',
        'per_traveller_per_day' => 'per traveller per day',
        'per_policy' => 'per policy',
    ];

    public const MAX_TRAVELLERS = 9;

    public const MAX_DAYS = 366;

    public static function disclaimer(string $agencyName): string
    {
        return "Travel insurance is underwritten by the insurer named on each plan, not by {$agencyName}. "
            .'What is covered, the exclusions and how claims are handled are set by the insurer\'s policy wording. '
            .'Prices shown are indicative; you are covered only once the insurer issues the policy and you receive the certificate.';
    }
}
