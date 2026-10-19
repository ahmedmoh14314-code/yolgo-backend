<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Persisted trust state — raw row assertions  (audit: testing-5)
|--------------------------------------------------------------------------
|
| Most of the suite checks state through ->fresh() on an in-memory model,
| which can mask a column that was never persisted. The trust-load-bearing
| columns — seat_requests.status / active_slot / was_accepted_at and
| trips.available_seats / status — deserve assertions against the actual
| stored row. This file pins them with assertDatabaseHas + raw queries.
|
| Characterization only — asserts EXISTING behavior.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
});

function persistTrip(array $overrides = []): Trip
{
    $driver = User::factory()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($driver)->create();

    return Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));
}

it('persists a created request as pending with an occupied active_slot', function () {
    $trip = persistTrip();
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $id = $this->withHeader('Idempotency-Key', 'ps-create')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated()
        ->json('data.id');

    $this->assertDatabaseHas('seat_requests', [
        'id' => $id,
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
        'active_slot' => $rider->id.'-'.$trip->id,
    ]);
});

it('persists accept: request accepted + was_accepted_at stamped + trip seats decremented', function () {
    $trip = persistTrip(['available_seats' => 3]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")->assertOk();

    $this->assertDatabaseHas('seat_requests', [
        'id' => $sr->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    $this->assertDatabaseHas('trips', [
        'id' => $trip->id,
        'available_seats' => 2,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    // was_accepted_at must be persisted (chat read access keys off it).
    expect(
        SeatRequest::whereKey($sr->id)->whereNotNull('was_accepted_at')->exists()
    )->toBeTrue();
});

it('persists trip status -> full when the last seat is accepted', function () {
    $trip = persistTrip(['available_seats' => 1]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")->assertOk();

    $this->assertDatabaseHas('trips', [
        'id' => $trip->id,
        'available_seats' => 0,
        'status' => Trip::STATUS_FULL,
    ]);
});

it('persists reject: request rejected with active_slot released', function () {
    $trip = persistTrip();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/reject")->assertOk();

    $this->assertDatabaseHas('seat_requests', [
        'id' => $sr->id,
        'status' => SeatRequest::STATUS_REJECTED,
        'active_slot' => null,
    ]);
});

it('persists cancel of a pending request: cancelled with active_slot released, trip seats untouched', function () {
    $trip = persistTrip(['available_seats' => 3]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    $this->assertDatabaseHas('seat_requests', [
        'id' => $sr->id,
        'status' => SeatRequest::STATUS_CANCELLED,
        'active_slot' => null,
    ]);
    // A pending cancel never decremented a seat, so nothing is restored.
    $this->assertDatabaseHas('trips', [
        'id' => $trip->id,
        'available_seats' => 3,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
});

it('persists cancel of an accepted booking: cancelled, slot released, seat restored, full -> published', function () {
    // Trip is FULL with one accepted booking holding the last seat.
    $trip = persistTrip(['available_seats' => 0, 'status' => Trip::STATUS_FULL]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    $this->assertDatabaseHas('seat_requests', [
        'id' => $sr->id,
        'status' => SeatRequest::STATUS_CANCELLED,
        'active_slot' => null,
    ]);
    // The released seat is restored and the trip reopens.
    $this->assertDatabaseHas('trips', [
        'id' => $trip->id,
        'available_seats' => 1,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
});
