<?php

namespace App\Modules\Payments\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/** A webhook delivery that passed signature verification. The unique key makes processing idempotent. */
class PaymentEvent extends Model
{
    use BelongsToAgency;

    protected $guarded = ['*'];
}
