<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Flights\Support\FlightOffer;
use App\Modules\Flights\Support\FlightSearchCriteria;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Flight inventory (search and price). Reservation and ticketing are not part of
 * this contract yet: a selected fare becomes an enquiry that staff quote and book.
 */
interface FlightProvider extends IntegrationProvider
{
    /** @return list<FlightOffer> cheapest first */
    public function search(IntegrationConnection $connection, FlightSearchCriteria $criteria): array;

    /** Current price and details of one offer, fetched again from the provider. */
    public function offer(IntegrationConnection $connection, string $offerId): FlightOffer;
}
