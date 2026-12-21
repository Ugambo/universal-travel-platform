<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;

/** Last start, success and failure of one piece of background work. */
class SystemHeartbeat extends Model
{
    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['name', 'last_started_at', 'last_succeeded_at', 'last_failed_at', 'last_error', 'details'];

    protected function casts(): array
    {
        return [
            'last_started_at' => 'datetime',
            'last_succeeded_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'details' => 'array',
        ];
    }

    /** Whether the most recent outcome was a failure. */
    public function isFailing(): bool
    {
        return $this->last_failed_at !== null
            && ($this->last_succeeded_at === null || $this->last_failed_at->greaterThanOrEqualTo($this->last_succeeded_at)); // same second: report the failure
    }
}
