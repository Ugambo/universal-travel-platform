<?php

namespace App\Modules\Customers\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of a customer's identity documents. Never in a public payload; the file is only
 * served to the customer and to agency staff with customers.view_sensitive.
 */
class CustomerDocument extends Model
{
    use BelongsToAgency;

    public const PASSPORT_PHOTO = 'passport_photo';

    public const PASSPORT_DATA_PAGE = 'passport_data_page';

    public const TYPES = [self::PASSPORT_PHOTO, self::PASSPORT_DATA_PAGE];

    public const LABELS = [self::PASSPORT_PHOTO => 'Passport photo', self::PASSPORT_DATA_PAGE => 'Passport data page'];

    // Every column is set explicitly by CustomerDocumentService.
    protected $guarded = ['*'];

    protected $hidden = ['disk', 'path'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
