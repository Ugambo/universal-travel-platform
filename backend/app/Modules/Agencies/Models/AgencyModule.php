<?php

namespace App\Modules\Agencies\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/** A travel service (flights, hotels, visa...) enabled or disabled for an agency. */
class AgencyModule extends Model
{
    use BelongsToAgency;

    public const MODE_ENQUIRY = 'enquiry';

    public const MODE_INSTANT = 'instant';

    protected $fillable = ['service_key', 'enabled', 'booking_mode', 'display_name', 'settings'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'settings' => 'array'];
    }
}
