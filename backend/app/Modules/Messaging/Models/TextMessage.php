<?php

namespace App\Modules\Messaging\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/** One SMS / WhatsApp update to a customer, kept as the message log. */
class TextMessage extends Model
{
    use BelongsToAgency;

    public const SANDBOX = 'sandbox';

    public const QUEUED = 'queued';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function maskedTo(): string
    {
        $to = (string) $this->to;

        return strlen($to) > 7 ? substr($to, 0, 4).str_repeat('•', strlen($to) - 7).substr($to, -3) : $to;
    }
}
