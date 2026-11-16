<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Notifications\TripAutoCompletedBySystem;
use App\Notifications\TripExpiredBySystem;
use Illuminate\Console\Command;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Trip lifecycle cleanup — runs every 15 minutes via the scheduler.
 *
 * Two independent rules, applied in sequence:
 *
 *   (A) NEVER-STARTED EXPIRY
 *       Targets:  status IN (published, full)
 *                 departure_at < now() - <expire_grace_hours>
 *       Action:   status = 'expired', expired_at = now()
 *       Why:      The driver let the trip pass without ever tapping
 *                 "Start trip". The trip is now ghost-data — visible
 *                 to no one in the public feed (TripQueryService
 *                 already filters by future departure or in_progress)
 *                 but still polluting status='published' counts and
 *                 keeping chat write-gates open. Flipping to a
 *                 dedicated `expired` status fixes both without
 *                 overloading `cancelled` (which implies driver
 *                 intent) or `completed` (which implies the trip
 *                 happened).
 *
 *   (B) ZOMBIE AUTO-COMPLETE
 *       Targets:  status = in_progress
 *                 departure_at < now() - <zombie_complete_hours>
 *       Action:   status = 'completed', auto_completed_at = now()
 *       Why:      Driver started but never tapped "Complete". The trip
 *                 *did* physically happen (driver engaged), so
 *                 `completed` is the honest terminal state. The
 *                 separate `auto_completed_at` flag lets analytics
 *                 and support distinguish system-completed from
 *                 driver-completed without overloading status. The
 *                 24h threshold matches the existing mobile-side
 *                 `isTripExpiredForPendingRequest` zombie rule.
 *
 * State-machine note: the interactive status writes live in
 * App\Support\StateMachines\TripLifecycle::transition(). This scheduler is
 * the one deliberate exception — it applies `published|full → expired` and
 * `in_progress → completed` as race-safe, lock-and-re-assert *bulk* updates
 * (it also stamps companion columns `expired_at` / `auto_completed_at`, which
 * a status-only transition does not model). Both edges are listed as legal in
 * TripLifecycle::TRANSITIONS; here they are enforced by the `whereIn` status
 * guard under lock rather than by a per-row transition loop.
 *
 * Safety properties:
 *   - Idempotent: re-running won't re-flip rows that are already in
 *     a terminal status (the WHERE clauses scope to non-terminal).
 *   - Bounded: batched per config (`trips.batch_size`). A backlog
 *     drains over multiple ticks rather than holding the table.
 *   - Atomic: each batch update is wrapped in a transaction.
 *   - Killable: respects config `trips.auto_expire_enabled` — flip
 *     to false in production for instant rollback without code change.
 *   - Concurrency-safe: the scheduler entry uses ->withoutOverlapping()
 *     so two ticks can't race; ->onOneServer() if you ever scale to
 *     multi-worker.
 *   - Non-destructive: status flips only. No row delete, no touching
 *     of seat_requests / messages / chat read state.
 *
 * Notifications (C6): after each rule commits, the driver and every
 * rider with an accepted seat request on a transitioned trip receive a
 * system notification (TripExpiredBySystem / TripAutoCompletedBySystem)
 * via database + fcm. Only trips actually flipped by THIS run are
 * notified (the in-transaction lockForUpdate select is both the
 * race-guard and the exact transitioned set), so re-runs never duplicate
 * and race-skipped rows are never notified. Dispatch is post-commit and
 * wrapped in try/catch — a push failure can't roll back the state change.
 * Skipped entirely on --dry-run and under the kill-switch.
 */
final class ExpireStaleTrips extends Command
{
    protected $signature = 'trips:expire-stale {--dry-run : Show what would change without writing}';

    protected $description = 'Auto-expire stale published/full trips and auto-complete zombie in_progress trips.';

    public function handle(): int
    {
        if (! (bool) config('trips.auto_expire_enabled', true)) {
            $this->info('trips:expire-stale skipped — config trips.auto_expire_enabled is false.');

            return self::SUCCESS;
        }

        $graceHours = (int) config('trips.expire_grace_hours', 12);
        $zombieHours = (int) config('trips.zombie_complete_hours', 24);
        $batchSize = (int) config('trips.batch_size', 200);
        $dryRun = (bool) $this->option('dry-run');

        $expiredIds = $this->expireNeverStarted($graceHours, $batchSize, $dryRun);
        $autoCompletedIds = $this->autoCompleteZombies($zombieHours, $batchSize, $dryRun);

        $expiredCount = count($expiredIds);
        $autoCompletedCount = count($autoCompletedIds);

        // Dispatch system notifications AFTER the state changes committed.
        // Never on a dry-run (no rows were actually flipped). The
        // kill-switch already returned above, so we never reach here when
        // auto-expire is disabled.
        if (! $dryRun) {
            $this->notifyTransitioned($expiredIds, fn (Trip $trip): Notification => new TripExpiredBySystem($trip));
            $this->notifyTransitioned($autoCompletedIds, fn (Trip $trip): Notification => new TripAutoCompletedBySystem($trip));
        }

        $this->info(sprintf(
            '%s expired=%d auto_completed=%d (grace=%dh zombie=%dh batch=%d)',
            $dryRun ? '[dry-run]' : '[applied]',
            $expiredCount,
            $autoCompletedCount,
            $graceHours,
            $zombieHours,
            $batchSize,
        ));

        Log::info('trips:expire-stale', [
            'dry_run' => $dryRun,
            'expired' => $expiredCount,
            'auto_completed' => $autoCompletedCount,
            'grace_hours' => $graceHours,
            'zombie_hours' => $zombieHours,
            'batch_size' => $batchSize,
        ]);

        return self::SUCCESS;
    }

    /**
     * Rule (A): published/full trips past their grace window → expired.
     *
     * Returns the IDs of the trips ACTUALLY transitioned by this run
     * (empty on dry-run → the eligible IDs, used only for the count;
     * empty on failure). The caller uses the returned IDs to notify the
     * driver + accepted riders.
     *
     * @return list<int>
     */
    private function expireNeverStarted(int $graceHours, int $batchSize, bool $dryRun): array
    {
        $cutoff = Carbon::now()->subHours($graceHours);

        $query = Trip::query()
            ->whereIn('status', [Trip::STATUS_PUBLISHED, Trip::STATUS_FULL])
            ->where('departure_at', '<', $cutoff);

        $eligibleIds = (clone $query)
            ->orderBy('departure_at')
            ->limit($batchSize)
            ->pluck('id')
            ->all();

        if (empty($eligibleIds)) {
            return [];
        }

        if ($dryRun) {
            // Reported in the count only; the caller skips notifications
            // on dry-run, so these IDs are never notified.
            return $eligibleIds;
        }

        try {
            return DB::transaction(function () use ($eligibleIds): array {
                // Re-assert the status guard inside the transaction, under
                // lock, in case a concurrent driver action (start/cancel)
                // mutated the row between the SELECT and the UPDATE. The
                // locked set is exactly what we flip — and exactly what we
                // notify, so race-skipped rows are never notified.
                $idsToFlip = Trip::whereIn('id', $eligibleIds)
                    ->whereIn('status', [Trip::STATUS_PUBLISHED, Trip::STATUS_FULL])
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                if ($idsToFlip === []) {
                    return [];
                }

                Trip::whereIn('id', $idsToFlip)->update([
                    'status' => Trip::STATUS_EXPIRED,
                    'expired_at' => Carbon::now(),
                ]);

                return $idsToFlip;
            });
        } catch (Throwable $e) {
            $this->error('expireNeverStarted failed: '.$e->getMessage());
            Log::error('trips:expire-stale expireNeverStarted failure', [
                'exception' => $e->getMessage(),
                'eligible_ids' => $eligibleIds,
            ]);

            return [];
        }
    }

    /**
     * Rule (B): in_progress trips past 24h → completed (auto).
     *
     * Returns the IDs of the trips ACTUALLY transitioned by this run
     * (empty on dry-run → the eligible IDs, used only for the count;
     * empty on failure). The caller uses the returned IDs to notify the
     * driver + accepted riders.
     *
     * @return list<int>
     */
    private function autoCompleteZombies(int $zombieHours, int $batchSize, bool $dryRun): array
    {
        $cutoff = Carbon::now()->subHours($zombieHours);

        $query = Trip::query()
            ->where('status', Trip::STATUS_IN_PROGRESS)
            ->where('departure_at', '<', $cutoff);

        $eligibleIds = (clone $query)
            ->orderBy('departure_at')
            ->limit($batchSize)
            ->pluck('id')
            ->all();

        if (empty($eligibleIds)) {
            return [];
        }

        if ($dryRun) {
            return $eligibleIds;
        }

        try {
            return DB::transaction(function () use ($eligibleIds): array {
                // Same lock + re-assert pattern as Rule (A): the locked
                // set is exactly what we flip and exactly what we notify.
                $idsToFlip = Trip::whereIn('id', $eligibleIds)
                    ->where('status', Trip::STATUS_IN_PROGRESS)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                if ($idsToFlip === []) {
                    return [];
                }

                Trip::whereIn('id', $idsToFlip)->update([
                    'status' => Trip::STATUS_COMPLETED,
                    'auto_completed_at' => Carbon::now(),
                ]);

                return $idsToFlip;
            });
        } catch (Throwable $e) {
            $this->error('autoCompleteZombies failed: '.$e->getMessage());
            Log::error('trips:expire-stale autoCompleteZombies failure', [
                'exception' => $e->getMessage(),
                'eligible_ids' => $eligibleIds,
            ]);

            return [];
        }
    }

    /**
     * Load each transitioned trip with its driver + accepted seat
     * requests' users (one eager query — no N+1) and notify all of them.
     * Dispatch happens here, AFTER the rule's transaction committed.
     *
     * A FRESH notification instance is built per recipient via $make()
     * (never shared across notifiables), and each send is wrapped in its
     * own try/catch so a failure for one recipient can neither roll back
     * the state change nor stop the remaining recipients from being
     * notified.
     *
     * @param  list<int>  $tripIds
     * @param  callable(Trip): Notification  $make
     */
    private function notifyTransitioned(array $tripIds, callable $make): void
    {
        if ($tripIds === []) {
            return;
        }

        $trips = Trip::whereIn('id', $tripIds)
            ->with([
                'driver',
                'seatRequests' => fn ($q) => $q
                    ->where('status', SeatRequest::STATUS_ACCEPTED)
                    ->with('user'),
            ])
            ->get();

        foreach ($trips as $trip) {
            // Driver + every accepted rider. Filter out any null relation
            // (defensive — a trip always has a driver in practice).
            $recipients = collect([$trip->driver])
                ->merge($trip->seatRequests->map(fn (SeatRequest $sr) => $sr->user))
                ->filter();

            foreach ($recipients as $recipient) {
                try {
                    // Fresh instance per recipient — never reuse one
                    // Notification object across multiple notifiables.
                    $recipient->notify($make($trip));
                } catch (Throwable $e) {
                    Log::error('trips:expire-stale notification dispatch failed', [
                        'trip_id' => $trip->id,
                        'recipient_id' => $recipient->id,
                        'exception' => $e->getMessage(),
                    ]);
                }
            }
        }
    }
}
