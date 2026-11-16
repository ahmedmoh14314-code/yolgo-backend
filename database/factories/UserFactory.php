<?php

declare(strict_types=1);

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

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+905'.fake()->unique()->numerify('#########'),
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
            'phone_verified_at' => null,
        ]);
    }

    public function emailUnverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function phoneUnverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone_verified_at' => null,
        ]);
    }

    public function driver(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->account_type = 'driver';
            $user->save();
        });
    }

    /**
     * A user created via Google Sign-In: no phone, a google_id + provider,
     * verified email. Mirrors what GoogleAuthService produces.
     */
    public function googleUser(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone' => null,
            'google_id' => 'google-'.fake()->unique()->numerify('##########'),
            'auth_provider' => 'google',
            'email_verified_at' => now(),
        ]);
    }
}
