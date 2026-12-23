<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A notice from the platform operator to agency staff. Not tenant-owned: it targets every agency or those on given plans. */
class PlatformAnnouncement extends Model
{
    public const LEVELS = ['info', 'warning', 'critical'];

    protected $fillable = ['title', 'body', 'level', 'plan_keys', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'plan_keys' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
            'emailed_at' => 'datetime',
            'emailed_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Published and inside its display window. */
    public function scopeShowing(Builder $q): Builder
    {
        return $q->whereNotNull('published_at')
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function targets(?string $planKey): bool
    {
        return empty($this->plan_keys) || ($planKey !== null && in_array($planKey, $this->plan_keys, true));
    }

    public function state(): string
    {
        return match (true) {
            $this->published_at === null => 'draft',
            $this->ends_at !== null && $this->ends_at->isPast() => 'ended',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            default => 'showing',
        };
    }
}
