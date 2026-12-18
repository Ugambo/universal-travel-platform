<?php

namespace App\Modules\Bookings\Contracts;

use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises the structured request of one service (a flight
 * itinerary, a hotel stay, an insurance cover) stored in bookings.service_details.
 */
interface ServiceDetailsHandler
{
    /**
     * @param  array|null  $input  the client's `details` object
     * @param  array{adults: int, children: int, infants: int}  $party
     * @param  bool  $public  a website request (stricter: future dates, details required)
     * @return array{details: array, booking: array} normalised details and booking fields derived from them
     *
     * @throws ValidationException with keys prefixed `details.`
     */
    public function normalize(?array $input, array $party, bool $public): ?array;
}
