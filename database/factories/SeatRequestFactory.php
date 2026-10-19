<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeatRequest>
 */
class SeatRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'trip_id' => Trip::factory(),
            'status' => SeatRequest::STATUS_PENDING,
        ];
    }

    /**
     * An accepted booking, fabricated to match what the real
     * SeatRequestService::accept() produces: status=accepted AND a
     * stamped `was_accepted_at`. The chat read/write gates key off
     * `was_accepted_at` (not `status`), so a fixture that only sets
     * `status` would be unreachable by chat — use this state whenever a
     * test needs a chat-capable accepted booking.
     */
    public function accepted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SeatRequest::STATUS_ACCEPTED,
            'was_accepted_at' => now(),
        ]);
    }
}
