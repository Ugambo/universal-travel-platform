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
            // Completes the row from one of the booking customer's saved travellers (passport included, server-side).
            'travellers.*.saved_traveller_id' => ['nullable', 'integer'],
            'save_to_profile' => ['sometimes', 'boolean'],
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
        // validated() builds nested rows in rule order, so a key that only a later row
        // has (id, saved_traveller_id) would put that row first: restore the sent order.
        $rows = $this->validated('travellers');
        ksort($rows);

        return array_map(function (array $t) {
            if (isset($t['nationality'])) {
                $t['nationality'] = strtoupper($t['nationality']);
            }
            if (isset($t['passport_number'])) {
                $t['passport_number'] = strtoupper($t['passport_number']);
            }

            return $t;
        }, array_values($rows));
    }

    public function saveToProfile(): bool
    {
        return $this->boolean('save_to_profile');
    }
}
