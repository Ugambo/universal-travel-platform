<?php

namespace App\Modules\Flights\Services;

use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Flights\Models\Airport;
use App\Modules\Flights\Support\FlightOffer;
use App\Modules\Flights\Support\FlightSearchCriteria;
use App\Modules\Integrations\Contracts\FlightProvider;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Services\IntegrationService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Flight requests and searches. Fares come only from a connected provider;
 * without one the service runs as an enquiry and nothing is priced.
 */
class FlightService
{
    public const TRIP_TYPES = ['one_way', 'round_trip', 'multi_city'];

    public const CABINS = ['economy' => 'Economy', 'premium_economy' => 'Premium economy', 'business' => 'Business', 'first' => 'First'];

    public const MAX_PASSENGERS = 9;

    public function __construct(
        private readonly TenantContext $context,
        private readonly IntegrationService $integrations,
        private readonly AgencyServiceManager $services,
    ) {}

    /**
     * How flights work for this agency. The public website only searches with a
     * production connection; sandbox data is for staff testing.
     */
    public function availability(bool $public): array
    {
        $connection = $this->connection($public);

        return [
            'mode' => $connection ? ($connection->isSandbox() ? 'sandbox' : 'live') : 'enquiry',
            'provider' => $connection ? $this->integrations->provider($connection)->label() : null,
            'cabins' => self::CABINS,
            'max_passengers' => self::MAX_PASSENGERS,
        ];
    }

    /** @return array{provider: string, sandbox: bool, searched_at: string, offers: list<array>} */
    public function search(array $input, bool $public): array
    {
        $connection = $this->connection($public) ?? throw ApiException::conflict(
            'Live flight search is not available. Send a flight enquiry and the agency will check availability and prices for you.', 'flight_search_unavailable');
        [$criteria] = $this->validate($input, $this->partyFrom($input), $public, prefix: '');
        /** @var FlightProvider $provider */
        $provider = $this->integrations->provider($connection);
        $offers = $provider->search($connection, $criteria);

        return [
            'provider' => $provider->label(),
            'sandbox' => $connection->isSandbox(),
            'searched_at' => now()->toIso8601String(),
            'offers' => array_map(fn (FlightOffer $o) => $o->toArray(), $offers),
        ];
    }

    /** The offer as the provider prices it now: never a price sent by the browser. */
    public function offerSnapshot(string $offerId, bool $public): array
    {
        $connection = $this->connection($public) ?? throw ApiException::conflict('Live fares are not available for this agency.', 'flight_search_unavailable');
        /** @var FlightProvider $provider */
        $provider = $this->integrations->provider($connection);
        $offer = $provider->offer($connection, $offerId);

        return array_merge($offer->toArray(), [
            'provider_label' => $provider->label(),
            'sandbox' => $connection->isSandbox(),
            'fetched_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Validates a flight itinerary. Returns the search criteria and normalised details.
     *
     * @param  array{adults: int, children: int, infants: int}  $party
     * @return array{0: FlightSearchCriteria, 1: array}
     */
    public function validate(?array $input, array $party, bool $public, string $prefix = 'details.'): array
    {
        $input ??= [];
        foreach ((array) ($input['segments'] ?? []) as $i => $segment) {
            foreach (['origin', 'destination'] as $field) {
                if (is_string($segment[$field] ?? null)) {
                    $input['segments'][$i][$field] = strtoupper(trim($segment[$field]));
                }
            }
        }
        $trip = $input['trip_type'] ?? null;
        $count = ['one_way' => [1, 1], 'round_trip' => [1, 1], 'multi_city' => [2, 6]][$trip] ?? [1, 6];
        $earliest = $public ? 'today' : '2000-01-01';
        $rules = [
            'trip_type' => ['required', Rule::in(self::TRIP_TYPES)],
            'cabin_class' => ['required', Rule::in(array_keys(self::CABINS))],
            'segments' => ['required', 'array', "min:{$count[0]}", "max:{$count[1]}"],
            'segments.*.origin' => ['required', 'string', 'size:3', Rule::exists('airports', 'iata')],
            'segments.*.destination' => ['required', 'string', 'size:3', Rule::exists('airports', 'iata'), 'different:segments.*.origin'],
            'segments.*.date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$earliest}", 'before_or_equal:'.now()->addDays(365)->toDateString()],
            'return_date' => [$trip === 'round_trip' ? 'required' : 'prohibited', 'nullable', 'date_format:Y-m-d', 'after_or_equal:segments.0.date', 'before_or_equal:'.now()->addDays(365)->toDateString()],
            'flexible_dates' => ['sometimes', 'boolean'],
            'preferred_airline' => ['nullable', 'string', 'max:60'],
            'offer_id' => ['nullable', 'string', 'max:80'],
        ];
        $validator = Validator::make($input, $rules, [
            'segments.*.origin.exists' => 'Choose an airport from the list.',
            'segments.*.destination.exists' => 'Choose an airport from the list.',
            'segments.*.destination.different' => 'Departure and arrival airports must differ.',
            'segments.*.date.after_or_equal' => 'The date cannot be in the past.',
            'segments.*.date.before_or_equal' => 'Flights can be requested up to a year ahead.',
            'return_date.after_or_equal' => 'The return date must be on or after the departure date.',
        ]);
        $validator->after(function ($v) use ($input, $party) {
            $dates = array_column((array) ($input['segments'] ?? []), 'date');
            for ($i = 1; $i < count($dates); $i++) {
                if (is_string($dates[$i]) && is_string($dates[$i - 1]) && $dates[$i] < $dates[$i - 1]) {
                    $v->errors()->add("segments.{$i}.date", 'Each flight must be on or after the previous one.');
                }
            }
            if ($party['adults'] + $party['children'] + $party['infants'] > self::MAX_PASSENGERS) {
                $v->errors()->add('passengers', 'Up to '.self::MAX_PASSENGERS.' passengers per request. For larger groups, send a group travel request.');
            }
            if ($party['infants'] > $party['adults']) {
                $v->errors()->add('passengers', 'Each infant must travel with an adult.');
            }
        });
        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->toArray() as $key => $messages) {
                $errors[$prefix.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

        $airports = Airport::query()->whereIn('iata', collect($input['segments'])->flatMap(fn ($s) => [$s['origin'], $s['destination']])->unique())->get()->keyBy('iata');
        $slices = array_map(fn ($s) => ['origin' => $s['origin'], 'destination' => $s['destination'], 'date' => $s['date']], array_values($input['segments']));
        if ($trip === 'round_trip') {
            $slices[] = ['origin' => $slices[0]['destination'], 'destination' => $slices[0]['origin'], 'date' => $input['return_date']];
        }
        $criteria = new FlightSearchCriteria($trip, $input['cabin_class'], $slices, $party['adults'], $party['children'], $party['infants']);
        $details = [
            'trip_type' => $trip,
            'cabin_class' => $input['cabin_class'],
            'segments' => array_map(fn ($s) => [
                'origin' => $s['origin'], 'origin_name' => $airports[$s['origin']]?->label(),
                'destination' => $s['destination'], 'destination_name' => $airports[$s['destination']]?->label(),
                'date' => $s['date'],
            ], $slices),
            'flexible_dates' => (bool) ($input['flexible_dates'] ?? false),
            'preferred_airline' => $input['preferred_airline'] ?? null,
        ];

        return [$criteria, $details];
    }

    private function connection(bool $public): ?IntegrationConnection
    {
        $agency = $this->context->require();
        if (! $this->services->isEnabled($agency, 'flights')) {
            return null;
        }
        $connection = $this->integrations->active('flights');
        if (! $connection || ($public && $connection->isSandbox())) {
            return null;
        }

        return $connection;
    }

    /** @return array{adults: int, children: int, infants: int} */
    private function partyFrom(array $input): array
    {
        $v = Validator::make($input, [
            'adults' => ['required', 'integer', 'min:1', 'max:9'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:8'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:4'],
        ]);
        $v->validate();

        return ['adults' => (int) $input['adults'], 'children' => (int) ($input['children'] ?? 0), 'infants' => (int) ($input['infants'] ?? 0)];
    }
}
