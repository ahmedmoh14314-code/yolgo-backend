<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\TripAutoCompletedBySystem;
use App\Notifications\TripExpiredBySystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;

/*
|--------------------------------------------------------------------------
| trips:expire-stale — C6 system notifications
|--------------------------------------------------------------------------
|
| Covers who is notified when the scheduler transitions a trip:
|   - expired (Rule A)        → TripExpiredBySystem
|   - auto-completed (Rule B) → TripAutoCompletedBySystem
| Recipients: the driver + every rider with an ACCEPTED seat request.
| NOT: pending / rejected / cancelled riders. NOT on dry-run or when the
| kill-switch is off. No duplicates across re-runs. No notifications for
| trips skipped by the status guard.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A stale published trip (past the 12h grace) with one rider in each
 * seat-request status.
 *
 * @return array{driver: User, trip: Trip, accepted: User, pending: User, rejected: User, cancelled: User}
 */
function expiredTripWithRiders(): array
{
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => Carbon::now()->subHours(13),
        'available_seats' => 5,
    ]);

    $accepted = User::factory()->create();
    $pending = User::factory()->create();
    $rejected = User::factory()->create();
    $cancelled = User::factory()->create();

    SeatRequest::factory()->create(['user_id' => $accepted->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    SeatRequest::factory()->create(['user_id' => $pending->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_PENDING]);
    SeatRequest::factory()->create(['user_id' => $rejected->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_REJECTED]);
    SeatRequest::factory()->create(['user_id' => $cancelled->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_CANCELLED]);

    return compact('driver', 'trip', 'accepted', 'pending', 'rejected', 'cancelled');
}

/**
 * A zombie in_progress trip (past the 36h window) with one accepted rider.
 *
 * @return array{driver: User, trip: Trip, accepted: User}
 */
function zombieTripWithRiders(): array
{
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_IN_PROGRESS,
        'departure_at' => Carbon::now()->subHours(37),
        'available_seats' => 5,
    ]);

    $accepted = User::factory()->create();
    SeatRequest::factory()->create(['user_id' => $accepted->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);

    return compact('driver', 'trip', 'accepted');
}

// ──────────────────────────────────────────────────────────────────
// Expired → recipients
// ──────────────────────────────────────────────────────────────────

it('notifies the driver and accepted riders when a trip expires', function () {
    Notification::fake();
    ['driver' => $driver, 'accepted' => $accepted, 'trip' => $trip] = expiredTripWithRiders();

    Artisan::call('trips:expire-stale');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_EXPIRED);
    Notification::assertSentTo($driver, TripExpiredBySystem::class);
    Notification::assertSentTo($accepted, TripExpiredBySystem::class);
});

it('does not notify pending, rejected, or cancelled riders on expiry', function () {
    Notification::fake();
    ['pending' => $pending, 'rejected' => $rejected, 'cancelled' => $cancelled] = expiredTripWithRiders();

    Artisan::call('trips:expire-stale');

    Notification::assertNotSentTo($pending, TripExpiredBySystem::class);
    Notification::assertNotSentTo($rejected, TripExpiredBySystem::class);
    Notification::assertNotSentTo($cancelled, TripExpiredBySystem::class);
});

it('notifies every accepted rider individually when multiple exist', function () {
    Notification::fake();
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => Carbon::now()->subHours(13),
        'available_seats' => 5,
    ]);
    $rider1 = User::factory()->create();
    $rider2 = User::factory()->create();
    SeatRequest::factory()->create(['user_id' => $rider1->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    SeatRequest::factory()->create(['user_id' => $rider2->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);

    Artisan::call('trips:expire-stale');

    // Each notifiable is dispatched its own (fresh) notification, exactly once.
    Notification::assertSentToTimes($driver, TripExpiredBySystem::class, 1);
    Notification::assertSentToTimes($rider1, TripExpiredBySystem::class, 1);
    Notification::assertSentToTimes($rider2, TripExpiredBySystem::class, 1);
});

// ──────────────────────────────────────────────────────────────────
// Auto-completed → recipients
// ──────────────────────────────────────────────────────────────────

it('notifies the driver and accepted riders when a trip auto-completes', function () {
    Notification::fake();
    ['driver' => $driver, 'accepted' => $accepted, 'trip' => $trip] = zombieTripWithRiders();

    Artisan::call('trips:expire-stale');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_COMPLETED);
    Notification::assertSentTo($driver, TripAutoCompletedBySystem::class);
    Notification::assertSentTo($accepted, TripAutoCompletedBySystem::class);
});

// ──────────────────────────────────────────────────────────────────
// Dry-run / kill-switch → nothing sent
// ──────────────────────────────────────────────────────────────────

it('sends no notifications on dry-run', function () {
    Notification::fake();
    expiredTripWithRiders();
    zombieTripWithRiders();

    Artisan::call('trips:expire-stale', ['--dry-run' => true]);

    Notification::assertNothingSent();
});

it('sends no notifications when auto-expire is disabled', function () {
    Config::set('trips.auto_expire_enabled', false);
    Notification::fake();
    expiredTripWithRiders();
    zombieTripWithRiders();

    Artisan::call('trips:expire-stale');

    Notification::assertNothingSent();
});

// ──────────────────────────────────────────────────────────────────
// Idempotency — no duplicate notifications on a second run
// ──────────────────────────────────────────────────────────────────

it('does not duplicate notifications on a second run', function () {
    Notification::fake();
    ['driver' => $driver, 'accepted' => $accepted] = expiredTripWithRiders();

    Artisan::call('trips:expire-stale');
    // Second run: the trip is now terminal (expired) → not re-selected.
    Artisan::call('trips:expire-stale');

    Notification::assertSentToTimes($driver, TripExpiredBySystem::class, 1);
    Notification::assertSentToTimes($accepted, TripExpiredBySystem::class, 1);
});

// ──────────────────────────────────────────────────────────────────
// Status guard — trips not transitioned by this run are never notified
// ──────────────────────────────────────────────────────────────────

it('does not notify trips skipped by the status guard', function () {
    Notification::fake();

    // Already-terminal stale trip — not transitioned by this run.
    $driverDone = User::factory()->driver()->create();
    $doneTrip = Trip::factory()->create([
        'driver_id' => $driverDone->id,
        'status' => Trip::STATUS_COMPLETED,
        'departure_at' => Carbon::now()->subDays(5),
        'available_seats' => 3,
    ]);
    $doneRider = User::factory()->create();
    SeatRequest::factory()->create(['user_id' => $doneRider->id, 'trip_id' => $doneTrip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);

    // Future published trip — not eligible for expiry.
    $driverFuture = User::factory()->driver()->create();
    $futureTrip = Trip::factory()->create([
        'driver_id' => $driverFuture->id,
        'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => Carbon::now()->addHours(6),
        'available_seats' => 3,
    ]);
    $futureRider = User::factory()->create();
    SeatRequest::factory()->create(['user_id' => $futureRider->id, 'trip_id' => $futureTrip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);

    Artisan::call('trips:expire-stale');

    // Neither trip transitioned → no system notifications at all.
    Notification::assertNothingSent();
});

// ──────────────────────────────────────────────────────────────────
// Payload / channel shape (mirrors FcmChannelTest conventions)
// ──────────────────────────────────────────────────────────────────

it('declares database + fcm channels and a valid payload shape', function () {
    $driver = User::factory()->driver()->create(['first_name' => 'سائق']);
    $trip = Trip::factory()->for($driver, 'driver')->create([
        'origin_city' => 'دمشق',
        'destination_city' => 'حلب',
    ]);

    $expired = new TripExpiredBySystem($trip);
    expect($expired->via($driver))->toContain('database')->toContain('fcm');
    $expiredFcm = $expired->toFcm($driver);
    expect($expiredFcm)->toHaveKeys(['title', 'body', 'data']);
    expect($expiredFcm['data']['type'])->toBe('trip_expired_by_system');
    expect($expiredFcm['data']['trip_id'])->toBe($trip->id);
    expect($expired->toArray($driver))->not->toHaveKey('phone');

    $auto = new TripAutoCompletedBySystem($trip);
    expect($auto->via($driver))->toContain('database')->toContain('fcm');
    expect($auto->toFcm($driver)['data']['type'])->toBe('trip_auto_completed_by_system');
});
