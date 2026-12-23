<?php

namespace App\Modules\Visa\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaApplicationStatusHistory extends Model
{
    use BelongsToAgency;

    protected $table = 'visa_application_status_history';

    public const UPDATED_AT = null;

    protected $fillable = ['from_status', 'to_status', 'actor_type', 'changed_by', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
