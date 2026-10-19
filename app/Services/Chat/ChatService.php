<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Chat read-state and unread-count operations for an accepted booking.
 *
 * Trust rules (docs/trust-sensitive-areas.md):
 *   - Only the rider or the trip driver may mark a thread read.
 *   - Only accepted bookings have a chat thread (matches ContactService
 *     and MessageController gates).
 *   - Authorization is enforced here in the service layer in addition
 *     to any middleware on the route — never trust the route alone.
 */
final class ChatService
{
    /**
     * Set the caller's `*_last_read_at` to now. Idempotent — calling
     * twice in a row leaves the second timestamp identical to (or
     * negligibly newer than) the first.
     */
    public function markRead(User $caller, int $seatRequestId): SeatRequest
    {
        $sr = SeatRequest::with('trip')->findOrFail($seatRequestId);

        // Read gate: caller may mark read on any chat they ever participated
        // in, including past trips. Mirrors MessageController::index.
        $this->authorizeParticipantOnEverAccepted($caller, $sr);

        $isRider = $sr->user_id === $caller->id;
        $column = $isRider ? 'rider_last_read_at' : 'driver_last_read_at';

        $sr->forceFill([$column => Carbon::now()])->save();

        return $sr->fresh();
    }

    /**
     * Constrain an unread query to threads whose trip is still live.
     *
     * `*_last_read_at` is written only when the user actually opens a
     * thread, so a thread that is never opened keeps a NULL marker and
     * every message in it counts forever. Once the trip is completed,
     * cancelled or expired there is no longer anything to act on, so a
     * badge for it can never be cleared by normal use — it just sits
     * there. The messages stay readable in the thread; only the counter
     * stops.
     *
     * Correlated on `seat_requests.trip_id` rather than joining `trips`
     * so the same rule can be applied inside a `withCount` sub-query,
     * where no join is available.
     *
     * @param  Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    public static function whereTripIsLive($query): void
    {
        $query->whereExists(fn ($exists) => $exists
            ->select(DB::raw(1))
            ->from('trips')
            ->whereColumn('trips.id', 'seat_requests.trip_id')
            ->whereNotIn('trips.status', Trip::TERMINAL_STATUSES));
    }

    /**
     * Total unread messages for the caller's active account role.
     *
     * The mobile conversation list is role-specific, so including the
     * inactive role would produce a badge for threads that are not visible
     * until the user switches roles.
     */
    public function unreadSummary(User $caller): int
    {
        return $caller->isDriver()
            ? $this->countUnreadAsDriver($caller->id)
            : $this->countUnreadAsRider($caller->id);
    }

    /**
     * Per-thread unread count for the caller. Returns 0 if the caller
     * is not a participant or the thread isn't accepted (defensive —
     * we never expose this to non-participants anyway, the resource
     * is the only consumer).
     */
    public function unreadCountFor(User $caller, SeatRequest $sr): int
    {
        // Persistent rule: chat exists if it was ever accepted, even if
        // status is now cancelled or trip is completed.
        if ($sr->was_accepted_at === null) {
            return 0;
        }

        // Same rule as the badge: a terminal trip stops counting, so the
        // per-row count and the summary can never disagree.
        if (in_array($sr->trip?->status, Trip::TERMINAL_STATUSES, true)) {
            return 0;
        }

        $isRider = $sr->user_id === $caller->id;
        $isDriver = $sr->trip?->driver_id === $caller->id;

        if (! $isRider && ! $isDriver) {
            return 0;
        }

        $lastReadAt = $isRider
            ? $sr->rider_last_read_at
            : $sr->driver_last_read_at;

        $query = Message::where('seat_request_id', $sr->id)
            ->where('sender_id', '!=', $caller->id);

        if ($lastReadAt !== null) {
            $query->where('created_at', '>', $lastReadAt);
        }

        return $query->count();
    }

    /**
     * Read gate — chat is accessible forever once the booking was ever
     * accepted. Decoupled from current `status` and from trip lifecycle.
     */
    public function authorizeParticipantOnEverAccepted(User $caller, SeatRequest $sr): void
    {
        $isRider = $sr->user_id === $caller->id;
        $isDriver = $sr->trip->driver_id === $caller->id;

        if (! $isRider && ! $isDriver) {
            throw new AuthorizationException('You are not a participant in this booking.');
        }

        if ($sr->was_accepted_at === null) {
            throw new AuthorizationException('Chat actions require an accepted booking.');
        }
    }

    private function countUnreadAsRider(int $userId): int
    {
        // Past chats still contribute as long as they were ever accepted —
        // but only while their trip is live (see whereTripIsLive).
        return DB::table('messages')
            ->join('seat_requests', 'messages.seat_request_id', '=', 'seat_requests.id')
            ->where('seat_requests.user_id', $userId)
            ->whereNotNull('seat_requests.was_accepted_at')
            ->tap(fn ($q) => self::whereTripIsLive($q))
            ->where('messages.sender_id', '!=', $userId)
            ->where(function ($q) {
                $q->whereNull('seat_requests.rider_last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'seat_requests.rider_last_read_at');
            })
            ->count();
    }

    private function countUnreadAsDriver(int $userId): int
    {
        // `trips` is already joined here — driver identity lives on
        // trips.driver_id — so the live-trip rule is a plain predicate
        // rather than the correlated sub-query used elsewhere.
        return DB::table('messages')
            ->join('seat_requests', 'messages.seat_request_id', '=', 'seat_requests.id')
            ->join('trips', 'seat_requests.trip_id', '=', 'trips.id')
            ->where('trips.driver_id', $userId)
            ->whereNotIn('trips.status', Trip::TERMINAL_STATUSES)
            ->whereNotNull('seat_requests.was_accepted_at')
            ->where('messages.sender_id', '!=', $userId)
            ->where(function ($q) {
                $q->whereNull('seat_requests.driver_last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'seat_requests.driver_last_read_at');
            })
            ->count();
    }
}
