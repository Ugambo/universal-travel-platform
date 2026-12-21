<?php

namespace App\Modules\Platform\Support;

/**
 * Plan features the platform enforces on the server. A feature that is not
 * enforced somewhere is not listed here, so no plan can advertise it.
 */
final class FeatureCatalog
{
    public const FEATURES = [
        'online_payments' => [
            'name' => 'Online payments',
            'description' => 'The agency may connect its own payment gateway and take card payments online. Manual payments are always available.',
        ],
        'integrations' => [
            'name' => 'Supplier integrations',
            'description' => 'The agency may connect its own supplier accounts (for example live flight search).',
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::FEATURES);
    }

    /** @return list<array{key:string, name:string, description:string}> */
    public static function all(): array
    {
        return array_map(fn ($key) => ['key' => $key] + self::FEATURES[$key], self::keys());
    }

    /** Keeps known keys only; a missing feature is off. */
    public static function normalize(?array $features): array
    {
        $out = [];
        foreach (self::keys() as $key) {
            $out[$key] = (bool) ($features[$key] ?? false);
        }

        return $out;
    }
}
