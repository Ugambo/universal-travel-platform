<?php

namespace App\Modules\Integrations\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integrations\Contracts\IntegrationProvider;
use App\Modules\Integrations\IntegrationRegistry;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;

/**
 * Each agency's own provider accounts. Secret credential fields are write-only:
 * the API returns whether one is saved and its last four characters.
 */
class IntegrationService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly IntegrationRegistry $registry,
        private readonly AuditLogger $audit,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function list(): array
    {
        $connections = IntegrationConnection::query()->get()->keyBy('provider');

        return array_map(fn (IntegrationProvider $p) => $this->present($p, $connections->get($p->key())), $this->registry->all());
    }

    /** The enabled connection for a category, if any (at most one is enabled per category). */
    public function active(string $category): ?IntegrationConnection
    {
        if (! $this->subscriptions->featureEnabled($this->context->require(), 'integrations')) {
            return null;
        }
        $connection = IntegrationConnection::query()->where('category', $category)->where('is_enabled', true)->first();

        return $connection && $this->registry->has($connection->provider) ? $connection : null;
    }

    public function provider(IntegrationConnection $connection): IntegrationProvider
    {
        return $this->registry->get($connection->provider);
    }

    public function update(string $key, array $data, User $user): array
    {
        $agency = $this->context->require();
        $provider = $this->registry->get($key);
        $connection = IntegrationConnection::query()->where('provider', $key)->first() ?? new IntegrationConnection;
        $connection->forceFill(['provider' => $key, 'category' => $provider->category()]);
        $before = ['mode' => $connection->mode, 'is_enabled' => (bool) $connection->is_enabled];

        $mode = $data['mode'] ?? $connection->mode ?? IntegrationConnection::SANDBOX;
        if ($mode === IntegrationConnection::PRODUCTION && $agency->status !== Agency::STATUS_ACTIVE) {
            throw ApiException::forbidden('Production mode is available once the platform has verified your agency.', 'agency_not_verified');
        }

        // Only fields the provider defines; empty values keep what is stored.
        $fields = $provider->credentialFields();
        $credentials = $connection->credentials ?? [];
        $changed = [];
        foreach ($data['credentials'] ?? [] as $name => $value) {
            if (! isset($fields[$name])) {
                throw new ApiException("Unknown field {$name} for {$provider->label()}.", 'unknown_credential_field', 422, ['field' => $name]);
            }
            $value = is_string($value) ? trim($value) : $value;
            if (filled($value)) {
                $credentials[$name] = (string) $value;
                $changed[] = $name;
            } elseif (! $fields[$name]['secret'] && $value === '') {
                unset($credentials[$name]);
            }
        }

        $enabled = (bool) ($data['is_enabled'] ?? $connection->is_enabled);
        if ($enabled && ! $connection->is_enabled) {
            $this->subscriptions->assertFeature($agency, 'integrations');
        }
        $missing = array_keys(array_filter($fields, fn ($f, $name) => $f['required'] && blank($credentials[$name] ?? null), ARRAY_FILTER_USE_BOTH));
        if ($enabled && $missing !== []) {
            throw new ApiException("Add {$fields[$missing[0]]['label']} before enabling {$provider->label()}.", 'integration_not_configured', 422, ['field' => $missing[0]]);
        }
        if ($credentials !== [] && ($problem = $provider->credentialProblem($credentials, $mode))) {
            throw new ApiException($problem, 'credential_mode_mismatch', 422);
        }
        if ($enabled && IntegrationConnection::query()->where('category', $provider->category())->where('provider', '!=', $key)->where('is_enabled', true)->exists()) {
            throw ApiException::conflict('Another '.strtolower(IntegrationRegistry::CATEGORIES[$provider->category()]).' provider is enabled. Disable it first.', 'integration_conflict');
        }

        $connection->forceFill(['mode' => $mode, 'is_enabled' => $enabled, 'credentials' => $credentials, 'updated_by' => $user->getKey()]);
        if ($changed !== [] || $connection->isDirty('mode')) {
            $connection->forceFill(['last_checked_at' => null, 'last_check_ok' => null, 'last_check_message' => null]);
        }
        $connection->save();
        $this->audit->log('integration.updated', $connection, $before, ['mode' => $mode, 'is_enabled' => $enabled], array_filter(['provider' => $key, 'credentials_changed' => $changed]));

        return $this->present($provider, $connection->refresh());
    }

    public function check(string $key): array
    {
        $provider = $this->registry->get($key);
        $connection = IntegrationConnection::query()->where('provider', $key)->first();
        if (! $connection || ($connection->credentials ?? []) === []) {
            throw new ApiException('Add the credentials first.', 'integration_not_configured');
        }
        $result = $provider->checkCredentials($connection);
        $connection->forceFill(['last_checked_at' => now(), 'last_check_ok' => $result->ok, 'last_check_message' => $result->message])->save();
        $this->audit->log('integration.checked', $connection, [], ['ok' => $result->ok], ['provider' => $key]);

        return $this->present($provider, $connection);
    }

    public function remove(string $key): void
    {
        $this->registry->get($key);
        $connection = IntegrationConnection::query()->where('provider', $key)->first();
        if ($connection) {
            $connection->delete();
            $this->audit->log('integration.removed', $connection, ['provider' => $key]);
        }
    }

    public function present(IntegrationProvider $provider, ?IntegrationConnection $connection): array
    {
        $credentials = $connection->credentials ?? [];
        $fields = [];
        foreach ($provider->credentialFields() as $name => $f) {
            $value = $credentials[$name] ?? null;
            $fields[] = [
                'name' => $name, 'label' => $f['label'], 'secret' => $f['secret'], 'required' => $f['required'], 'hint' => $f['hint'] ?? null,
                'options' => isset($f['options']) ? array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($f['options']), $f['options']) : null,
                'value' => $f['secret'] ? null : $value,
                'saved_hint' => $f['secret'] && filled($value) ? '…'.substr((string) $value, -4) : null,
            ];
        }

        return [
            'provider' => $provider->key(),
            'label' => $provider->label(),
            'category' => $provider->category(),
            'category_label' => IntegrationRegistry::CATEGORIES[$provider->category()],
            'description' => $provider->description(),
            'configured' => $credentials !== [],
            'is_enabled' => (bool) $connection?->is_enabled,
            'mode' => $connection->mode ?? IntegrationConnection::SANDBOX,
            'fields' => $fields,
            'last_checked_at' => $connection?->last_checked_at?->toIso8601String(),
            'last_check_ok' => $connection?->last_check_ok,
            'last_check_message' => $connection?->last_check_message,
        ];
    }
}
