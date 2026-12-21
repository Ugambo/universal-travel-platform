<?php

namespace App\Modules\Visa\Http\Requests;

/** Validation for applicant details, shared by the customer and staff endpoints. */
final class VisaApplicantRules
{
    public static function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'first_name' => [$req, 'string', 'max:100'],
            'last_name' => [$req, 'string', 'max:100'],
            'email' => [$req, 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'date_of_birth' => [$req, 'date', 'before:today', 'after:1900-01-01'],
            'nationality' => [$req, 'string', 'size:2', 'alpha'],
            'passport_number' => [$req, 'string', 'min:5', 'max:30', 'regex:/^[A-Za-z0-9 ]+$/'],
            'passport_expiry' => [$req, 'date', 'after:today'],
            'travel_date' => ['nullable', 'date', 'after:today'],
            'return_date' => ['nullable', 'date', 'after_or_equal:travel_date'],
            'purpose' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function messages(): array
    {
        return [
            'passport_expiry.after' => 'The passport has expired. A valid passport is needed to apply.',
            'passport_number.regex' => 'Use only the letters and digits shown on the passport.',
        ];
    }
}
