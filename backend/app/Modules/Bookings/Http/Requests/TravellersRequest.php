<?php

namespace App\Modules\Bookings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TravellersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'travellers' => ['present', 'array', 'max:100'],
            'travellers.*.id' => ['nullable', 'integer'],
            'travellers.*.traveller_type' => ['required', 'in:adult,child,infant'],
            'travellers.*.title' => ['nullable', 'in:Mr,Mrs,Ms,Miss,Mstr,Dr,Prof,Alhaji,Hajia'],
            'travellers.*.first_name' => ['required', 'string', 'max:100'],
            'travellers.*.last_name' => ['required', 'string', 'max:100'],
            'travellers.*.date_of_birth' => ['nullable', 'date', 'before:today'],
            'travellers.*.gender' => ['nullable', 'in:female,male,other,unspecified'],
            'travellers.*.nationality' => ['nullable', 'string', 'size:2', 'alpha'],
            'travellers.*.passport_number' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'travellers.*.passport_expiry' => ['nullable', 'date'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function travellers(): array
    {
        return array_map(function (array $t) {
            if (isset($t['nationality'])) {
                $t['nationality'] = strtoupper($t['nationality']);
            }
            if (isset($t['passport_number'])) {
                $t['passport_number'] = strtoupper($t['passport_number']);
            }

            return $t;
        }, $this->validated('travellers'));
    }
}
