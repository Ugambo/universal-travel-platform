<?php

namespace App\Modules\Bookings\Support;

use App\Modules\Bookings\Contracts\ServiceDetailsHandler;
use App\Modules\Flights\Services\FlightRequestDetails;
use App\Modules\Hotels\Services\HotelRequestDetails;
use App\Modules\Insurance\Services\InsuranceRequestDetails;

/** Services whose booking requests carry structured details. Others use the generic fields only. */
final class ServiceDetailsRegistry
{
    /** @var array<string, class-string<ServiceDetailsHandler>> */
    private const HANDLERS = [
        'flights' => FlightRequestDetails::class,
        'hotels' => HotelRequestDetails::class,
        'travel_insurance' => InsuranceRequestDetails::class,
    ];

    public static function for(string $serviceKey): ?ServiceDetailsHandler
    {
        return isset(self::HANDLERS[$serviceKey]) ? app(self::HANDLERS[$serviceKey]) : null;
    }
}
