<?php

declare(strict_types=1);

namespace App\Support\StateMachines;

use App\Exceptions\StateConflictException;
use App\Models\SeatRequest;

/**
 * The single source of truth for seat-request status transitions.
 *
 * `transition()` owns every status-coupled trust field on the seat request:
 *   - `status` itself (guarded by the map below);
 *   - `active_slot` — the status-aware uniqueness token. It is cleared to NULL
 *     on any terminal transition (rejected / cancelled) so the rider can
 *     re-request that trip. Keeping this clearing in one place fixes the
 *     previously-uncentralised invariant where `TripService::cancelTrip` bulk-
 *     cancelled requests without freeing the slot;
 *   - `was_accepted_at` — stamped once on acceptance and never overwritten
 *     (monotonic). Chat read access keys off this column, so it must stay
 *     stable for the row's whole lifetime, even after a later cancellation.
 *
 * Creation (`pending` + slot acquisition) is NOT a transition (no from-state)
 * and stays in SeatRequestService. Audit logging stays in the service, AFTER
 * the surrounding commit (see `trust-flows` notes); this class only guards +
 * writes.
 */
final class SeatRequestLifecycle
{
    /**
     * Allowed `from => [to, ...]` edges. Terminal statuses map to an empty
     * list. Any (from, to) pair not present here is illegal.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        SeatRequest::STATUS_PENDING => [
            SeatRequest::STATUS_ACCEPTED,
            SeatRequest::STATUS_REJECTED,
            SeatRequest::STATUS_CANCELLED,
        ],
        SeatRequest::STATUS_ACCEPTED => [
            SeatRequest::STATUS_CANCELLED,
        ],
        SeatRequest::STATUS_REJECTED => [],
        SeatRequest::STATUS_CANCELLED => [],
    ];

    /** Terminal statuses: reaching one frees the active slot. */
    private const TERMINAL = [
        SeatRequest::STATUS_REJECTED,
        SeatRequest::STATUS_CANCELLED,
    ];

    /**
     * Validate and apply a status transition, persisting the seat request.
     *
     * @param  string|null  $conflictMessage  Caller-supplied, user-facing
     *                                        Arabic message surfaced when the transition is illegal; falls back to
     *                                        a generic message.
     *
     * @throws StateConflictException when `$to` is not reachable from the
     *                                request's current status (maps to 409 state_conflict).
     */
    public function transition(SeatRequest $seatRequest, string $to, ?string $conflictMessage = null): SeatRequest
    {
        $allowed = self::TRANSITIONS[$seatRequest->status] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw StateConflictException::because(
                'seat_request_invalid_transition',
                $conflictMessage ?? __('seat_requests.errors.invalid_transition')
            );
        }

        // Direct assignment (not fill()) — these columns are intentionally out
        // of $fillable and are owned by this state machine.
        $seatRequest->status = $to;

        if (in_array($to, self::TERMINAL, true)) {
            $seatRequest->active_slot = null;
        }

        if ($to === SeatRequest::STATUS_ACCEPTED) {
            // Monotonic: set once, never shifted on a (defensive) re-accept.
            $seatRequest->was_accepted_at = $seatRequest->was_accepted_at ?? now();
        }

        $seatRequest->save();

        return $seatRequest;
    }
}
