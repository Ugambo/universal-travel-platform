<?php

namespace App\Modules\Enquiries\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactEnquiry extends Model
{
    use BelongsToAgency;

    public const STATUSES = ['new', 'in_progress', 'closed'];

    protected $fillable = ['name', 'email', 'phone', 'service_key', 'subject', 'message', 'travel_date', 'travellers'];

    protected $hidden = ['ip_address'];

    protected function casts(): array
    {
        return ['travel_date' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
