<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\SeatRequest\SeatRequestService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;

/*
|--------------------------------------------------------------------------
| active_slot — the race-safe DB backstop  (audit: testing-1)
|--------------------------------------------------------------------------
|
| "At most one ACTIVE seat request per (rider, trip)" is enforced at two
| layers: a whereIn guard in SeatRequestService (clean 409 on the normal
| path) AND a UNIQUE index on `seat_requests.active_slot` (the race-safe
| backstop, for two concurrent creates/accepts the guard can't catch).
|
| The existing suite proves the service guard and the sequential accept
| race; it never asserts the DB constraint itself (0 mentions of
| active_slot in tests/). This file pins that constraint.
|
| Characterization only — these assert EXISTING behavior. A failure here is
| a real regression in the uniqueness backstop, not a test to relax.
*/

beforeEach(function () {
    // The service notifies the driver after create; fake the channel so the
    // test exercises only the DB-state path.
    Notification::fake();
});

function activeSlotTrip(array $overrides = []): Trip
{
    $driver = User::factory()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($driver)->create();

    return Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));
}

it('stamps active_slot as "{rider}-{trip}" while a request is active (pending)', function () {
    $trip = activeSlotTrip();
    $rider = User::factory()->create();

    $seatRequest = app(SeatRequestService::class)->create($rider, $trip->id);

    expect($seatRequest->status)->toBe(SeatRequest::STATUS_PENDING);
    $this->assertDatabaseHas('seat_requests', [
        'id' => $seatRequest->id,
        'active_slot' => $rider->id.'-'.$trip->id,
    ]);
});

it('rejects a second row carrying the same active_slot — the unique backstop fires', function () {
    $trip = activeSlotTrip();
    $rider = User::factory()->create();

    // First ACTIVE request — the real service occupies the slot.
    $first = app(SeatRequestService::class)->create($rider, $trip->id);
    $token = $first->active_slot;
    expect($token)->toBe($rider->id.'-'.$trip->id);

    // Force a duplicate ACTIVE row straight at the DB, past the service-level
    // guard (forceFill bypasses $fillable). This is what two racing
    // creates/accepts would attempt; the UNIQUE index must reject it.
    $duplicate = new SeatRequest;
    $duplicate->forceFill([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
        'active_slot' => $token,
    ]);

    try {
        $duplicate->save();
        $this->fail('Expected a UNIQUE-constraint violation on duplicate active_slot.');
    } catch (QueryException $e) {
        // Portable across SQLite ("UNIQUE constraint failed:
        // seat_requests.active_slot") and MySQL ("...for key
        // 'seat_requests_active_slot_unique'").
        expect(strtolower($e->getMessage()))->toContain('active_slot');
    }

    // Exactly one active row survived.
    expect(SeatRequest::whereNotNull('active_slot')->count())->toBe(1);
});

it('allows many terminal rows (NULL active_slot) for the same rider and trip', function () {
    $trip = activeSlotTrip();
    $rider = User::factory()->create();

    // Two terminal rows (rejected + cancelled) both with a NULL slot. Both
    // MySQL and SQLite permit multiple NULLs in a unique index — this is the
    // property that lets a rider re-request a trip after a rejection/cancel.
    foreach ([SeatRequest::STATUS_REJECTED, SeatRequest::STATUS_CANCELLED] as $status) {
        $row = new SeatRequest;
        $row->forceFill([
            'user_id' => $rider->id,
            'trip_id' => $trip->id,
            'status' => $status,
            'active_slot' => null,
        ]);
        $row->save();
    }

    expect(SeatRequest::where('user_id', $rider->id)->where('trip_id', $trip->id)->count())->toBe(2);
    expect(SeatRequest::whereNotNull('active_slot')->count())->toBe(0);
});

it('frees the slot (active_slot -> NULL) when a request is rejected, allowing a re-request slot', function () {
    $trip = activeSlotTrip();
    $rider = User::factory()->create();
    $driver = $trip->driver;

    $service = app(SeatRequestService::class);
    $seatRequest = $service->create($rider, $trip->id);
    expect($seatRequest->active_slot)->toBe($rider->id.'-'.$trip->id);

    $service->reject($driver, $seatRequest->id);

    // Terminal row keeps the history but releases the unique slot.
    $this->assertDatabaseHas('seat_requests', [
        'id' => $seatRequest->id,
        'status' => SeatRequest::STATUS_REJECTED,
        'active_slot' => null,
    ]);
});
