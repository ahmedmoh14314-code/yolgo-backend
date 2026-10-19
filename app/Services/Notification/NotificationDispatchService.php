<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\NewMessage;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\SeatRequestRejected;
use App\Notifications\TripCancelled;
use App\Notifications\TripCompleted;
use App\Notifications\TripStarted;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * The single owner of recipient targeting for trust-sensitive notifications.
 *
 * "Wrong recipient = privacy breach" is a trust rule (see rakeb-trust-flows).
 * Centralising the "who receives this event" decision here means there is one
 * audited place to reason about it, instead of each domain service hand-picking
 * `->notify()` targets.
 *
 * The notifications themselves implement ShouldQueue, so each `notify()` here
 * enqueues onto the Redis queue and returns immediately — the actual FCM /
 * database write happens on the worker and never blocks the API request. A
 * failure to enqueue (or send) therefore cannot roll back the already-committed
 * state change; callers invoke these methods AFTER commit.
 *
 * This service does NOT decide WHETHER an event happened (that's the domain
 * service's job) and does NOT change any state — it only routes notifications.
 */
final class NotificationDispatchService
{
    /** Seat request created → the trip's driver only. */
    public function seatRequestCreated(SeatRequest $seatRequest): void
    {
        $seatRequest->loadMissing('user', 'trip.driver');

        $seatRequest->trip->driver?->notify(new SeatRequestCreated($seatRequest));
    }

    /** Seat request accepted → the requesting rider only. */
    public function seatRequestAccepted(SeatRequest $seatRequest): void
    {
        $seatRequest->loadMissing('user', 'trip.driver');

        $seatRequest->user?->notify(new SeatRequestAccepted($seatRequest));
    }

    /** Seat request rejected → the requesting rider only. */
    public function seatRequestRejected(SeatRequest $seatRequest): void
    {
        $seatRequest->loadMissing('user');

        $seatRequest->user?->notify(new SeatRequestRejected($seatRequest));
    }

    /**
     * Booking cancelled → the COUNTERPART only, never the actor who cancelled.
     * Targeting is derived here so the "who is the other party" decision lives
     * in one place. `$wasAccepted = false` marks a pending-request withdrawal
     * (rider pulled their request before the driver answered) — same event
     * type on the wire, different copy.
     */
    public function bookingCancelled(SeatRequest $seatRequest, User $actor, bool $wasAccepted = true): void
    {
        $seatRequest->loadMissing('trip.driver', 'user');

        $cancelledByRider = $seatRequest->user_id === $actor->id;
        $counterpart = $cancelledByRider ? $seatRequest->trip->driver : $seatRequest->user;

        if ($counterpart === null || $counterpart->id === $actor->id) {
            return;
        }

        $counterpart->notify(new BookingCancelled(
            $seatRequest,
            $cancelledByRider ? 'rider' : 'driver',
            $wasAccepted,
        ));
    }

    /** Trip started → every accepted rider only. */
    public function tripStarted(Trip $trip): void
    {
        $this->toAcceptedRiders($trip, static fn (SeatRequest $sr): Notification => new TripStarted($trip, $sr->id));
    }

    /** Trip completed → every accepted rider only. */
    public function tripCompleted(Trip $trip): void
    {
        $this->toAcceptedRiders($trip, static fn (SeatRequest $sr): Notification => new TripCompleted($trip, $sr->id));
    }

    /**
     * Trip cancelled → every rider who held an accepted booking.
     *
     * Unlike started/completed, the accepted set CANNOT be re-queried here: by
     * the time this runs the bulk-cancel has already flipped those rows to
     * `cancelled`. The caller captures the accepted riders BEFORE the
     * cancellation commit and passes them in.
     *
     * @param  iterable<SeatRequest>  $acceptedRiders
     */
    public function tripCancelled(Trip $trip, iterable $acceptedRiders): void
    {
        foreach ($acceptedRiders as $seatRequest) {
            $this->safeNotify($seatRequest->user, new TripCancelled($trip), $trip->id, $seatRequest->id);
        }
    }

    /** New chat message → the counterpart of the booking only, never the sender. */
    public function newMessage(Message $message): void
    {
        $message->loadMissing('seatRequest.trip.driver', 'seatRequest.user');

        $seatRequest = $message->seatRequest;
        if ($seatRequest === null) {
            return;
        }

        $counterpart = $message->sender_id === $seatRequest->user_id
            ? $seatRequest->trip->driver
            : $seatRequest->user;

        if ($counterpart === null || $counterpart->id === $message->sender_id) {
            return;
        }

        try {
            $counterpart->notify(new NewMessage($message));
        } catch (\Throwable $e) {
            Log::warning('trust.notify.new_message.failed', [
                'message_id' => $message->id,
                'seat_request_id' => $seatRequest->id,
                'recipient_id' => $counterpart->id,
                'error_class' => $e::class,
            ]);
        }
    }

    /**
     * Fan a trip-lifecycle notification out to every ACCEPTED rider, querying
     * the accepted set directly (valid for started/completed, where those rows
     * are still `accepted`).
     *
     * @param  callable(SeatRequest): Notification  $make
     */
    private function toAcceptedRiders(Trip $trip, callable $make): void
    {
        $accepted = $trip->seatRequests()
            ->where('status', SeatRequest::STATUS_ACCEPTED)
            ->with('user')
            ->get();

        foreach ($accepted as $seatRequest) {
            $this->safeNotify($seatRequest->user, $make($seatRequest), $trip->id, $seatRequest->id);
        }
    }

    /**
     * Enqueue a single recipient's notification, swallowing a per-recipient
     * enqueue failure so it can never block the other recipients or fail the
     * already-committed request (mirrors the prior multi-recipient behaviour).
     */
    private function safeNotify(?User $recipient, Notification $notification, int $tripId, int $seatRequestId): void
    {
        if ($recipient === null) {
            return;
        }

        try {
            $recipient->notify($notification);
        } catch (\Throwable $e) {
            Log::warning('trust.notify.trip_lifecycle.failed', [
                'trip_id' => $tripId,
                'seat_request_id' => $seatRequestId,
                'rider_id' => $recipient->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
