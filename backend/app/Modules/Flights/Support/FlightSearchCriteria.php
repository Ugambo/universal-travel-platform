<?php

namespace App\Modules\Flights\Support;

/** A validated flight search: one slice per direction or city pair. */
final class FlightSearchCriteria
{
    /**
     * @param  list<array{origin: string, destination: string, date: string}>  $slices
     */
    public function __construct(
        public readonly string $tripType,
        public readonly string $cabinClass,
        public readonly array $slices,
        public readonly int $adults,
        public readonly int $children,
        public readonly int $infants,
    ) {}
}
