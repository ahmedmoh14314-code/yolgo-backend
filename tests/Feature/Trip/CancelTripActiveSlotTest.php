<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/*
 |--------------------------------------------------------------------------
 | Regression: cancelling a trip must free the active_slot on its requests
 |--------------------------------------------------------------------------
 | The terminal-status invariant is "active_slot is NULL once a seat request
 | is rejected/cancelled". TripService::cancelTrip used to bulk-cancel its
 | requests by status only, leaving active_slot populated — a violation of
 | that invariant. These tests pin the fix.
 */

beforeEach(function () {
    Notification::fake();
});

it('clears active_slot on a pending request when the trip is cancelled', function () {
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->for($driver, 'driver')->create(['status' => Trip::STATUS_PUBLISHED]);
    $rider = User::factory()->create();

    $request = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
        'active_slot' => $rider->id.'-'.$trip->id,
    ]);

    Sanctum::actingAs($driver);
    $this->postJson("/v1/trips/{$trip->id}/cancel")->assertOk();

    $this->assertDatabaseHas('seat_requests', [
        'id' => $request->id,
        'status' => SeatRequest::STATUS_CANCELLED,
        'active_slot' => null,
    ]);
});

it('clears active_slot on an accepted request when the trip is cancelled', function () {
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->for($driver, 'driver')->create([
        'status' => Trip::STATUS_FULL,
        'available_seats' => 0,
    ]);
    $rider = User::factory()->create();

    $request = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'active_slot' => $rider->id.'-'.$trip->id,
        'was_accepted_at' => now(),
    ]);

    Sanctum::actingAs($driver);
    $this->postJson("/v1/trips/{$trip->id}/cancel")->assertOk();

    $this->assertDatabaseHas('seat_requests', [
        'id' => $request->id,
        'status' => SeatRequest::STATUS_CANCELLED,
        'active_slot' => null,
    ]);

    // was_accepted_at must survive cancellation (lifelong chat access).
    expect($request->fresh()->was_accepted_at)->not->toBeNull();
});
