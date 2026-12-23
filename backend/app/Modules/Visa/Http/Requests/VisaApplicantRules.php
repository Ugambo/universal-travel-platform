<?php

namespace App\Modules\Visa\Http\Requests;

use App\Modules\Visa\Support\VisaCatalog;
use Illuminate\Validation\Rule;

/**
 * Validation for applicant details, shared by the customer and staff endpoints.
 * The details are the ones most visa forms ask for; the service's passport
 * validity rule is checked by VisaApplicationService, which knows the service.
 */
final class VisaApplicantRules
{
    public static function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'first_name' => [$req, 'string', 'max:100'],
            'last_name' => [$req, 'string', 'max:100'],
            'gender' => [$req, Rule::in(array_keys(VisaCatalog::GENDERS))],
            'email' => [$req, 'email', 'max:255'],
            'phone' => [$req, 'string', 'min:7', 'max:50'],
            'home_address' => [$req, 'string', 'max:500'],
            'date_of_birth' => [$req, 'date', 'before:today', 'after:1900-01-01'],
            'place_of_birth' => [$req, 'string', 'max:150'],
            'marital_status' => ['nullable', Rule::in(array_keys(VisaCatalog::MARITAL_STATUSES))],
            'nationality' => [$req, 'string', 'size:2', 'alpha'],
            'occupation' => [$req, 'string', 'max:150'],
            'employer' => ['nullable', 'string', 'max:300'],
            'passport_number' => [$req, 'string', 'min:5', 'max:30', 'regex:/^[A-Za-z0-9 ]+$/'],
            'passport_issuing_country' => [$req, 'string', 'size:2', 'alpha'],
            'passport_issue_date' => [$req, 'date', 'before_or_equal:today', 'after:date_of_birth'],
            'passport_expiry' => [$req, 'date', 'after:today', 'after:passport_issue_date'],
            'travel_date' => [$req, 'date', 'after:today'],
            'return_date' => ['nullable', 'date', 'after_or_equal:travel_date'],
            'purpose' => [$req, 'string', 'max:2000'],
            'accommodation' => ['nullable', 'string', 'max:500'],
            'funding_source' => [$req, Rule::in(array_keys(VisaCatalog::FUNDING_SOURCES))],
            'sponsor_details' => ['nullable', 'required_if:funding_source,sponsor', 'string', 'max:500'],
            'previous_refusal' => [$req, 'boolean'],
            'refusal_details' => ['nullable', 'required_if_accepted:previous_refusal', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
        ];
    }

    public static function messages(): array
    {
        return [
            'passport_expiry.after' => 'The passport has expired. A valid passport is needed to apply.',
            'passport_number.regex' => 'Use only the letters and digits shown on the passport.',
            'passport_issue_date.after' => 'The issue date must be after the date of birth.',
            'passport_issue_date.before_or_equal' => 'The issue date cannot be in the future.',
            'sponsor_details.required_if' => 'Say who the sponsor is and how they are related to the applicant.',
            'refusal_details.required_if_accepted' => 'Say which country refused the visa, when, and the reason given.',
            'phone.min' => 'Enter a phone number the agency can reach.',
        ];
    }
}
