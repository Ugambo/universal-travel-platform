<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\PlatformSetting;

/**
 * Platform-wide rules for what agencies may do with their subscription.
 * The platform takes no subscription payments: a change that starts a paid
 * period records the contracted price; the operator collects it offline.
 */
final class SubscriptionRules
{
    public const KEY = 'subscription_rules';

    public const DEFAULTS = [
        'upgrade_mode' => 'request',        // request | immediate
        'downgrade_mode' => 'period_end',   // request | period_end | immediate
        'renewal_mode' => 'request',        // request | automatic
        'allow_cancel' => true,
        'grace_days' => 7,
        'reminder_days' => 14,
    ];

    public const OPTIONS = [
        'upgrade_mode' => ['request', 'immediate'],
        'downgrade_mode' => ['request', 'period_end', 'immediate'],
        'renewal_mode' => ['request', 'automatic'],
    ];

    /** @return array{upgrade_mode:string, downgrade_mode:string, renewal_mode:string, allow_cancel:bool, grace_days:int, reminder_days:int} */
    public static function get(): array
    {
        $stored = PlatformSetting::get(self::KEY, []);

        return array_merge(self::DEFAULTS, array_intersect_key(is_array($stored) ? $stored : [], self::DEFAULTS));
    }

    public static function put(array $rules): array
    {
        PlatformSetting::put(self::KEY, array_merge(self::get(), array_intersect_key($rules, self::DEFAULTS)));

        return self::get();
    }
}
