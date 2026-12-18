<?php

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyRegistrationService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Creates the initial agency from database/seeders/data/initial_agency.json.
 * The owner is invited by e-mail to set their own password (no defaults), unless
 * a password is supplied explicitly (development seeding only).
 */
class InitialAgencySeeder extends Seeder
{
    public static function profile(): array
    {
        $path = database_path('seeders/data/initial_agency.json');

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    public function create(string $ownerName, string $ownerEmail, ?string $ownerPassword = null): Agency
    {
        $profile = self::profile();
        if (Agency::withTrashed()->where('slug', $profile['agency']['slug'])->exists()) {
            throw new RuntimeException("Agency '{$profile['agency']['slug']}' already exists.");
        }

        return app(AgencyRegistrationService::class)->register(
            $profile['agency'],
            ['name' => $ownerName, 'email' => $ownerEmail, 'password' => $ownerPassword],
            [
                'status' => $profile['status'] ?? Agency::STATUS_ACTIVE,
                'plan_key' => $profile['plan_key'] ?? null,
                'billing_cycle' => $profile['billing_cycle'] ?? 'custom',
                'services' => $profile['services'] ?? [],
                'settings' => $profile['settings'] ?? [],
            ],
        );
    }

    public function run(): void
    {
        // Intentionally empty: use `php artisan platform:initial-agency` or DatabaseSeeder (dev).
    }
}
