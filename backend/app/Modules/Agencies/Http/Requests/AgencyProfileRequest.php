<?php

namespace App\Modules\Agencies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Agency identity & contact profile. Used by agency admins and platform admins. */
class AgencyProfileRequest extends FormRequest
{
    public static function profileRules(bool $creating = false): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'default_currency' => [$req, 'string', 'size:3', 'alpha'],
            'timezone' => [$req, 'string', 'timezone:all'],
            'locale' => ['sometimes', 'string', 'max:10'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'whatsapp' => ['nullable', 'string', 'max:50', 'regex:/^\+?[0-9 ]{6,20}$/'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function rules(): array
    {
        return self::profileRules();
    }

    public function profile(): array
    {
        $data = $this->validated();
        foreach (['default_currency', 'country_code'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = strtoupper($data[$key]);
            }
        }

        return $data;
    }
}
