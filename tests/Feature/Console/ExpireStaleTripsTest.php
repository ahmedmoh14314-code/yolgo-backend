<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

/*
|--------------------------------------------------------------------------
| trips:expire-stale — Artisan command tests
|--------------------------------------------------------------------------
|
| Two rules under test (mirrors ExpireStaleTrips.php):
|   (A) NEVER-STARTED EXPIRY
|       published/full + departure_at < now-12h → status=expired, expired_at set
|   (B) ZOMBIE AUTO-COMPLETE
|       in_progress + departure_at < now-36h → status=completed, auto_completed_at set
|
| All tests freeze the clock via Carbon::setTestNow so cutoffs are exact,
| and they assert on freshly-reloaded rows so the persisted state — not
| the in-memory model — is what's verified.
*/

beforeEach(function () {
    // Lock the clock so "12h ago" / "36h ago" are exact thresholds, not
    // wall-clock approximations that drift between create and command.
    Carbon::setTestNow('2026-05-15 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function makeTrip(string $status, Carbon $departureAt, array $extra = []): Trip
{
    return Trip::factory()->create(array_merge([
        'driver_id' => User::factory()->driver()->create()->id,
        'status' => $status,
        'departure_at' => $departureAt,
        'expired_at' => null,
        'auto_completed_at' => null,
    ], $extra));
}

// ──────────────────────────────────────────────────────────────────
// Rule (A) — never-started expiry
// ──────────────────────────────────────────────────────────────────

it('leaves a future published trip untouched', function () {
    $trip = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->addHours(6));

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_PUBLISHED)
        ->and($trip->expired_at)->toBeNull()
        ->and($trip->auto_completed_at)->toBeNull();
});

it('expires a published trip past the 12h grace window', function () {
    // 12h + 1 minute past departure — first eligible instant after grace.
    $trip = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(12)->subMinute());

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_EXPIRED)
        ->and($trip->expired_at)->not->toBeNull()
        ->and($trip->expired_at->equalTo(Carbon::now()))->toBeTrue()
        ->and($trip->auto_completed_at)->toBeNull();
});

it('expires a full trip past the 12h grace window', function () {
    $trip = makeTrip(Trip::STATUS_FULL, Carbon::now()->subHours(13));

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_EXPIRED)
        ->and($trip->expired_at)->not->toBeNull();
});

// ──────────────────────────────────────────────────────────────────
// Rule (B) — zombie auto-complete
// ──────────────────────────────────────────────────────────────────

it('leaves an in_progress trip within the 36h zombie window alone', function () {
    // Exactly 12h ago — past Rule (A) cutoff in_progress is exempt,
    // and well inside Rule (B)'s 36h zombie window.
    $trip = makeTrip(Trip::STATUS_IN_PROGRESS, Carbon::now()->subHours(12));

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_IN_PROGRESS)
        ->and($trip->expired_at)->toBeNull()
        ->and($trip->auto_completed_at)->toBeNull();
});

it('leaves a long cross-country trip (30h after departure) running', function () {
    // Turkey: Edirne → Hakkari is ~21h of driving plus breaks.
    $trip = makeTrip(Trip::STATUS_IN_PROGRESS, Carbon::now()->subHours(30));

    Artisan::call('trips:expire-stale');

    expect($trip->refresh()->status)->toBe(Trip::STATUS_IN_PROGRESS);
});

it('auto-completes an in_progress trip past the 36h zombie window', function () {
    $trip = makeTrip(Trip::STATUS_IN_PROGRESS, Carbon::now()->subHours(36)->subMinute());

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_COMPLETED)
        ->and($trip->auto_completed_at)->not->toBeNull()
        ->and($trip->auto_completed_at->equalTo(Carbon::now()))->toBeTrue()
        ->and($trip->expired_at)->toBeNull();
});

// ──────────────────────────────────────────────────────────────────
// Terminal statuses — skipped by both rules
// ──────────────────────────────────────────────────────────────────

it('leaves a completed trip untouched even when stale', function () {
    $trip = makeTrip(Trip::STATUS_COMPLETED, Carbon::now()->subDays(30));

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_COMPLETED)
        ->and($trip->expired_at)->toBeNull()
        ->and($trip->auto_completed_at)->toBeNull();
});

it('leaves a cancelled trip untouched even when stale', function () {
    $trip = makeTrip(Trip::STATUS_CANCELLED, Carbon::now()->subDays(30));

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_CANCELLED)
        ->and($trip->expired_at)->toBeNull()
        ->and($trip->auto_completed_at)->toBeNull();
});

it('leaves an already-expired trip untouched (does not re-stamp expired_at)', function () {
    $originalExpiredAt = Carbon::now()->subHours(6);
    $trip = makeTrip(Trip::STATUS_EXPIRED, Carbon::now()->subDays(2), [
        'expired_at' => $originalExpiredAt,
    ]);

    Artisan::call('trips:expire-stale');

    $trip->refresh();
    expect($trip->status)->toBe(Trip::STATUS_EXPIRED)
        // Critical: re-runs MUST NOT overwrite the original expiry stamp.
        ->and($trip->expired_at->equalTo($originalExpiredAt))->toBeTrue();
});

// ──────────────────────────────────────────────────────────────────
// Idempotency
// ──────────────────────────────────────────────────────────────────

it('is idempotent — second run does not re-stamp expired_at or auto_completed_at', function () {
    $stalePublished = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(13));
    $staleInProgress = makeTrip(Trip::STATUS_IN_PROGRESS, Carbon::now()->subHours(37));

    Artisan::call('trips:expire-stale');
    $stalePublished->refresh();
    $staleInProgress->refresh();

    $firstExpiredAt = $stalePublished->expired_at;
    $firstAutoCompletedAt = $staleInProgress->auto_completed_at;

    // Advance the clock so a re-stamp would be visibly different if it
    // happened. (If the command were not idempotent, the second run
    // would overwrite the timestamp to this new "now".)
    Carbon::setTestNow(Carbon::now()->addHour());

    Artisan::call('trips:expire-stale');
    $stalePublished->refresh();
    $staleInProgress->refresh();

    expect($stalePublished->expired_at->equalTo($firstExpiredAt))->toBeTrue()
        ->and($staleInProgress->auto_completed_at->equalTo($firstAutoCompletedAt))->toBeTrue();
});

// ──────────────────────────────────────────────────────────────────
// --dry-run flag
// ──────────────────────────────────────────────────────────────────

it('writes nothing when --dry-run is passed', function () {
    $stalePublished = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(13));
    $staleInProgress = makeTrip(Trip::STATUS_IN_PROGRESS, Carbon::now()->subHours(37));

    Artisan::call('trips:expire-stale', ['--dry-run' => true]);

    $stalePublished->refresh();
    $staleInProgress->refresh();
    expect($stalePublished->status)->toBe(Trip::STATUS_PUBLISHED)
        ->and($stalePublished->expired_at)->toBeNull()
        ->and($staleInProgress->status)->toBe(Trip::STATUS_IN_PROGRESS)
        ->and($staleInProgress->auto_completed_at)->toBeNull();
});

// ──────────────────────────────────────────────────────────────────
// Kill-switch
// ──────────────────────────────────────────────────────────────────

it('writes nothing when trips.auto_expire_enabled is false', function () {
    Config::set('trips.auto_expire_enabled', false);

    $stalePublished = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(13));
    $staleInProgress = makeTrip(Trip::STATUS_IN_PROGRESS, Carbon::now()->subHours(37));

    Artisan::call('trips:expire-stale');

    $stalePublished->refresh();
    $staleInProgress->refresh();
    expect($stalePublished->status)->toBe(Trip::STATUS_PUBLISHED)
        ->and($stalePublished->expired_at)->toBeNull()
        ->and($staleInProgress->status)->toBe(Trip::STATUS_IN_PROGRESS)
        ->and($staleInProgress->auto_completed_at)->toBeNull();
});

// ──────────────────────────────────────────────────────────────────
// Batching — a single run flips at most batch_size rows per rule
// ──────────────────────────────────────────────────────────────────

it('respects trips.batch_size — leftovers drain on subsequent runs', function () {
    // Shrink the batch so the test is fast and the boundary is obvious.
    Config::set('trips.batch_size', 2);

    // 3 stale published rows — batch=2 means run #1 flips 2, run #2 flips 1.
    $a = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(15));
    $b = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(14));
    $c = makeTrip(Trip::STATUS_PUBLISHED, Carbon::now()->subHours(13));

    Artisan::call('trips:expire-stale');

    $flippedAfterRun1 = Trip::whereIn('id', [$a->id, $b->id, $c->id])
        ->where('status', Trip::STATUS_EXPIRED)
        ->count();
    expect($flippedAfterRun1)->toBe(2);

    Artisan::call('trips:expire-stale');

    $flippedAfterRun2 = Trip::whereIn('id', [$a->id, $b->id, $c->id])
        ->where('status', Trip::STATUS_EXPIRED)
        ->count();
    expect($flippedAfterRun2)->toBe(3);
});
