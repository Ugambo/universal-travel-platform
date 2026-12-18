<?php

namespace App\Modules\Payments\Gateways;

use App\Support\Http\ApiException;

/** The supported providers. Adding one means adding an adapter here. */
class GatewayRegistry
{
    /** @var array<string, class-string<GatewayAdapter>> */
    private const ADAPTERS = [
        'paystack' => PaystackGateway::class,
        'flutterwave' => FlutterwaveGateway::class,
        'stripe' => StripeGateway::class,
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ADAPTERS);
    }

    public function get(string $key): GatewayAdapter
    {
        $class = self::ADAPTERS[$key] ?? throw ApiException::notFound('Unknown payment gateway.');

        return app($class);
    }

    /** @return list<GatewayAdapter> */
    public function all(): array
    {
        return array_map(fn ($k) => $this->get($k), self::keys());
    }
}
