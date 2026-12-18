<?php

namespace App\Modules\Payments\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * An agency's own credentials for one payment gateway. Secret values are
 * encrypted at rest with APP_KEY and never serialised to the browser.
 */
class PaymentGateway extends Model
{
    use BelongsToAgency;

    protected $fillable = ['gateway', 'mode', 'is_enabled', 'public_key', 'secret_key', 'webhook_secret', 'currencies'];

    protected $hidden = ['secret_key', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'secret_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'currencies' => 'array',
            'last_checked_at' => 'datetime',
            'last_check_ok' => 'boolean',
        ];
    }

    public function hasSecret(): bool
    {
        return filled($this->secret_key);
    }

    /** Last four characters of a secret, for "saved" hints in the UI. */
    public static function hint(?string $secret): ?string
    {
        return filled($secret) ? '…'.substr($secret, -4) : null;
    }
}
