<?php

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\IntegrationProvider;
use App\Modules\Integrations\Providers\DuffelFlightProvider;
use App\Modules\Integrations\Providers\TermiiMessagingProvider;
use App\Support\Http\ApiException;

/** Every provider adapter the platform ships. Agencies connect their own accounts. */
class IntegrationRegistry
{
    public const CATEGORIES = ['flights' => 'Flights', 'hotels' => 'Hotels', 'insurance' => 'Travel insurance', 'messaging' => 'SMS & WhatsApp'];

    /** @var array<string, class-string<IntegrationProvider>> */
    private const PROVIDERS = [
        'duffel' => DuffelFlightProvider::class,
        'termii' => TermiiMessagingProvider::class,
    ];

    /** @return list<IntegrationProvider> */
    public function all(): array
    {
        return array_values(array_map(fn ($class) => app($class), self::PROVIDERS));
    }

    /** @return list<IntegrationProvider> */
    public function forCategory(string $category): array
    {
        return array_values(array_filter($this->all(), fn (IntegrationProvider $p) => $p->category() === $category));
    }

    public function has(string $key): bool
    {
        return isset(self::PROVIDERS[$key]);
    }

    public function get(string $key): IntegrationProvider
    {
        return isset(self::PROVIDERS[$key]) ? app(self::PROVIDERS[$key]) : throw ApiException::notFound('Unknown integration provider.');
    }
}
