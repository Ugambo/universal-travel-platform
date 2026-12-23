<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\PlatformSetting;

/**
 * Platform-wide settings, kept in `platform_settings` (one row per key).
 * The older keys app_name, default_timezone and allow_agency_self_registration
 * are kept as they were written by the installer.
 */
final class PlatformSettings
{
    public const CURRENCIES = ['USD', 'NGN', 'GHS', 'KES', 'ZAR', 'EUR', 'GBP', 'SAR', 'AED', 'XOF', 'XAF'];

    /** The currency chosen in Platform settings, else PLATFORM_DEFAULT_CURRENCY. */
    public static function defaultCurrency(): string
    {
        return (string) PlatformSetting::get('default_currency', config('platform.default_currency'));
    }

    /** @return array{general: array<string, mixed>, branding: array<string, ?string>, payment_gateways: array<string, bool>} */
    public static function all(array $gatewayKeys): array
    {
        return [
            'general' => [
                'name' => self::name(),
                'support_email' => PlatformSetting::get('support_email'),
                'support_phone' => PlatformSetting::get('support_phone'),
                'default_timezone' => PlatformSetting::get('default_timezone', config('app.timezone')),
                'default_currency' => self::defaultCurrency(),
                'allow_agency_self_registration' => (bool) PlatformSetting::get('allow_agency_self_registration', true),
                'require_admin_two_factor' => self::requiresAdminTwoFactor(),
            ],
            'branding' => self::branding(),
            'payment_gateways' => self::gateways($gatewayKeys),
        ];
    }

    public static function name(): string
    {
        return (string) PlatformSetting::get('app_name', config('platform.name'));
    }

    /** Time zone used for platform-wide reports and suggested to new agencies. */
    public static function timezone(): string
    {
        $tz = (string) PlatformSetting::get('default_timezone', config('app.timezone'));

        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'UTC';
    }

    /** Platform administrators must use two-step sign-in. */
    public static function requiresAdminTwoFactor(): bool
    {
        return (bool) PlatformSetting::get('require_admin_two_factor', false);
    }

    public static function supportEmail(): ?string
    {
        return PlatformSetting::get('support_email');
    }

    /** @return array{logo_url: ?string, favicon_url: ?string, primary_color: ?string, accent_color: ?string} */
    public static function branding(): array
    {
        return array_merge(['logo_url' => null, 'favicon_url' => null, 'primary_color' => null, 'accent_color' => null], (array) PlatformSetting::get('platform_branding', []));
    }

    /** Gateways agencies may use. A gateway missing from the stored map is offered. */
    public static function gateways(array $gatewayKeys): array
    {
        $stored = (array) PlatformSetting::get('enabled_gateways', []);

        return array_combine($gatewayKeys, array_map(fn ($k) => (bool) ($stored[$k] ?? true), $gatewayKeys)) ?: [];
    }

    public static function gatewayOffered(string $key): bool
    {
        return (bool) (((array) PlatformSetting::get('enabled_gateways', []))[$key] ?? true);
    }

    /** @param array{general?: array, branding?: array, payment_gateways?: array} $data */
    public static function update(array $data): void
    {
        $map = ['name' => 'app_name', 'support_email' => 'support_email', 'support_phone' => 'support_phone', 'default_timezone' => 'default_timezone',
            'default_currency' => 'default_currency', 'allow_agency_self_registration' => 'allow_agency_self_registration',
            'require_admin_two_factor' => 'require_admin_two_factor'];
        foreach ($data['general'] ?? [] as $field => $value) {
            if (isset($map[$field])) {
                PlatformSetting::put($map[$field], $value);
            }
        }
        if (isset($data['branding'])) {
            PlatformSetting::put('platform_branding', array_intersect_key(array_merge(self::branding(), $data['branding']), self::branding()));
        }
        if (isset($data['payment_gateways'])) {
            PlatformSetting::put('enabled_gateways', array_merge((array) PlatformSetting::get('enabled_gateways', []), array_map('boolval', $data['payment_gateways'])));
        }
    }
}
