<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\TripCompleted;
use App\Notifications\TripStarted;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Driver-initiated trip lifecycle NOTIFICATIONS — start / complete
|--------------------------------------------------------------------------
|
| When the driver starts a trip, accepted riders get TripStarted; when the
| driver completes it, accepted riders get TripCompleted. Recipients are
| ONLY riders with an ACCEPTED seat request — never pending / rejected /
| cancelled riders, and never unrelated users. The status guard makes the
| transitions idempotent, so a repeated call returns 409 and notifies no
| one a second time. The manual TripCompleted stays distinct from the
| scheduler's TripAutoCompletedBySystem.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * A trip with one rider in each seat-request status. `status` controls the
 * trip's starting state (published for start tests, in_progress for
 * complete tests).
 *
 * @return array{driver: User, trip: Trip, accepted: User, pending: User, rejected: User, cancelled: User, outsider: User}
 */
function lifecycleTripWithRiders(string $status): array
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create(['seat_count' => 8]);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => $status,
        'available_seats' => 5,
    ]);

    $accepted = User::factory()->create();
    $pending = User::factory()->create();
    $rejected = User::factory()->create();
    $cancelled = User::factory()->create();
    $outsider = User::factory()->create();

    SeatRequest::factory()->create(['user_id' => $accepted->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    SeatRequest::factory()->create(['user_id' => $pending->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_PENDING]);
    SeatRequest::factory()->create(['user_id' => $rejected->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_REJECTED]);
    SeatRequest::factory()->create(['user_id' => $cancelled->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_CANCELLED]);

    return compact('driver', 'trip', 'accepted', 'pending', 'rejected', 'cancelled', 'outsider');
}

// ──────────────────────────────────────────────────────────────────
// Trip started → TripStarted
// ──────────────────────────────────────────────────────────────────

it('notifies accepted riders when the driver starts the trip', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_PUBLISHED);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress');

    Notification::assertSentTo($accepted, TripStarted::class);
});

it('does not notify pending, rejected, or cancelled riders on start', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'pending' => $pending, 'rejected' => $rejected, 'cancelled' => $cancelled] = lifecycleTripWithRiders(Trip::STATUS_PUBLISHED);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")->assertOk();

    Notification::assertNotSentTo($pending, TripStarted::class);
    Notification::assertNotSentTo($rejected, TripStarted::class);
    Notification::assertNotSentTo($cancelled, TripStarted::class);
});

it('does not notify unrelated users on start', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'outsider' => $outsider] = lifecycleTripWithRiders(Trip::STATUS_PUBLISHED);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")->assertOk();

    Notification::assertNotSentTo($outsider, TripStarted::class);
});

it('sends exactly one TripStarted per accepted rider and flips status', function () {
    Notification::fake();
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create(['seat_count' => 8]);
    $trip = Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED, 'available_seats' => 5]);
    $rider1 = User::factory()->create();
    $rider2 = User::factory()->create();
    SeatRequest::factory()->create(['user_id' => $rider1->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    SeatRequest::factory()->create(['user_id' => $rider2->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")->assertOk();

    expect($trip->fresh()->status)->toBe(Trip::STATUS_IN_PROGRESS);
    Notification::assertSentToTimes($rider1, TripStarted::class, 1);
    Notification::assertSentToTimes($rider2, TripStarted::class, 1);
});

it('does not duplicate TripStarted when start is called again (409)', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_PUBLISHED);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")->assertOk();
    // Second call: trip is now in_progress → status guard returns 409.
    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    Notification::assertSentToTimes($accepted, TripStarted::class, 1);
});

it('TripStarted payload carries the expected type and trip_id', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_PUBLISHED);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")->assertOk();

    Notification::assertSentTo($accepted, TripStarted::class, function ($notification) use ($trip) {
        $data = $notification->toArray($trip->driver);

        return $data['type'] === 'trip_started' && $data['trip_id'] === $trip->id;
    });
});

// ──────────────────────────────────────────────────────────────────
// Trip completed → TripCompleted
// ──────────────────────────────────────────────────────────────────

it('notifies accepted riders when the driver completes the trip', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_IN_PROGRESS);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    Notification::assertSentTo($accepted, TripCompleted::class);
});

it('does not notify pending, rejected, or cancelled riders on complete', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'pending' => $pending, 'rejected' => $rejected, 'cancelled' => $cancelled] = lifecycleTripWithRiders(Trip::STATUS_IN_PROGRESS);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")->assertOk();

    Notification::assertNotSentTo($pending, TripCompleted::class);
    Notification::assertNotSentTo($rejected, TripCompleted::class);
    Notification::assertNotSentTo($cancelled, TripCompleted::class);
});

it('does not notify unrelated users on complete', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'outsider' => $outsider] = lifecycleTripWithRiders(Trip::STATUS_IN_PROGRESS);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")->assertOk();

    Notification::assertNotSentTo($outsider, TripCompleted::class);
});

it('sends exactly one TripCompleted per accepted rider and flips status', function () {
    Notification::fake();
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create(['seat_count' => 8]);
    $trip = Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_IN_PROGRESS, 'available_seats' => 5]);
    $rider1 = User::factory()->create();
    $rider2 = User::factory()->create();
    SeatRequest::factory()->create(['user_id' => $rider1->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    SeatRequest::factory()->create(['user_id' => $rider2->id, 'trip_id' => $trip->id, 'status' => SeatRequest::STATUS_ACCEPTED]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")->assertOk();

    expect($trip->fresh()->status)->toBe(Trip::STATUS_COMPLETED);
    Notification::assertSentToTimes($rider1, TripCompleted::class, 1);
    Notification::assertSentToTimes($rider2, TripCompleted::class, 1);
});

it('does not duplicate TripCompleted when complete is called again (409)', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_IN_PROGRESS);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")->assertOk();
    // Second call: trip is now completed → status guard returns 409.
    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    Notification::assertSentToTimes($accepted, TripCompleted::class, 1);
});

it('TripCompleted payload carries the expected type and trip_id', function () {
    Notification::fake();
    ['driver' => $driver, 'trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_IN_PROGRESS);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")->assertOk();

    Notification::assertSentTo($accepted, TripCompleted::class, function ($notification) use ($trip) {
        $data = $notification->toArray($trip->driver);

        return $data['type'] === 'trip_completed' && $data['trip_id'] === $trip->id;
    });
});

it('does not notify on a forbidden (non-owner) start or complete', function () {
    Notification::fake();
    ['trip' => $trip, 'accepted' => $accepted] = lifecycleTripWithRiders(Trip::STATUS_PUBLISHED);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/trips/{$trip->id}/start")->assertStatus(403);

    Notification::assertNotSentTo($accepted, TripStarted::class);
    expect($trip->fresh()->status)->toBe(Trip::STATUS_PUBLISHED);
});

// ──────────────────────────────────────────────────────────────────
// Channel / payload shape
// ──────────────────────────────────────────────────────────────────

it('declares database + fcm channels and a leak-free payload shape', function () {
    $driver = User::factory()->driver()->create(['first_name' => 'سائق']);
    $trip = Trip::factory()->for($driver, 'driver')->create([
        'origin_city' => 'دمشق',
        'destination_city' => 'حلب',
    ]);

    $started = new TripStarted($trip, 42);
    expect($started->via($driver))->toContain('database')->toContain('fcm');
    $startedFcm = $started->toFcm($driver);
    expect($startedFcm)->toHaveKeys(['title', 'body', 'data']);
    expect($startedFcm['title'])->toBe('Your trip has started');
    expect($startedFcm['data']['type'])->toBe('trip_started');
    expect($startedFcm['data']['trip_id'])->toBe($trip->id);
    expect($startedFcm['data']['seat_request_id'])->toBe(42);
    expect($started->toArray($driver))->not->toHaveKey('phone');

    $completed = new TripCompleted($trip, 42);
    expect($completed->via($driver))->toContain('database')->toContain('fcm');
    $completedFcm = $completed->toFcm($driver);
    expect($completedFcm['title'])->toBe('Your trip is complete');
    expect($completedFcm['data']['type'])->toBe('trip_completed');
    expect($completedFcm['data']['trip_id'])->toBe($trip->id);
    expect($completed->toArray($driver))->not->toHaveKey('phone');
});
