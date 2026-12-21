<?php

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Payments\Gateways\GatewayAdapter;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;

/**
 * Each agency's own gateway credentials. Secrets are write-only: the API only
 * ever returns whether one is saved and its last four characters.
 */
class GatewaySettingsService
{
    /** Gateways whose webhooks need a separate secret (Paystack signs with the secret key). */
    private const NEEDS_WEBHOOK_SECRET = ['flutterwave' => 'Secret hash', 'stripe' => 'Webhook signing secret'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly GatewayRegistry $gateways,
        private readonly AuditLogger $audit,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function list(): array
    {
        $configs = PaymentGateway::query()->get()->keyBy('gateway');

        return array_map(fn (GatewayAdapter $a) => $this->present($a, $configs->get($a->key())), $this->gateways->all());
    }

    public function present(GatewayAdapter $adapter, ?PaymentGateway $config): array
    {
        $agency = $this->context->require();

        return [
            'gateway' => $adapter->key(),
            'label' => $adapter->label(),
            'configured' => (bool) $config?->hasSecret(),
            'is_enabled' => (bool) $config?->is_enabled,
            'offered' => PlatformSettings::gatewayOffered($adapter->key()),
            'mode' => $config->mode ?? 'test',
            'public_key' => $config?->public_key,
            'secret_key_hint' => PaymentGateway::hint($config?->secret_key),
            'webhook_secret_hint' => PaymentGateway::hint($config?->webhook_secret),
            'webhook_secret_label' => self::NEEDS_WEBHOOK_SECRET[$adapter->key()] ?? null,
            'currencies' => $config?->currencies ?? [],
            'supported_currencies' => $adapter->currencies(),
            'webhook_url' => config('platform.api_url')."/api/v1/webhooks/payments/{$adapter->key()}/{$agency->uuid}",
            'last_checked_at' => $config?->last_checked_at?->toIso8601String(),
            'last_check_ok' => $config?->last_check_ok,
            'last_check_message' => $config?->last_check_message,
        ];
    }

    public function update(string $key, array $data, User $user): array
    {
        $agency = $this->context->require();
        $adapter = $this->gateways->get($key);
        $config = PaymentGateway::query()->firstOrNew(['gateway' => $key]);
        $before = ['mode' => $config->mode, 'is_enabled' => (bool) $config->is_enabled, 'public_key' => $config->public_key, 'currencies' => $config->currencies];

        $mode = $data['mode'] ?? $config->mode ?? 'test';
        if ($mode === 'live' && $agency->status !== Agency::STATUS_ACTIVE) {
            throw ApiException::forbidden('Live payments are available once the platform has verified your agency.', 'agency_not_verified');
        }
        $secret = filled($data['secret_key'] ?? null) ? trim($data['secret_key']) : $config->secret_key;
        if (filled($secret) && ! $adapter->secretMatchesMode($secret, $mode)) {
            throw new ApiException("The secret key does not look like a {$adapter->label()} {$mode} key.", 'secret_mode_mismatch', 422, ['field' => 'secret_key']);
        }
        $enabled = (bool) ($data['is_enabled'] ?? $config->is_enabled);
        if ($enabled && ! $config->is_enabled) {
            $this->subscriptions->assertFeature($agency, 'online_payments');
            if (! PlatformSettings::gatewayOffered($key)) {
                throw ApiException::forbidden("{$adapter->label()} is not offered on this platform at the moment.", 'gateway_not_offered');
            }
        }
        if ($enabled && blank($secret)) {
            throw new ApiException('Add the secret key before enabling this gateway.', 'gateway_not_configured', 422, ['field' => 'secret_key']);
        }
        $currencies = array_values(array_unique(array_map('strtoupper', $data['currencies'] ?? $config->currencies ?? [])));
        $supported = $adapter->currencies();
        if ($supported !== null && array_diff($currencies, $supported) !== []) {
            throw new ApiException("{$adapter->label()} does not support: ".implode(', ', array_diff($currencies, $supported)).'.', 'currency_not_supported');
        }

        $config->forceFill([
            'mode' => $mode,
            'is_enabled' => $enabled,
            'public_key' => array_key_exists('public_key', $data) ? ($data['public_key'] ?: null) : $config->public_key,
            'currencies' => $currencies,
            'updated_by' => $user->getKey(),
        ]);
        $changedSecrets = [];
        if (filled($data['secret_key'] ?? null)) {
            $config->secret_key = $secret;
            $changedSecrets[] = 'secret_key';
        }
        if (filled($data['webhook_secret'] ?? null)) {
            $config->webhook_secret = trim($data['webhook_secret']);
            $changedSecrets[] = 'webhook_secret';
        }
        if ($changedSecrets !== [] || $config->isDirty('mode')) {
            $config->forceFill(['last_checked_at' => null, 'last_check_ok' => null, 'last_check_message' => null]);
        }
        $config->save();

        $after = ['mode' => $config->mode, 'is_enabled' => $config->is_enabled, 'public_key' => $config->public_key, 'currencies' => $config->currencies];
        $this->audit->log('payment_gateway.updated', $config, $before, $after, array_filter(['gateway' => $key, 'secrets_changed' => $changedSecrets]));

        return $this->present($adapter, $config->refresh());
    }

    public function check(string $key): array
    {
        $adapter = $this->gateways->get($key);
        $config = PaymentGateway::query()->where('gateway', $key)->first();
        if (! $config?->hasSecret()) {
            throw new ApiException('Add the secret key first.', 'gateway_not_configured');
        }
        $result = $adapter->checkCredentials($config);
        $config->forceFill(['last_checked_at' => now(), 'last_check_ok' => $result->ok, 'last_check_message' => $result->message])->save();
        $this->audit->log('payment_gateway.checked', $config, [], ['ok' => $result->ok], ['gateway' => $key]);

        return $this->present($adapter, $config);
    }

    public function remove(string $key): void
    {
        $adapter = $this->gateways->get($key);
        $config = PaymentGateway::query()->where('gateway', $key)->first();
        if (! $config) {
            return;
        }
        if (Payment::query()->where('gateway', $key)->whereIn('status', Payment::OPEN)->exists()) {
            throw ApiException::conflict("Some {$adapter->label()} payments are still open. Disable the gateway instead until they are settled.", 'gateway_in_use');
        }
        $config->delete();
        $this->audit->log('payment_gateway.removed', $config, ['gateway' => $key]);
    }
}
