<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('GET /v1/driver/trips returns the driver own trips', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    Trip::factory()->count(2)->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED]);
    Trip::factory()->create(['driver_id' => User::factory()->driver()->create()->id]); // other driver

    Sanctum::actingAs($driver);

    $response = $this->getJson('/v1/driver/trips');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

it('GET /v1/driver/trips returns 401 when unauthenticated', function () {
    $this->getJson('/v1/driver/trips')
        ->assertStatus(401);
});

it('GET /v1/trips/{id}/seat-requests returns requests for the driver trip', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED]);

    SeatRequest::factory()->count(3)->create([
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    Sanctum::actingAs($driver);

    $response = $this->getJson("/v1/trips/{$trip->id}/seat-requests");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(3);
});

it('GET /v1/trips/{id}/seat-requests rejects non-driver', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/v1/trips/{$trip->id}/seat-requests")
        ->assertStatus(403);
});

// ──────────────────────────────────────────────────
// requests_count on /v1/driver/trips
// ──────────────────────────────────────────────────

it('GET /v1/driver/trips includes requests_count for each trip', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();

    $tripWithRequests = Trip::factory()->create(['driver_id' => $driver->id]);
    SeatRequest::factory()->count(3)->create(['trip_id' => $tripWithRequests->id]);

    $emptyTrip = Trip::factory()->create(['driver_id' => $driver->id]);

    Sanctum::actingAs($driver);

    $response = $this->getJson('/v1/driver/trips');
    $response->assertOk();

    // Response is ordered by created_at desc; the empty trip was
    // created after so it appears first.
    $rows = collect($response->json('data'))->keyBy('id');

    expect($rows[$tripWithRequests->id])->toHaveKey('requests_count');
    expect($rows[$tripWithRequests->id]['requests_count'])->toBe(3);
    expect($rows[$emptyTrip->id]['requests_count'])->toBe(0);
});

it('GET /v1/driver/trips does not N+1 on requests_count', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();

    // 5 trips each with 3 requests → a naive N+1 implementation
    // would issue at least 5 extra count queries on top of the
    // base trips query + driver eager load.
    $trips = Trip::factory()->count(5)->create(['driver_id' => $driver->id]);
    foreach ($trips as $trip) {
        SeatRequest::factory()->count(3)->create(['trip_id' => $trip->id]);
    }

    Sanctum::actingAs($driver);

    DB::enableQueryLog();
    $response = $this->getJson('/v1/driver/trips');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(5);

    // Ballpark ceiling — the withCount path should complete in a
    // handful of queries (pagination count + trips + driver +
    // count subquery). N+1 would blow past 10.
    expect($queries)->toBeLessThan(10);
});

// ──────────────────────────────────────────────────
// Driver resource enhancement — nested user name
// ──────────────────────────────────────────────────

it('GET /v1/trips/{id}/seat-requests includes nested rider name for the driver', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED]);

    $rider = User::factory()->create([
        'first_name' => 'أحمد',
        'last_name' => 'الخطيب',
    ]);
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => $rider->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    Sanctum::actingAs($driver);

    $response = $this->getJson("/v1/trips/{$trip->id}/seat-requests");
    $response->assertOk();

    $row = $response->json('data.0');
    expect($row)->toHaveKey('user');
    expect($row['user']['id'])->toBe($rider->id);
    expect($row['user']['first_name'])->toBe('أحمد');
    expect($row['user']['last_name'])->toBe('الخطيب');
});

it('GET /v1/trips/{id}/seat-requests does not leak rider phone or email', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => $rider->id,
    ]);

    Sanctum::actingAs($driver);

    $response = $this->getJson("/v1/trips/{$trip->id}/seat-requests");
    $response->assertOk();

    $userPayload = $response->json('data.0.user');
    expect($userPayload)->not->toHaveKey('phone');
    expect($userPayload)->not->toHaveKey('email');
    expect($userPayload)->not->toHaveKey('profile_photo_path');

    // Defensive: the raw body must not contain the rider's phone or
    // email anywhere.
    $body = $response->getContent();
    expect($body)->not->toContain($rider->phone);
    expect($body)->not->toContain($rider->email);
});

// ──────────────────────────────────────────────────
// Public browse endpoints stay backward compatible
// ──────────────────────────────────────────────────

it('GET /v1/trips (public feed) does NOT expose requests_count', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    SeatRequest::factory()->count(2)->create(['trip_id' => $trip->id]);

    $response = $this->getJson('/v1/trips');
    $response->assertOk();

    $row = $response->json('data.0');
    expect($row)->not->toHaveKey('requests_count');
});
