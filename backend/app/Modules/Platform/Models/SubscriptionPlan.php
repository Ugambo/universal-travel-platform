<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'key', 'name', 'description', 'price_monthly', 'price_annual', 'currency', 'trial_days',
        'max_staff', 'max_bookings_per_month', 'storage_mb', 'custom_domain_allowed', 'services',
        'features', 'is_public', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_annual' => 'decimal:2',
            'custom_domain_allowed' => 'boolean',
            'services' => 'array',
            'features' => 'array',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function allowsService(string $serviceKey): bool
    {
        return $this->services === null || in_array($serviceKey, $this->services, true);
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    /** Price for a billing cycle (trial and custom use the monthly price). */
    public function priceFor(string $cycle): string
    {
        return $cycle === 'annual' ? (string) $this->price_annual : (string) $this->price_monthly;
    }

    public function isTrial(): bool
    {
        return $this->key === 'free_trial';
    }
}
