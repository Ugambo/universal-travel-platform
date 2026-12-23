<?php

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A support request from an agency to the platform operator. */
class SupportTicket extends Model
{
    use BelongsToAgency;

    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const WAITING_ON_AGENCY = 'waiting_on_agency';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    public const STATUSES = [self::OPEN, self::IN_PROGRESS, self::WAITING_ON_AGENCY, self::RESOLVED, self::CLOSED];

    /** Still needs something from someone. */
    public const ACTIVE = [self::OPEN, self::IN_PROGRESS, self::WAITING_ON_AGENCY];

    public const STATUS_LABELS = [
        self::OPEN => 'Open', self::IN_PROGRESS => 'In progress', self::WAITING_ON_AGENCY => 'Waiting for your reply',
        self::RESOLVED => 'Resolved', self::CLOSED => 'Closed',
    ];

    public const CATEGORIES = [
        'account' => 'Account and access', 'subscription' => 'Subscription and plan', 'payments' => 'Payments and gateways',
        'domains' => 'Domains and website', 'integrations' => 'Integrations', 'technical' => 'Technical problem', 'other' => 'Something else',
    ];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    protected $fillable = ['subject', 'category', 'priority'];

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return HasMany<SupportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
