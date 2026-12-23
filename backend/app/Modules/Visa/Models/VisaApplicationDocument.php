<?php

namespace App\Modules\Visa\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaApplicationDocument extends Model
{
    use BelongsToAgency;

    public const PENDING = 'pending_review';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    // Every column is set explicitly by VisaApplicationService.
    protected $guarded = ['*'];

    protected $hidden = ['disk', 'path'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<VisaApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(VisaApplication::class, 'visa_application_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
