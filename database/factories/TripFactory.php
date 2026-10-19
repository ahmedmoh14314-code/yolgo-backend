<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'driver_id' => User::factory(),
            'origin_city' => fake()->randomElement(['دمشق', 'حلب', 'حمص', 'اللاذقية']),
            'origin_area' => fake()->word(),
            'destination_city' => fake()->randomElement(['دمشق', 'حلب', 'حمص', 'اللاذقية']),
            'destination_area' => fake()->word(),
            'departure_at' => now()->addDays(fake()->numberBetween(1, 14)),
            'available_seats' => fake()->numberBetween(1, 4),
            'price' => fake()->numberBetween(10000, 200000),
            'notes' => fake()->optional()->sentence(),
            'status' => Trip::STATUS_PUBLISHED,
        ];
    }
}
