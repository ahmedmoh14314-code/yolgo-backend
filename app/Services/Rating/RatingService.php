<?php

declare(strict_types=1);

namespace App\Services\Rating;

use App\Models\DriverRating;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RatingService
{
    /**
     * Create or update the caller's rating of a driver.
     *
     * Authorization (all → 422 validation_error, field=seat_request_id):
     *   - caller cannot rate themselves;
     *   - the seat request must belong to the caller;
     *   - it must be on a trip owned by {driverId};
     *   - it must be accepted;
     *   - the trip must be completed (driver- or system-completed).
     *
     * One rating per seat_request (DB unique) — a repeat call edits in place.
     *
     * @param  array{seat_request_id: int, rating: int, comment?: string|null}  $data
     */
    public function rate(User $caller, int $driverId, array $data): DriverRating
    {
        // Explicit self-rating guard — checked before loading the booking so
        // a forged self-booking can never reach the write.
        if ($caller->id === $driverId) {
            throw ValidationException::withMessages([
                'seat_request_id' => __('ratings.errors.self_rating'),
            ]);
        }

        $seatRequestId = (int) $data['seat_request_id'];

        /** @var SeatRequest $seatRequest */
        $seatRequest = SeatRequest::with('trip')->findOrFail($seatRequestId);

        if ($seatRequest->user_id !== $caller->id) {
            throw ValidationException::withMessages([
                'seat_request_id' => __('ratings.errors.not_your_booking'),
            ]);
        }
        if ($seatRequest->trip->driver_id !== $driverId) {
            throw ValidationException::withMessages([
                'seat_request_id' => __('ratings.errors.wrong_driver'),
            ]);
        }
        if ($seatRequest->status !== SeatRequest::STATUS_ACCEPTED) {
            throw ValidationException::withMessages([
                'seat_request_id' => __('ratings.errors.not_accepted'),
            ]);
        }
        // A rating must reflect a ride that actually happened. Auto-completed
        // trips also land on STATUS_COMPLETED, so this covers both driver- and
        // system-completion.
        if ($seatRequest->trip->status !== Trip::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'seat_request_id' => __('ratings.errors.trip_not_completed'),
            ]);
        }

        return DB::transaction(fn (): DriverRating => DriverRating::updateOrCreate(
            [
                'rater_user_id' => $caller->id,
                'seat_request_id' => $seatRequestId,
            ],
            [
                'driver_user_id' => $driverId,
                'rating' => (int) $data['rating'],
                'comment' => $data['comment'] ?? null,
            ],
        ));
    }
}
