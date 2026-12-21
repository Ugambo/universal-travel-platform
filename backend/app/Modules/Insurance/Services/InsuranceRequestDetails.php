<?php

namespace App\Modules\Insurance\Services;

use App\Modules\Bookings\Contracts\ServiceDetailsHandler;
use App\Modules\Bookings\Support\Money;
use App\Modules\Insurance\Models\InsurancePlan;
use App\Modules\Insurance\Support\InsuranceCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A travel insurance quote request: one of the agency's plans, or a request
 * for the agency to recommend one. Travellers' ages are needed because
 * insurers price and accept cover by age. The insurer issues the policy; the
 * agency replies with a quotation.
 */
class InsuranceRequestDetails implements ServiceDetailsHandler
{
    public function normalize(?array $input, array $party, bool $public): ?array
    {
        if ($input === null) {
            if ($public) {
                throw ValidationException::withMessages(['details' => 'Enter your trip dates, destination and the travellers\' ages.']);
            }

            return null;
        }

        $travellers = $party['adults'] + $party['children'] + $party['infants'];
        $today = now()->toDateString();
        $v = Validator::make($input, [
            'plan_slug' => ['nullable', 'string', 'max:150'],
            'destination' => ['required', 'string', 'max:200'],
            'region' => ['nullable', Rule::in(array_keys(InsuranceCatalog::REGIONS))],
            'start_date' => ['required', 'date_format:Y-m-d', ...($public ? ['after_or_equal:'.$today] : []), 'before_or_equal:'.now()->addYear()->toDateString()],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'traveller_ages' => ['required', 'array', 'min:1', 'max:'.InsuranceCatalog::MAX_TRAVELLERS],
            'traveller_ages.*' => ['required', 'integer', 'min:0', 'max:120'],
            'pre_existing_conditions' => ['sometimes', 'boolean'],
        ], [
            'end_date.after_or_equal' => 'The cover must end on or after the start date.',
            'traveller_ages.required' => 'Enter the age of each traveller.',
        ], ['start_date' => 'cover start date', 'end_date' => 'cover end date']);

        $plan = null;
        $v->after(function ($v) use ($input, $travellers, &$plan) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $ages = array_map('intval', $input['traveller_ages']);
            if (count($ages) !== $travellers) {
                $v->errors()->add('traveller_ages', "Enter one age for each of the {$travellers} traveller(s).");
            }
            $days = CarbonImmutable::parse($input['start_date'])->diffInDays(CarbonImmutable::parse($input['end_date'])) + 1;
            if ($days > InsuranceCatalog::MAX_DAYS) {
                $v->errors()->add('end_date', 'Cover can be requested for at most '.InsuranceCatalog::MAX_DAYS.' days.');
            }
            if (! filled($input['plan_slug'] ?? null)) {
                return;
            }
            $plan = InsurancePlan::query()->published()->where('slug', $input['plan_slug'])->first();
            if (! $plan) {
                $v->errors()->add('plan_slug', 'This plan is not available.');

                return;
            }
            if ($plan->max_trip_days && $plan->plan_type !== 'annual_multi_trip' && $days > $plan->max_trip_days) {
                $v->errors()->add('end_date', "{$plan->name} covers trips of up to {$plan->max_trip_days} days.");
            }
            $outside = array_filter($ages, fn ($a) => ($plan->min_age !== null && $a < $plan->min_age) || ($plan->max_age !== null && $a > $plan->max_age));
            if ($outside) {
                $v->errors()->add('traveller_ages', "{$plan->name} accepts travellers aged ".($plan->min_age ?? 0).'–'.($plan->max_age ?? 120).'. Choose another plan or ask the agency to recommend one.');
            }
        });
        if ($v->fails()) {
            throw ValidationException::withMessages(collect($v->errors()->messages())->mapWithKeys(fn ($m, $k) => ["details.$k" => $m])->all());
        }

        $ages = array_map('intval', $input['traveller_ages']);
        $days = (int) CarbonImmutable::parse($input['start_date'])->diffInDays(CarbonImmutable::parse($input['end_date'])) + 1;
        $details = [
            'plan' => null,
            'destination' => trim($input['destination']),
            'region' => $input['region'] ?? null,
            'start_date' => $input['start_date'],
            'end_date' => $input['end_date'],
            'days' => $days,
            'traveller_ages' => $ages,
            'pre_existing_conditions' => (bool) ($input['pre_existing_conditions'] ?? false),
            'indicative' => null,
        ];
        if ($plan) {
            $details['plan'] = ['id' => $plan->id, 'slug' => $plan->slug, 'name' => $plan->name, 'insurer_name' => $plan->insurer_name, 'plan_type' => $plan->plan_type];
            if ($plan->price !== null) {
                $unit = Money::toMinor($plan->price);
                $minor = match ($plan->price_basis) {
                    'per_traveller_per_day' => $unit * count($ages) * $days,
                    'per_policy' => $unit,
                    default => $unit * count($ages),
                };
                // The agency's listed price, for reference only. The insurer's quote decides.
                $details['indicative'] = ['currency' => $plan->currency, 'price' => $plan->price, 'price_basis' => $plan->price_basis, 'total' => Money::format($minor)];
            }
        }

        return [
            'details' => $details,
            'booking' => [
                'travel_date' => $input['start_date'],
                'return_date' => $input['end_date'],
                'destination_text' => mb_substr($details['destination'], 0, 200),
            ],
        ];
    }
}
