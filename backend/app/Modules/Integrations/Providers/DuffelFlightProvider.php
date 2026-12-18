<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Flights\Support\FlightOffer;
use App\Modules\Flights\Support\FlightSearchCriteria;
use App\Modules\Integrations\Contracts\FlightProvider;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Support\CheckResult;
use App\Modules\Integrations\Support\ProviderHttp;
use App\Support\Http\ApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Duffel flights API (https://duffel.com/docs/api), written against the
 * documented v2 offer request and offer endpoints. Test tokens
 * (duffel_test_…) return Duffel's sandbox airline data, never real fares.
 */
class DuffelFlightProvider implements FlightProvider
{
    use ProviderHttp;

    private const MAX_OFFERS = 50;

    public function key(): string
    {
        return 'duffel';
    }

    public function label(): string
    {
        return 'Duffel';
    }

    public function category(): string
    {
        return 'flights';
    }

    public function description(): string
    {
        return 'Live flight search and fares from airlines through your own Duffel account. Test tokens return sandbox data only.';
    }

    public function credentialFields(): array
    {
        return ['access_token' => ['label' => 'Access token', 'secret' => true, 'required' => true, 'hint' => 'Duffel dashboard → Developers → Access tokens. Starts duffel_test_ (sandbox) or duffel_live_ (production).']];
    }

    public function credentialProblem(array $credentials, string $mode): ?string
    {
        $token = (string) ($credentials['access_token'] ?? '');
        if ($token === '') {
            return null;
        }
        $prefix = $mode === IntegrationConnection::PRODUCTION ? 'duffel_live_' : 'duffel_test_';

        return str_starts_with($token, $prefix) ? null : "The access token does not look like a Duffel {$mode} token (it should start with {$prefix}).";
    }

    public function checkCredentials(IntegrationConnection $connection): CheckResult
    {
        return $this->checkWith(fn () => $this->http($connection)->get('/air/airlines', ['limit' => 1]));
    }

    public function search(IntegrationConnection $connection, FlightSearchCriteria $criteria): array
    {
        $passengers = [
            ...array_fill(0, $criteria->adults, ['type' => 'adult']),
            ...array_fill(0, $criteria->children, ['type' => 'child']),
            ...array_fill(0, $criteria->infants, ['type' => 'infant_without_seat']),
        ];
        $body = ['data' => [
            'slices' => array_map(fn ($s) => ['origin' => $s['origin'], 'destination' => $s['destination'], 'departure_date' => $s['date']], $criteria->slices),
            'passengers' => $passengers,
            'cabin_class' => $criteria->cabinClass,
        ]];
        $response = $this->send(fn () => $this->http($connection)->timeout(40)
            ->post('/air/offer_requests?return_offers=true&supplier_timeout=20000', $body));

        $offers = array_map(fn (array $o) => $this->mapOffer($o), (array) $response->json('data.offers', []));
        // Sorting only: amounts are displayed and stored as the exact strings the provider sent.
        usort($offers, fn (FlightOffer $a, FlightOffer $b) => (float) $a->totalAmount <=> (float) $b->totalAmount);

        return array_slice($offers, 0, self::MAX_OFFERS);
    }

    public function offer(IntegrationConnection $connection, string $offerId): FlightOffer
    {
        if (! preg_match('/^off_[A-Za-z0-9]{1,60}$/', $offerId)) {
            throw new ApiException('This fare is no longer available. Please search again.', 'offer_unavailable', 422);
        }
        $response = $this->send(fn () => $this->http($connection)->get("/air/offers/{$offerId}"), [404, 422]);
        if (! $response->successful()) {
            throw new ApiException('This fare is no longer available. Please search again.', 'offer_unavailable', 422);
        }

        return $this->mapOffer((array) $response->json('data'));
    }

    protected function errorMessage(Response $response): ?string
    {
        return $response->json('errors.0.message') ?? $response->json('errors.0.title');
    }

    private function http(IntegrationConnection $connection): PendingRequest
    {
        $token = $connection->credential('access_token') ?? throw new ApiException('Duffel is not configured for this agency.', 'integration_not_configured', 422);

        return Http::baseUrl(rtrim((string) config('services.duffel.base_url'), '/'))
            ->withToken($token)
            ->withHeaders(['Duffel-Version' => 'v2'])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(25);
    }

    private function mapOffer(array $o): FlightOffer
    {
        $slices = [];
        foreach ((array) ($o['slices'] ?? []) as $slice) {
            $segments = array_map(fn (array $s) => [
                'origin' => $s['origin']['iata_code'] ?? null,
                'destination' => $s['destination']['iata_code'] ?? null,
                'departing_at' => $s['departing_at'] ?? null,
                'arriving_at' => $s['arriving_at'] ?? null,
                'carrier' => $s['marketing_carrier']['iata_code'] ?? null,
                'carrier_name' => $s['marketing_carrier']['name'] ?? null,
                'flight_number' => isset($s['marketing_carrier_flight_number']) ? ($s['marketing_carrier']['iata_code'] ?? '').$s['marketing_carrier_flight_number'] : null,
                'operating_carrier' => $s['operating_carrier']['name'] ?? null,
            ], (array) ($slice['segments'] ?? []));
            $slices[] = [
                'origin' => $slice['origin']['iata_code'] ?? ($segments[0]['origin'] ?? null),
                'destination' => $slice['destination']['iata_code'] ?? (end($segments)['destination'] ?? null),
                'departing_at' => $segments[0]['departing_at'] ?? null,
                'arriving_at' => $segments === [] ? null : end($segments)['arriving_at'],
                'duration' => $slice['duration'] ?? null,
                'stops' => max(0, count($segments) - 1),
                'segments' => $segments,
            ];
        }
        $cabin = $o['slices'][0]['segments'][0]['passengers'][0]['cabin_class_marketing_name'] ?? null;

        return new FlightOffer(
            id: (string) ($o['id'] ?? ''),
            provider: $this->key(),
            totalAmount: (string) ($o['total_amount'] ?? '0'),
            currency: strtoupper((string) ($o['total_currency'] ?? '')),
            airline: $o['owner']['name'] ?? null,
            airlineCode: $o['owner']['iata_code'] ?? null,
            slices: $slices,
            cabinClass: $cabin,
            expiresAt: $o['expires_at'] ?? null,
            live: (bool) ($o['live_mode'] ?? false),
            refundable: isset($o['conditions']['refund_before_departure']) ? (bool) ($o['conditions']['refund_before_departure']['allowed'] ?? false) : null,
            changeable: isset($o['conditions']['change_before_departure']) ? (bool) ($o['conditions']['change_before_departure']['allowed'] ?? false) : null,
            baseAmount: isset($o['base_amount']) ? (string) $o['base_amount'] : null,
            taxAmount: isset($o['tax_amount']) ? (string) $o['tax_amount'] : null,
        );
    }
}
