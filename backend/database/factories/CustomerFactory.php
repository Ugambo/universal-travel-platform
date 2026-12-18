<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Customer> Requires an agency context (TenantContext::runAs). */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->phoneNumber(),
            'country_code' => $this->faker->countryCode(),
            'city' => $this->faker->city(),
            'source' => 'admin',
            'status' => 'active',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Customer $customer) {
            $customer->reference ??= 'CUS-'.strtoupper(Str::random(8));
        });
    }
}
