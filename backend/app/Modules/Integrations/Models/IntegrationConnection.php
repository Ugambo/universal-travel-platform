<?php

namespace App\Modules\Integrations\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * An agency's own account with an external inventory provider. Credentials are
 * an encrypted JSON object, write-only in the API.
 */
class IntegrationConnection extends Model
{
    use BelongsToAgency;

    public const SANDBOX = 'sandbox';

    public const PRODUCTION = 'production';

    protected $guarded = ['*'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'last_checked_at' => 'datetime',
            'last_check_ok' => 'boolean',
        ];
    }

    public function credential(string $name): ?string
    {
        $value = $this->credentials[$name] ?? null;

        return filled($value) ? (string) $value : null;
    }

    public function isSandbox(): bool
    {
        return $this->mode !== self::PRODUCTION;
    }
}
