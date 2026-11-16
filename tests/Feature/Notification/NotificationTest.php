<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\SeatRequestRejected;
use App\Services\SeatRequest\SeatRequestService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

function driverWithTrip(): array
{
    $driver = User::factory()->create([
        'profile_photo_path' => 'photos/d.jpg',
        'first_name' => 'سائق',
    ]);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ]);

    return [$driver, $trip];
}

// ──────────────────────────────────────────────────
// Dispatch tests (service-level)
// ──────────────────────────────────────────────────

it('dispatches SeatRequestCreated to the driver when a rider creates a request', function () {
    Notification::fake();
    [$driver, $trip] = driverWithTrip();
    $rider = User::factory()->create(['first_name' => 'راكب']);

    app(SeatRequestService::class)->create($rider, $trip->id);

    Notification::assertSentTo($driver, SeatRequestCreated::class, function ($notification) use ($trip, $driver) {
        $data = $notification->toArray($driver);

        return $data['type'] === 'seat_request_created'
            && $data['trip_id'] === $trip->id
            && $data['rider_name'] === 'راكب';
    });
});

it('dispatches SeatRequestAccepted to the rider when the driver accepts', function () {
    Notification::fake();
    [$driver, $trip] = driverWithTrip();
    $rider = User::factory()->create();

    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    app(SeatRequestService::class)->accept($driver, $sr->id);

    Notification::assertSentTo($rider, SeatRequestAccepted::class, function ($notification) use ($trip, $driver, $rider) {
        $data = $notification->toArray($rider);

        return $data['type'] === 'seat_request_accepted'
            && $data['trip_id'] === $trip->id
            && $data['driver_name'] === $driver->first_name;
    });
});

it('dispatches SeatRequestRejected to the rider when the driver rejects', function () {
    Notification::fake();
    [$driver, $trip] = driverWithTrip();
    $rider = User::factory()->create();

    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    app(SeatRequestService::class)->reject($driver, $sr->id);

    Notification::assertSentTo($rider, SeatRequestRejected::class, function ($notification) use ($trip, $rider) {
        $data = $notification->toArray($rider);

        return $data['type'] === 'seat_request_rejected'
            && $data['trip_id'] === $trip->id;
    });
});

it('notification payload does NOT contain phone numbers', function () {
    Notification::fake();
    [$driver, $trip] = driverWithTrip();
    $rider = User::factory()->create(['phone' => '+905355555555']);

    app(SeatRequestService::class)->create($rider, $trip->id);

    Notification::assertSentTo($driver, SeatRequestCreated::class, function ($notification) use ($driver) {
        $data = $notification->toArray($driver);
        $json = json_encode($data);

        return ! str_contains($json, '+905');
    });
});

// ──────────────────────────────────────────────────
// GET /v1/notifications endpoint
// ──────────────────────────────────────────────────

it('returns the authenticated user notifications', function () {
    [$driver, $trip] = driverWithTrip();
    $rider = User::factory()->create();

    // Trigger a real notification (not faked) so it persists in DB.
    app(SeatRequestService::class)->create($rider, $trip->id);

    Sanctum::actingAs($driver);

    $response = $this->getJson('/v1/notifications');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    $response->assertJsonPath('data.0.type', 'seat_request_created');
    $response->assertJsonStructure([
        'data' => [['id', 'type', 'created_at', 'read_at', 'payload']],
        'meta',
    ]);
});

it('does not return another user notifications', function () {
    [$driver, $trip] = driverWithTrip();
    $rider = User::factory()->create();

    app(SeatRequestService::class)->create($rider, $trip->id);

    // Login as the rider — the notification went to the driver.
    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/notifications');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});

it('returns 401 when unauthenticated', function () {
    $this->getJson('/v1/notifications')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
