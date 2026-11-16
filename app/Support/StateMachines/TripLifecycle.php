<?php

declare(strict_types=1);

namespace App\Support\StateMachines;

use App\Exceptions\StateConflictException;
use App\Models\Trip;

/**
 * The single source of truth for trip status transitions.
 *
 * `transition()` is the only sanctioned way to write `Trip::$status` on the
 * interactive paths (publish-creation aside — a freshly-created trip is born
 * `published`, which is not a transition). It validates the move against the
 * map below and persists it, so the scattered `in_array(...)` guards that used
 * to live in each TripService method now have one owner.
 *
 * The `trips:expire-stale` scheduler is the one deliberate exception: it
 * applies `published|full → expired` and `in_progress → completed` as a
 * race-safe, lock-and-re-assert *bulk* update (it also stamps companion
 * columns `expired_at` / `auto_completed_at`). Those edges are still listed
 * here as the authoritative lifecycle; the scheduler enforces them via its own
 * `whereIn` guard rather than looping per-row.
 *
 * Audit logging stays in the calling service, AFTER the surrounding commit —
 * see `trust-flows` notes. This class does not log; it only guards + writes.
 */
final class TripLifecycle
{
    /**
     * Allowed `from => [to, ...]` edges. Terminal statuses map to an empty
     * list. Any (from, to) pair not present here is illegal.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        Trip::STATUS_PUBLISHED => [
            Trip::STATUS_FULL,
            Trip::STATUS_IN_PROGRESS,
            Trip::STATUS_CANCELLED,
            Trip::STATUS_EXPIRED,
        ],
        Trip::STATUS_FULL => [
            Trip::STATUS_PUBLISHED,
            Trip::STATUS_IN_PROGRESS,
            Trip::STATUS_CANCELLED,
            Trip::STATUS_EXPIRED,
        ],
        Trip::STATUS_IN_PROGRESS => [
            Trip::STATUS_COMPLETED,
        ],
        Trip::STATUS_COMPLETED => [],
        Trip::STATUS_CANCELLED => [],
        Trip::STATUS_EXPIRED => [],
    ];

    /**
     * Validate and apply a status transition, persisting the trip.
     *
     * @param  string|null  $conflictMessage  Caller-supplied, user-facing (localized)
     *                                        message surfaced when the transition is illegal. Lets each
     *                                        call site keep its specific wording; falls back to a generic message.
     * @param  string|null  $conflictReason  Stable, language-neutral `error.reason`
     *                                       for the conflict; defaults to trip_invalid_transition.
     *
     * @throws StateConflictException when `$to` is not reachable from the
     *                                trip's current status (maps to 409 state_conflict).
     */
    public function transition(Trip $trip, string $to, ?string $conflictMessage = null, ?string $conflictReason = null): Trip
    {
        $allowed = self::TRANSITIONS[$trip->status] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw StateConflictException::because(
                $conflictReason ?? 'trip_invalid_transition',
                $conflictMessage ?? __('trips.errors.invalid_transition')
            );
        }

        // Direct assignment (not fill()) — `status` is intentionally out of
        // $fillable and is owned by this state machine.
        $trip->status = $to;
        $trip->save();

        return $trip;
    }
}
