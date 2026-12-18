<?php

namespace App\Modules\Flights\Services;

use App\Modules\Bookings\Contracts\ServiceDetailsHandler;
use App\Modules\Flights\Models\Airport;
use Illuminate\Validation\ValidationException;

/** The itinerary of a flight booking request, optionally with a fare the customer picked. */
class FlightRequestDetails implements ServiceDetailsHandler
{
    public function __construct(private readonly FlightService $flights) {}

    public function normalize(?array $input, array $party, bool $public): ?array
    {
        if ($input === null) {
            if ($public) {
                throw ValidationException::withMessages(['details' => 'Enter the flights you need.']);
            }

            return null;
        }
        [, $details] = $this->flights->validate($input, $party, $public);

        // A chosen fare is fetched again from the provider: its price and route
        // replace whatever the browser sent.
        if (filled($input['offer_id'] ?? null)) {
            $offer = $this->flights->offerSnapshot((string) $input['offer_id'], $public);
            $details['offer'] = $offer;
            $codes = array_filter(array_merge(array_column($offer['slices'], 'origin'), array_column($offer['slices'], 'destination')));
            $airports = Airport::query()->whereIn('iata', $codes)->get()->keyBy('iata');
            $details['segments'] = array_map(fn ($s) => [
                'origin' => $s['origin'], 'origin_name' => $airports->get($s['origin'])?->label() ?? $s['origin'],
                'destination' => $s['destination'], 'destination_name' => $airports->get($s['destination'])?->label() ?? $s['destination'],
                'date' => substr((string) $s['departing_at'], 0, 10),
            ], $offer['slices']);
        }

        $segments = $details['segments'];
        $route = implode(' → ', array_merge(array_column($segments, 'origin'), [end($segments)['destination']]));
        if ($details['trip_type'] === 'round_trip') {
            $route = "{$segments[0]['origin']} ⇄ {$segments[0]['destination']}";
        }

        return [
            'details' => $details,
            'booking' => [
                'travel_date' => $segments[0]['date'],
                'return_date' => count($segments) > 1 ? end($segments)['date'] : null,
                'destination_text' => mb_substr($route, 0, 200),
            ],
        ];
    }
}
