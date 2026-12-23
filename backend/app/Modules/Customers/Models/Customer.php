<?php

namespace App\Modules\Customers\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToAgency, HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id', 'first_name', 'last_name', 'email', 'phone', 'country_code', 'city', 'date_of_birth',
        'nationality', 'passport_number', 'passport_expiry', 'nin', 'source', 'status', 'notes', 'marketing_opt_in', 'text_updates', 'locale',
    ];

    protected $hidden = ['passport_number', 'nin'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'passport_expiry' => 'date',
            'passport_number' => 'encrypted',
            'nin' => 'encrypted',
            'marketing_opt_in' => 'boolean',
            'text_updates' => 'boolean',
        ];
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CustomerDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class);
    }

    /** @return HasMany<Traveller, $this> */
    public function travellers(): HasMany
    {
        return $this->hasMany(Traveller::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
