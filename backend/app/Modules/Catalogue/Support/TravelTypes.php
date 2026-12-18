<?php

namespace App\Modules\Catalogue\Support;

/** Package travel types and pricing option types (shared, agency-neutral vocabularies). */
final class TravelTypes
{
    public const TRAVEL_TYPES = [
        'individual' => 'Individual',
        'group' => 'Group tour',
        'family' => 'Family',
        'honeymoon' => 'Honeymoon',
        'adventure' => 'Adventure',
        'educational' => 'Educational trip',
        'corporate' => 'Corporate travel',
        'religious' => 'Religious tourism',
        'weekend' => 'Weekend trip',
        'international_holiday' => 'International holiday',
        'domestic' => 'Domestic tourism',
    ];

    public const PRICE_TYPES = [
        'adult' => 'Adult',
        'child' => 'Child',
        'infant' => 'Infant',
        'single_occupancy' => 'Single occupancy',
        'double_occupancy' => 'Double occupancy',
        'group' => 'Group',
        'other' => 'Other',
    ];

    /** Services under which a package can be offered. */
    public const PACKAGE_SERVICES = ['tour_packages', 'holiday_packages', 'group_travel', 'corporate_travel', 'educational_travel', 'pilgrimage_travel'];
}
