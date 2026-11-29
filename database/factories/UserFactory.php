<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid7(),
            'tenant_id' => null,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('0812########'),
            'email_verified_at' => now(),
            'pdp_consent_at' => now(),
            'password' => static::$password ??= Hash::make('Password123!'),
            'status' => 'active',
            'remember_token' => Str::random(10),
        ];
    }
}
