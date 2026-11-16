<?php

declare(strict_types=1);

namespace App\Services\Trip;

use App\Exceptions\DriverNotEligibleException;
use App\Exceptions\StateConflictException;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Driver\DriverEligibilityService;
use App\Services\Notification\NotificationDispatchService;
use App\Support\StateMachines\TripLifecycle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TripService
{
    public function __construct(
        private readonly DriverEligibilityService $eligibility,
        private readonly TripLifecycle $tripLifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly NotificationDispatchService $notifications,
    ) {}

    /**
     * @param  array{origin_city: string, origin_area: string, destination_city: string, destination_area: string, departure_at: string, available_seats: int, price: int, notes: ?string}  $data
     */
    public function publish(User $user, array $data): Trip
    {
        $result = $this->eligibility->check($user);

        if (! $result['can_publish']) {
            throw new DriverNotEligibleException(
                'User is not eligible to publish a trip.',
                $result['blockers'],
            );
        }

        $trip = DB::transaction(function () use ($user, $data): Trip {
            $trip = new Trip($data);
            $trip->driver_id = $user->id;
            $trip->forceFill(['status' => Trip::STATUS_PUBLISHED]);
            $trip->save();

            return $trip;
        });

        $this->auditLogger->record('trust.transition.trip.published', $trip->id, $user->id, [
            'available_seats' => (int) $trip->available_seats,
        ]);

        return $trip;
    }

    /**
     * Driver edits their own trip.
     *
     * Rules:
     *   - Only the trip's driver can edit it.
     *   - Trip must not be cancelled or completed.
     *   - Edit is blocked if `departure_at` is less than 4 hours away
     *     AND the trip has at least one accepted rider. With no
     *     accepted riders the driver can edit up to departure — there
     *     are no riders whose plans would be disrupted.
     *   - `available_seats`, when provided, cannot drop below the number
     *     of currently-accepted seat requests on the trip.
     *
     * @param  array{price?: int, available_seats?: int, departure_at?: string, notes?: string|null}  $data
     */
    public function updateTrip(User $driver, int $tripId, array $data): Trip
    {
        return DB::transaction(function () use ($driver, $tripId, $data): Trip {
            $trip = Trip::with(['driver.vehicle.photos'])->lockForUpdate()->findOrFail($tripId);

            if ($trip->driver_id !== $driver->id) {
                throw new AuthorizationException('Only the trip driver can edit the trip.');
            }

            if ($trip->status === Trip::STATUS_CANCELLED || $trip->status === Trip::STATUS_COMPLETED) {
                throw StateConflictException::because('trip_ended', __('trips.errors.ended_cannot_edit'));
            }

            // Sum of seats actually booked by accepted requests. A single
            // request may book multiple seats, so we must use SUM(seats_count),
            // NOT the COUNT of requests — otherwise a 3-seat accepted booking
            // reads as "1 seat" and the capacity floor below would let the
            // driver shrink the trip beneath the real booked total, corrupting
            // seat integrity. `seats_count` is non-null with a database default,
            // so aggregate it in SQL instead of hydrating every accepted row.
            $acceptedSeats = (int) $trip->seatRequests()
                ->where('status', SeatRequest::STATUS_ACCEPTED)
                ->sum('seats_count');

            // 4-hour restriction applies only when riders have been accepted.
            // Without riders, there is no one whose plans would be disrupted.
            // Uses now() (not native time()) so the rule honours Carbon test
            // time and stays consistent with the rest of the service.
            $departureTs = $trip->departure_at instanceof \DateTimeInterface
                ? $trip->departure_at->getTimestamp()
                : (int) strtotime((string) $trip->departure_at);
            if ($acceptedSeats > 0 && $departureTs - now()->getTimestamp() < 4 * 3600) {
                throw StateConflictException::because('trip_edit_window_closed',
                    __('trips.errors.edit_window_closed')
                );
            }

            // Seat-count constraints (only when the driver is changing capacity):
            //   - CEILING: available_seats cannot exceed the vehicle's seat_count.
            //     This mirrors the create-time cap in StoreTripRequest, enforced
            //     here as a business rule because it depends on the trip's
            //     vehicle (the driver's single vehicle, eager-loaded above via
            //     with(['driver.vehicle.photos']) — no extra query).
            //   - FLOOR: available_seats cannot drop below the accepted seat total.
            if (array_key_exists('available_seats', $data)) {
                $requested = (int) $data['available_seats'];

                $capacity = $trip->driver->vehicle?->seat_count;
                if ($capacity !== null && $requested > $capacity) {
                    throw StateConflictException::because('trip_seats_exceed_capacity',
                        __('trips.errors.seats_exceed_capacity')
                    );
                }

                if ($requested < $acceptedSeats) {
                    throw StateConflictException::because('trip_seats_below_accepted',
                        __('trips.errors.seats_below_accepted')
                    );
                }
            }

            // Only persist the fields the client actually sent.
            $allowed = ['price', 'currency', 'available_seats', 'departure_at', 'notes', 'features', 'is_women_only'];
            $payload = array_intersect_key($data, array_flip($allowed));

            if (! empty($payload)) {
                $trip->fill($payload);
                $trip->save();
            }

            return $trip->fresh(['driver.vehicle.photos']);
        }, 3);
    }

    /**
     * Driver cancels the entire trip. All pending + accepted requests are
     * cancelled. Accepted riders are notified.
     */
    public function cancelTrip(User $driver, int $tripId): Trip
    {
        $trip = Trip::with(['driver.vehicle.photos'])->findOrFail($tripId);

        if ($trip->driver_id !== $driver->id) {
            throw new AuthorizationException('Only the trip driver can cancel the trip.');
        }

        $acceptedRiders = $this->applyCancellation($trip);

        $this->auditLogger->record('trust.transition.trip.cancelled', $trip->id, $driver->id, [
            'accepted_riders_affected' => $acceptedRiders->count(),
        ]);

        return $trip->fresh(['driver.vehicle.photos']);
    }

    /**
     * The cancellation MECHANICS shared by the driver-cancel and admin-cancel
     * paths: status guards, bulk-cancel every active seat request, transition
     * the trip to cancelled, and notify the (pre-captured) accepted riders.
     *
     * Does NOT check authorization or write the actor-specific audit row — the
     * caller owns those (the driver path checks ownership + writes a trust audit;
     * the admin path is authorized by role + writes an admin audit). Only
     * published/full trips are cancellable.
     *
     * @return Collection<int, SeatRequest> the accepted riders that were notified
     */
    public function applyCancellation(Trip $trip): Collection
    {
        $acceptedRiders = DB::transaction(function () use ($trip): Collection {
            /** @var Trip $lockedTrip */
            $lockedTrip = Trip::lockForUpdate()->findOrFail($trip->id);

            if ($lockedTrip->status === Trip::STATUS_CANCELLED) {
                throw StateConflictException::because('trip_already_cancelled', __('trips.errors.already_cancelled'));
            }

            if ($lockedTrip->status === Trip::STATUS_COMPLETED) {
                throw StateConflictException::because('trip_already_completed', __('trips.errors.already_completed'));
            }

            if ($lockedTrip->status === Trip::STATUS_EXPIRED) {
                throw StateConflictException::because('trip_expired', __('trips.errors.expired_cannot_cancel'));
            }

            if ($lockedTrip->status === Trip::STATUS_IN_PROGRESS) {
                throw StateConflictException::because('trip_in_progress', __('trips.errors.active_cannot_cancel'));
            }

            // Collect accepted riders AFTER the trip lock and BEFORE the bulk
            // cancel so the notification list is authoritative and cannot
            // diverge from the rows we actually transition.
            $acceptedRiders = $lockedTrip->seatRequests()
                ->where('status', SeatRequest::STATUS_ACCEPTED)
                ->with('user')
                ->get();

            // Bulk-cancel every active request. `active_slot` is cleared to
            // NULL alongside the status so the terminal-status invariant holds
            // (terminal request ⇒ no active slot) — matching what
            // SeatRequestLifecycle::transition() does on the per-request paths.
            // Kept as a single guarded bulk update (not a per-row transition
            // loop) for the same reason the expire-stale scheduler is: it is
            // race-safe via the status guard and avoids N queries.
            $lockedTrip->seatRequests()
                ->whereIn('status', [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_ACCEPTED])
                ->update([
                    'status' => SeatRequest::STATUS_CANCELLED,
                    'active_slot' => null,
                ]);

            // Authoritative status write goes through the state machine. The
            // four specific pre-checks above guarantee the trip is
            // published/full here, so this transition is always legal.
            $this->tripLifecycle->transition($lockedTrip, Trip::STATUS_CANCELLED);

            return $acceptedRiders;
        }, 3);

        $this->notifications->tripCancelled($trip->fresh(['driver.vehicle.photos']), $acceptedRiders);

        return $acceptedRiders;
    }

    /**
     * Driver starts their own trip (published|full -> in_progress).
     * Accepted riders are notified that the trip has departed.
     */
    public function start(User $driver, int $tripId): Trip
    {
        $trip = DB::transaction(function () use ($driver, $tripId): Trip {
            $trip = Trip::with(['driver.vehicle.photos'])->lockForUpdate()->findOrFail($tripId);

            if ($trip->driver_id !== $driver->id) {
                throw new AuthorizationException('Only the trip driver can start this trip.');
            }

            $this->tripLifecycle->transition($trip, Trip::STATUS_IN_PROGRESS, __('trips.errors.cannot_start'), 'trip_cannot_start');

            return $trip->fresh(['driver.vehicle.photos']);
        }, 3);

        $this->auditLogger->record('trust.transition.trip.started', $trip->id, $driver->id);

        // The status is already committed; notifications are queued and never
        // undo it.
        $this->notifications->tripStarted($trip);

        return $trip;
    }

    /**
     * Driver marks their own trip completed (in_progress -> completed).
     * Accepted riders are notified that the trip is over (rating opens).
     */
    public function complete(User $driver, int $tripId): Trip
    {
        $trip = DB::transaction(function () use ($driver, $tripId): Trip {
            $trip = Trip::with(['driver.vehicle.photos'])->lockForUpdate()->findOrFail($tripId);

            if ($trip->driver_id !== $driver->id) {
                throw new AuthorizationException('Only the trip driver can complete this trip.');
            }

            $this->tripLifecycle->transition($trip, Trip::STATUS_COMPLETED, __('trips.errors.not_in_progress'), 'trip_not_in_progress');

            return $trip->fresh(['driver.vehicle.photos']);
        }, 3);

        $this->auditLogger->record('trust.transition.trip.completed', $trip->id, $driver->id);

        $this->notifications->tripCompleted($trip);

        return $trip;
    }
}
