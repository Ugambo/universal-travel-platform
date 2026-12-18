<?php

namespace Database\Factories;

use App\Modules\Agencies\Models\Agency;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Agency> */
class AgencyFactory extends Factory
{
    protected $model = Agency::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company().' Travel';

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'country_code' => 'GB',
            'default_currency' => 'GBP',
            'timezone' => 'Europe/London',
            'email' => $this->faker->companyEmail(),
        ];
    }
}
