<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'password' => 'Password-'.Str::random(12).'1',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (User $user) {
            $user->type ??= User::TYPE_STAFF;
            $user->status ??= User::STATUS_ACTIVE;
            $user->email_verified_at ??= now();
        });
    }

    public function customerOf(int $agencyId): static
    {
        return $this->afterMaking(function (User $user) use ($agencyId) {
            $user->type = User::TYPE_CUSTOMER;
            $user->agency_id = $agencyId;
        });
    }

    public function platform(int $roleId): static
    {
        return $this->afterMaking(function (User $user) use ($roleId) {
            $user->type = User::TYPE_PLATFORM;
            $user->platform_role_id = $roleId;
        });
    }
}
