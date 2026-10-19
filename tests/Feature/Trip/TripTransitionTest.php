<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Driver trip lifecycle transitions — start / complete / edit
|--------------------------------------------------------------------------
|
| Characterizes the launch-critical driver actions:
|   POST  /v1/trips/{id}/start     published|full -> in_progress
|   POST  /v1/trips/{id}/complete  in_progress    -> completed
|   PATCH /v1/trips/{id}           edit (ownership, 4h rule, seat-floor)
|
| Behavior-focused: asserts HTTP status + error.code + persisted DB state.
| The backend exposes no started_at/completed_at columns — only `status`
| changes are asserted for start/complete.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * @return array{User, Trip}
 */
function txnDriverTrip(array $overrides = [], array $vehicleOverrides = []): array
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    // Pin seat_count deterministically (factory default is random 1-6).
    // 8 is the max allowed capacity, so the vehicle-capacity ceiling never
    // collides with the small available_seats values these tests PATCH.
    // Pass $vehicleOverrides (e.g. ['seat_count' => 4]) to exercise the cap.
    Vehicle::factory()->for($driver)->create(array_merge(['seat_count' => 8], $vehicleOverrides));
    $trip = Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));

    return [$driver, $trip];
}

// ──────────────────────────────────────────────────────────────────
// A. Start trip — POST /v1/trips/{id}/start
// ──────────────────────────────────────────────────────────────────

it('lets the driver start their own published trip', function () {
    [$driver, $trip] = txnDriverTrip(['status' => Trip::STATUS_PUBLISHED]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_IN_PROGRESS);
});

it('lets the driver start their own full trip (full is startable)', function () {
    [$driver, $trip] = txnDriverTrip(['status' => Trip::STATUS_FULL, 'available_seats' => 0]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_IN_PROGRESS);
});

it('forbids a non-owner from starting a trip', function () {
    [, $trip] = txnDriverTrip();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_PUBLISHED);
});

it('rejects an unauthenticated start with 401', function () {
    [, $trip] = txnDriverTrip();

    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('cannot start a trip in a non-startable status — 409', function (string $status) {
    [$driver, $trip] = txnDriverTrip(['status' => $status]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/start")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->status)->toBe($status);
})->with([
    'in_progress' => Trip::STATUS_IN_PROGRESS,
    'completed' => Trip::STATUS_COMPLETED,
    'cancelled' => Trip::STATUS_CANCELLED,
    'expired' => Trip::STATUS_EXPIRED,
]);

// ──────────────────────────────────────────────────────────────────
// B. Complete trip — POST /v1/trips/{id}/complete
// ──────────────────────────────────────────────────────────────────

it('lets the driver complete their own in_progress trip', function () {
    [$driver, $trip] = txnDriverTrip(['status' => Trip::STATUS_IN_PROGRESS]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_COMPLETED);
});

it('forbids a non-owner from completing a trip', function () {
    [, $trip] = txnDriverTrip(['status' => Trip::STATUS_IN_PROGRESS]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    expect($trip->fresh()->status)->toBe(Trip::STATUS_IN_PROGRESS);
});

it('rejects an unauthenticated complete with 401', function () {
    [, $trip] = txnDriverTrip(['status' => Trip::STATUS_IN_PROGRESS]);

    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('cannot complete a trip that is not in_progress — 409', function (string $status) {
    [$driver, $trip] = txnDriverTrip(['status' => $status]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->status)->toBe($status);
})->with([
    'published' => Trip::STATUS_PUBLISHED,
    'full' => Trip::STATUS_FULL,
    'completed' => Trip::STATUS_COMPLETED,
    'cancelled' => Trip::STATUS_CANCELLED,
    'expired' => Trip::STATUS_EXPIRED,
]);

// ──────────────────────────────────────────────────────────────────
// C. Edit trip — PATCH /v1/trips/{id}
// ──────────────────────────────────────────────────────────────────

it('lets the driver edit their own published trip and persists the changes', function () {
    [$driver, $trip] = txnDriverTrip([
        'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => Carbon::now()->addDays(3),
        'price' => 50000,
        'notes' => 'قديم',
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 75000, 'notes' => 'جديد'])
        ->assertOk()
        ->assertJsonPath('data.price', 75000)
        ->assertJsonPath('data.notes', 'جديد');

    $fresh = $trip->fresh();
    expect($fresh->price)->toBe(75000);
    expect($fresh->notes)->toBe('جديد');
});

it('forbids a non-owner from editing a trip', function () {
    [, $trip] = txnDriverTrip(['departure_at' => Carbon::now()->addDays(3), 'price' => 50000]);
    Sanctum::actingAs(User::factory()->create());

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 99999])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    expect($trip->fresh()->price)->toBe(50000);
});

it('rejects an unauthenticated edit with 401', function () {
    [, $trip] = txnDriverTrip();

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 99999])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('cannot edit a cancelled or completed trip — 409', function (string $status) {
    [$driver, $trip] = txnDriverTrip([
        'status' => $status,
        'departure_at' => Carbon::now()->addDays(3),
        'price' => 50000,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 75000])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->price)->toBe(50000);
})->with([
    'cancelled' => Trip::STATUS_CANCELLED,
    'completed' => Trip::STATUS_COMPLETED,
]);

it('blocks editing within 4 hours of departure when a rider is accepted', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addHours(2), // inside the 4h window
        'price' => 50000,
    ]);
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 75000])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->price)->toBe(50000);
});

it('allows editing more than 4 hours before departure with an accepted rider', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addHours(6), // outside the 4h window
        'price' => 50000,
    ]);
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 75000])
        ->assertOk()
        ->assertJsonPath('data.price', 75000);
});

it('allows editing within 4 hours when there are no accepted riders', function () {
    // Characterizes the existing rule: the 4h lock only applies once a
    // rider has been accepted (no one's plans to protect otherwise).
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addHours(2),
        'price' => 50000,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['price' => 75000])
        ->assertOk()
        ->assertJsonPath('data.price', 75000);
});

it('cannot reduce available_seats below the accepted-rider count — 409, no mutation', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addDays(5), // clear of the 4h rule
        'available_seats' => 5,
    ]);
    // Two accepted single-seat requests → accepted count = 2.
    SeatRequest::factory()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'status' => SeatRequest::STATUS_ACCEPTED, 'seats_count' => 1]);
    SeatRequest::factory()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'status' => SeatRequest::STATUS_ACCEPTED, 'seats_count' => 1]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 1])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    // Capacity unchanged — no data corruption.
    expect($trip->fresh()->available_seats)->toBe(5);
});

it('allows reducing available_seats down to the accepted-rider count', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addDays(5),
        'available_seats' => 5,
    ]);
    SeatRequest::factory()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'status' => SeatRequest::STATUS_ACCEPTED, 'seats_count' => 1]);
    SeatRequest::factory()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'status' => SeatRequest::STATUS_ACCEPTED, 'seats_count' => 1]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 2])
        ->assertOk()
        ->assertJsonPath('data.available_seats', 2);

    expect($trip->fresh()->available_seats)->toBe(2);
});

it('cannot reduce available_seats below the SUM of accepted seats_count (multi-seat booking) — 409, no mutation', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addDays(5), // clear of the 4h rule
        'available_seats' => 5,
    ]);
    // ONE accepted request booking THREE seats → accepted seat sum = 3
    // (but accepted-request COUNT is only 1).
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 2])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    // Capacity must NOT be reduced below the 3 actually-booked seats.
    expect($trip->fresh()->available_seats)->toBe(5);
});

it('allows reducing available_seats down to the SUM of accepted seats_count (multi-seat booking)', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addDays(5),
        'available_seats' => 5,
    ]);
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 3])
        ->assertOk()
        ->assertJsonPath('data.available_seats', 3);

    expect($trip->fresh()->available_seats)->toBe(3);
});

// ──────────────────────────────────────────────────
// Edit capacity CEILING — available_seats must not exceed vehicle seat_count
// ──────────────────────────────────────────────────

it('rejects editing available_seats above the vehicle seat_count — 409, no mutation', function () {
    [$driver, $trip] = txnDriverTrip(
        ['departure_at' => Carbon::now()->addDays(5), 'available_seats' => 4],
        ['seat_count' => 4],
    );
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 5])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    // Capacity must NOT exceed the vehicle's 4 seats.
    expect($trip->fresh()->available_seats)->toBe(4);
});

it('allows editing available_seats equal to the vehicle seat_count', function () {
    [$driver, $trip] = txnDriverTrip(
        ['departure_at' => Carbon::now()->addDays(5), 'available_seats' => 3],
        ['seat_count' => 4],
    );
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 4])
        ->assertOk()
        ->assertJsonPath('data.available_seats', 4);

    expect($trip->fresh()->available_seats)->toBe(4);
});

// ──────────────────────────────────────────────────
// Combined boundary — capacity=4, accepted seats sum=3
// ──────────────────────────────────────────────────

it('boundary: rejects above capacity even when accepted seats exist (capacity=4, accepted=3)', function () {
    [$driver, $trip] = txnDriverTrip(
        ['departure_at' => Carbon::now()->addDays(5), 'available_seats' => 4],
        ['seat_count' => 4],
    );
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 5])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
    expect($trip->fresh()->available_seats)->toBe(4);
});

it('boundary: rejects below the accepted-seat floor even within capacity (capacity=4, accepted=3)', function () {
    [$driver, $trip] = txnDriverTrip(
        ['departure_at' => Carbon::now()->addDays(5), 'available_seats' => 4],
        ['seat_count' => 4],
    );
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 2])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
    expect($trip->fresh()->available_seats)->toBe(4);
});

it('boundary: allows a value within [accepted seats, vehicle capacity] (capacity=4, accepted=3)', function () {
    [$driver, $trip] = txnDriverTrip(
        ['departure_at' => Carbon::now()->addDays(5), 'available_seats' => 4],
        ['seat_count' => 4],
    );
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 3])
        ->assertOk()
        ->assertJsonPath('data.available_seats', 3);
    expect($trip->fresh()->available_seats)->toBe(3);
});

it('returns a 422 validation_error envelope for an invalid edit payload', function () {
    [$driver, $trip] = txnDriverTrip([
        'departure_at' => Carbon::now()->addDays(3),
        'available_seats' => 3,
    ]);
    Sanctum::actingAs($driver);

    $response = $this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 0]); // min:1

    $response->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error')
        ->assertJsonStructure(['error' => ['code', 'message', 'details']]);
    expect(collect($response->json('error.details'))->pluck('field'))
        ->toContain('available_seats');

    expect($trip->fresh()->available_seats)->toBe(3);
});
