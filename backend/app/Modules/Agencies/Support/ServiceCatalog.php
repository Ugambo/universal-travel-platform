<?php

namespace App\Modules\Agencies\Support;

/** Travel services an agency can offer. Each can be enabled per agency and limited per plan. */
final class ServiceCatalog
{
    /** @return array<string, array{name:string, description:string, instant_capable:bool}> */
    public static function all(): array
    {
        return [
            'flights' => ['name' => 'Flight Reservations', 'description' => 'Flight search and reservation requests.', 'instant_capable' => true],
            'hotels' => ['name' => 'Hotel Reservations', 'description' => 'Hotel stays and room bookings.', 'instant_capable' => true],
            'tour_packages' => ['name' => 'Tour Packages', 'description' => 'Guided and organised tours.', 'instant_capable' => true],
            'holiday_packages' => ['name' => 'Holiday Packages', 'description' => 'Leisure holiday bundles.', 'instant_capable' => true],
            'visa_assistance' => ['name' => 'Visa Assistance', 'description' => 'Help preparing visa applications.', 'instant_capable' => false],
            'travel_consultation' => ['name' => 'Travel Consultation', 'description' => 'Personal travel planning advice.', 'instant_capable' => false],
            'travel_insurance' => ['name' => 'Travel Insurance', 'description' => 'Travel insurance arranged through providers.', 'instant_capable' => false],
            'airport_transfers' => ['name' => 'Airport Transfers', 'description' => 'Airport pick-up and drop-off.', 'instant_capable' => true],
            'group_travel' => ['name' => 'Group Travel', 'description' => 'Travel arrangements for groups.', 'instant_capable' => false],
            'corporate_travel' => ['name' => 'Corporate Travel', 'description' => 'Business travel management.', 'instant_capable' => false],
            'educational_travel' => ['name' => 'Educational Travel', 'description' => 'Study tours and educational trips.', 'instant_capable' => false],
            'pilgrimage_travel' => ['name' => 'Pilgrimage Travel', 'description' => 'Religious and pilgrimage journeys.', 'instant_capable' => false],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }
}
