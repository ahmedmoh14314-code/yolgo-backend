<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'make' => fake()->randomElement(['تويوتا', 'كيا', 'هيونداي', 'سوزوكي']),
            'model' => fake()->word(),
            'color' => fake()->randomElement(['أبيض', 'أسود', 'فضي', 'أحمر']),
            'plate_number' => fake()->optional()->numerify('######'),
            'seat_count' => fake()->numberBetween(1, 6),
            'year' => fake()->optional()->numberBetween(2000, 2026),
        ];
    }

    /**
     * Attach one exterior vehicle photo (the canonical multi-photo path).
     * Use this for "complete driver" fixtures — a vehicle with no photo now
     * blocks publishing (vehicle_photos_missing).
     */
    public function withPhoto(): static
    {
        return $this->afterCreating(function (Vehicle $vehicle): void {
            VehiclePhoto::create([
                'vehicle_id' => $vehicle->id,
                'kind' => 'exterior',
                'path' => 'vehicle-photos/'.$vehicle->id.'/seed.jpg',
            ]);
        });
    }

    /**
     * Mark the vehicle as archived (owner currently in rider mode).
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'archived_at' => now(),
        ]);
    }
}
