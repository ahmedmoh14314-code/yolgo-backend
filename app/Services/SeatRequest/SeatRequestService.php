<?php

declare(strict_types=1);

namespace App\Services\SeatRequest;

use App\Exceptions\CannotBookWithActiveTripException;
use App\Exceptions\StateConflictException;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notification\NotificationDispatchService;
use App\Support\StateMachines\SeatRequestLifecycle;
use App\Support\StateMachines\TripLifecycle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class SeatRequestService
{
    public function __construct(
        private readonly SeatRequestLifecycle $seatRequestLifecycle,
        private readonly TripLifecycle $tripLifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly NotificationDispatchService $notifications,
    ) {}

    public function create(User $rider, int $tripId, int $seatsCount = 1): SeatRequest
    {
        $trip = Trip::findOrFail($tripId);

        if ($trip->driver_id === $rider->id) {
            throw new AuthorizationException('Cannot request a seat on your own trip.');
        }

        // Self-dealing / conflict guard: a user who currently owns an ACTIVE
        // driver trip (published/full/in_progress) cannot book a seat as a
        // rider on ANY trip until they end or cancel their own trip. Enforced
        // server-side regardless of the caller's current account_type — a
        // driver who toggled to rider mode while owning a live trip is still
        // blocked here.
        if ($this->ownsActiveDriverTrip($rider)) {
            throw new CannotBookWithActiveTripException;
        }

        $seatRequest = DB::transaction(function () use ($rider, $tripId, $seatsCount): SeatRequest {
            /** @var Trip $lockedTrip */
            $lockedTrip = Trip::lockForUpdate()->findOrFail($tripId);

            if ($lockedTrip->driver_id === $rider->id) {
                throw new AuthorizationException('Cannot request a seat on your own trip.');
            }

            if ($lockedTrip->status !== Trip::STATUS_PUBLISHED) {
                throw StateConflictException::because('trip_unavailable', __('seat_requests.errors.trip_unavailable'));
            }

            // Block requests on a trip whose departure has already passed,
            // even if it's still `published` (the expire-stale scheduler runs
            // on a 12h grace, so a just-departed trip can linger as published).
            // Mirrors the rider-facing visibility rule (`departure_at > now()`)
            // in TripQueryService so the feed, details, and request paths agree.
            if (! $lockedTrip->departure_at->isFuture()) {
                throw StateConflictException::because('trip_departed', __('seat_requests.errors.trip_departed'));
            }

            if ($lockedTrip->available_seats < $seatsCount) {
                throw StateConflictException::because('not_enough_seats', __('seat_requests.errors.not_enough_seats_for_count'));
            }

            $exists = SeatRequest::where('user_id', $rider->id)
                ->where('trip_id', $lockedTrip->id)
                ->whereIn('status', [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_ACCEPTED])
                ->exists();

            if ($exists) {
                throw StateConflictException::because('duplicate_request', __('seat_requests.errors.duplicate_active'));
            }

            $seatRequest = new SeatRequest;
            $seatRequest->user_id = $rider->id;
            $seatRequest->trip_id = $lockedTrip->id;
            $seatRequest->seats_count = $seatsCount;
            // `active_slot` is the status-aware uniqueness token: it holds
            // "{user}-{trip}" while the request is ACTIVE (pending/accepted) and
            // is cleared to NULL when terminal (rejected/cancelled). The DB
            // unique on this column is the race-safe backstop for "at most one
            // active request per (rider, trip)"; the whereIn guard above gives
            // the clean 409 on the normal path.
            $seatRequest->forceFill([
                'status' => SeatRequest::STATUS_PENDING,
                'active_slot' => self::activeSlot($rider->id, $lockedTrip->id),
            ]);
            $seatRequest->save();

            return $seatRequest;
        }, 3);

        $this->auditLogger->record('trust.transition.seat_request.created', $seatRequest->id, $rider->id, [
            'trip_id' => $tripId,
            'seats_count' => $seatsCount,
        ]);

        // Dispatch AFTER the row is committed — notifications are queued, so
        // this only enqueues and can never roll back the seat request creation.
        $this->notifications->seatRequestCreated($seatRequest);

        return $seatRequest;
    }

    /**
     * Idempotent: if already accepted, returns the request without
     * re-decrementing seats.
     */
    public function accept(User $driver, int $seatRequestId): SeatRequest
    {
        $seatRequest = SeatRequest::with('trip')->findOrFail($seatRequestId);

        $this->authorizeDriver($driver, $seatRequest);
        $this->assertRequesterIsNotSelf($driver, $seatRequest);

        [$result, $changed] = DB::transaction(function () use ($seatRequest): array {
            /** @var Trip $trip */
            $trip = Trip::lockForUpdate()->findOrFail($seatRequest->trip_id);
            /** @var SeatRequest $locked */
            $locked = SeatRequest::lockForUpdate()->findOrFail($seatRequest->id);
            $locked->setRelation('trip', $trip);

            // Idempotent: already accepted → return as-is.
            if ($locked->status === SeatRequest::STATUS_ACCEPTED) {
                return [$locked->fresh(['trip']), false];
            }

            if ($locked->status !== SeatRequest::STATUS_PENDING) {
                throw StateConflictException::because('request_not_pending', __('seat_requests.errors.only_pending_can_be_accepted'));
            }

            if ($trip->status !== Trip::STATUS_PUBLISHED && $trip->status !== Trip::STATUS_FULL) {
                throw StateConflictException::because('trip_unavailable', __('seat_requests.errors.trip_unavailable'));
            }

            // A request can only be accepted while the trip is still future-dated.
            // A just-departed trip may linger as published/full until the expire
            // scheduler runs, but booking decisions must still reject it.
            if (! $trip->departure_at->isFuture()) {
                throw StateConflictException::because('trip_departed', __('seat_requests.errors.trip_departed'));
            }

            $needed = $locked->seats_count ?? 1;
            if ($trip->available_seats < $needed) {
                throw StateConflictException::because('not_enough_seats', __('seat_requests.errors.not_enough_seats'));
            }

            $trip->available_seats -= $needed;
            $trip->save();

            // Last seat taken → mark the trip full. The status write (and the
            // monotonic `was_accepted_at` stamp below) go through the state
            // machines, which own those columns.
            if ($trip->available_seats === 0) {
                $this->tripLifecycle->transition($trip, Trip::STATUS_FULL);
            }

            $updated = $this->seatRequestLifecycle->transition($locked, SeatRequest::STATUS_ACCEPTED);
            $updated->setRelation('trip', $trip);

            return [$updated->fresh(['trip']), true];
        }, 3);

        if ($changed) {
            $this->auditLogger->record('trust.transition.seat_request.accepted', $result->id, $driver->id, [
                'trip_id' => $result->trip_id,
                'seats_count' => $result->seats_count ?? 1,
                'trip_status_after' => $result->trip->status,
            ]);

            // Dispatch AFTER the transaction commits.
            $this->notifications->seatRequestAccepted($result);
        }

        return $result;
    }

    public function reject(User $driver, int $seatRequestId): SeatRequest
    {
        $seatRequest = SeatRequest::with('trip')->findOrFail($seatRequestId);

        $this->authorizeDriver($driver, $seatRequest);
        $this->assertRequesterIsNotSelf($driver, $seatRequest);

        $result = DB::transaction(function () use ($seatRequest): SeatRequest {
            /** @var Trip $trip */
            $trip = Trip::lockForUpdate()->findOrFail($seatRequest->trip_id);
            /** @var SeatRequest $locked */
            $locked = SeatRequest::lockForUpdate()->findOrFail($seatRequest->id);
            $locked->setRelation('trip', $trip);

            // Only pending requests can be rejected; the machine frees the slot
            // (active_slot → NULL) on this terminal transition.
            $updated = $this->seatRequestLifecycle->transition(
                $locked,
                SeatRequest::STATUS_REJECTED,
                'Only pending requests can be rejected.',
            );

            $updated->setRelation('trip', $trip);

            return $updated->fresh(['trip']);
        }, 3);

        $this->auditLogger->record('trust.transition.seat_request.rejected', $seatRequest->id, $driver->id, [
            'trip_id' => $seatRequest->trip_id,
        ]);

        // Dispatch AFTER the state change.
        $this->notifications->seatRequestRejected($result);

        return $result;
    }

    /**
     * Cancel a seat request. Callable by rider (own request) or driver
     * (any request on their trip). Restores seats if the request was
     * accepted, inside a transaction with lockForUpdate.
     */
    public function cancel(User $actor, int $seatRequestId): SeatRequest
    {
        $seatRequest = SeatRequest::with('trip.driver')->findOrFail($seatRequestId);

        $this->authorizeParticipant($actor, $seatRequest);

        if (! in_array($seatRequest->status, [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_ACCEPTED], true)) {
            throw StateConflictException::because('request_not_cancellable', __('seat_requests.errors.only_pending_or_accepted_can_be_cancelled'));
        }

        $result = DB::transaction(function () use ($seatRequest, $actor): array {
            /** @var Trip $trip */
            $trip = Trip::lockForUpdate()->findOrFail($seatRequest->trip_id);
            /** @var SeatRequest $locked */
            $locked = SeatRequest::lockForUpdate()->findOrFail($seatRequest->id);
            $locked->setRelation('trip', $trip);

            $this->authorizeParticipant($actor, $locked);

            if (! in_array($locked->status, [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_ACCEPTED], true)) {
                throw StateConflictException::because('request_not_cancellable', __('seat_requests.errors.only_pending_or_accepted_can_be_cancelled'));
            }

            $wasAccepted = $locked->status === SeatRequest::STATUS_ACCEPTED;

            if ($locked->status === SeatRequest::STATUS_ACCEPTED) {
                // An accepted booking can only be cancelled BEFORE the trip
                // starts (published/full). Once it is in_progress (rider may
                // be mid-trip) or terminal (completed/cancelled/expired) the
                // seat is locked: no restore, no status change.
                $this->assertTripOpenForAcceptedCancellation($trip);

                $trip->available_seats += ($locked->seats_count ?? 1);
                $trip->save();

                // Freeing a seat on a full trip reopens it for requests.
                if ($trip->status === Trip::STATUS_FULL) {
                    $this->tripLifecycle->transition($trip, Trip::STATUS_PUBLISHED);
                }
            }

            $updated = $this->seatRequestLifecycle->transition($locked, SeatRequest::STATUS_CANCELLED);
            $updated->setRelation('trip', $trip);

            return [$updated->fresh(['trip']), $wasAccepted];
        }, 3);

        [$cancelled, $wasAccepted] = $result;

        $cancelledBy = $seatRequest->user_id === $actor->id ? 'rider' : 'driver';

        $this->auditLogger->record('trust.transition.seat_request.cancelled', $seatRequest->id, $actor->id, [
            'trip_id' => $seatRequest->trip_id,
            'cancelled_by' => $cancelledBy,
            'was_accepted' => $wasAccepted,
        ]);

        // Notify the counterpart AFTER commit (targeting owned by the
        // dispatch service — never the actor who cancelled).
        if ($wasAccepted) {
            $this->notifications->bookingCancelled($cancelled, $actor);
        } elseif ($seatRequest->user_id === $actor->id) {
            // A rider withdrawing their own pending request → tell the driver
            // (post-commit), so a request they already saw doesn't silently
            // vanish from their list. Driver-side pending removal goes through
            // reject() and has its own notification — no dispatch here.
            $this->notifications->bookingCancelled($cancelled, $actor, wasAccepted: false);
        }

        return $cancelled;
    }

    /**
     * True when the user currently owns at least one ACTIVE driver trip
     * (published / full / in_progress). Terminal trips
     * (completed / cancelled / expired) do NOT count.
     */
    private function ownsActiveDriverTrip(User $user): bool
    {
        return Trip::where('driver_id', $user->id)
            ->whereIn('status', [
                Trip::STATUS_PUBLISHED,
                Trip::STATUS_FULL,
                Trip::STATUS_IN_PROGRESS,
            ])
            ->exists();
    }

    /**
     * The status-aware uniqueness token stored in `seat_requests.active_slot`
     * while a request is ACTIVE (pending/accepted). Terminal requests store
     * NULL instead, so a rider can re-request the same trip after cancelling
     * or being rejected. A DB unique on this column enforces "at most one
     * active request per (rider, trip)".
     */
    private static function activeSlot(int $userId, int $tripId): string
    {
        return $userId.'-'.$tripId;
    }

    private function authorizeDriver(User $driver, SeatRequest $seatRequest): void
    {
        if ($seatRequest->trip->driver_id !== $driver->id) {
            throw new AuthorizationException('Only the trip driver can perform this action.');
        }
    }

    /**
     * Defensive self-dealing guard: the acting driver must not also be the
     * requester. The own-trip create guard + unique(user_id, trip_id) make
     * a self-booking impossible to create normally, but we assert it here so
     * corrupt/legacy data can never let a driver accept/reject their own
     * request (a way to self-boost). Maps to 403 forbidden.
     */
    private function assertRequesterIsNotSelf(User $driver, SeatRequest $seatRequest): void
    {
        if ($seatRequest->user_id === $driver->id) {
            throw new AuthorizationException('Cannot act on your own seat request.');
        }
    }

    private function authorizeParticipant(User $actor, SeatRequest $seatRequest): void
    {
        $isRider = $seatRequest->user_id === $actor->id;
        $isDriver = $seatRequest->trip->driver_id === $actor->id;

        if (! $isRider && ! $isDriver) {
            throw new AuthorizationException('You are not a participant in this booking.');
        }
    }

    /**
     * Accepted-booking cancellation is permitted only while the trip is
     * still open for changes — published or full. Once the trip is
     * in_progress or terminal (completed/cancelled/expired) the seat is
     * locked. Throws StateConflictException (→ 409 state_conflict) so the
     * caller can surface a clear "too late to cancel" message. Does NOT
     * touch chat (the lifelong chat policy is unaffected — only seat
     * accounting is gated).
     */
    private function assertTripOpenForAcceptedCancellation(Trip $trip): void
    {
        if (! in_array($trip->status, [Trip::STATUS_PUBLISHED, Trip::STATUS_FULL], true)) {
            throw StateConflictException::because('booking_cancel_window_closed',
                __('seat_requests.errors.cannot_cancel_after_start')
            );
        }
    }
}
