<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * Helper: creates a driver (with vehicle + photo so they're eligible)
 * and a published trip owned by that driver, returning the trip.
 * Independent from the helpers in SeatRequestTest.php so these tests
 * don't rely on ordering or shared global state.
 */
function myRequestsTrip(array $overrides = []): Trip
{
    $driver = User::factory()->create([
        'first_name' => 'درايفر',
        'last_name' => 'تيست',
        'profile_photo_path' => 'photos/d.jpg',
    ]);
    Vehicle::factory()->for($driver)->create();

    return Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));
}

// ──────────────────────────────────────────────────
// Authentication
// ──────────────────────────────────────────────────

it('GET /v1/seat-requests returns 401 when unauthenticated', function () {
    $this->getJson('/v1/seat-requests')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

// ──────────────────────────────────────────────────
// Rider isolation — only own requests are returned
// ──────────────────────────────────────────────────

it('GET /v1/seat-requests returns only the authenticated rider\'s own requests', function () {
    // Three distinct trips because there is a DB-level unique
    // constraint on (user_id, trip_id) in seat_requests — a single
    // rider cannot hold two rows against the same trip.
    $trip1 = myRequestsTrip();
    $trip2 = myRequestsTrip();
    $trip3 = myRequestsTrip();

    $rider = User::factory()->create();
    $otherRider = User::factory()->create();

    // 2 requests owned by the rider we'll authenticate as
    SeatRequest::factory()->create(['user_id' => $rider->id, 'trip_id' => $trip1->id]);
    SeatRequest::factory()->create(['user_id' => $rider->id, 'trip_id' => $trip2->id]);
    // 1 request owned by a different rider — must NOT appear
    SeatRequest::factory()->create(['user_id' => $otherRider->id, 'trip_id' => $trip3->id]);

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/seat-requests');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);

    // Every returned request belongs to the authenticated rider
    foreach ($response->json('data') as $row) {
        expect($row['user_id'])->toBe($rider->id);
    }
});

// ──────────────────────────────────────────────────
// Trip summary + nested driver
// ──────────────────────────────────────────────────

it('GET /v1/seat-requests includes trip summary with nested driver name', function () {
    $trip = myRequestsTrip([
        'origin_city' => 'دمشق',
        'origin_area' => 'المزة',
        'destination_city' => 'حلب',
        'destination_area' => 'الحمدانية',
        'price' => 50000,
    ]);
    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/seat-requests');
    $response->assertOk();

    $row = $response->json('data.0');
    expect($row)->toHaveKey('trip');
    expect($row['trip']['id'])->toBe($trip->id);
    expect($row['trip']['origin_city'])->toBe('دمشق');
    expect($row['trip']['origin_area'])->toBe('المزة');
    expect($row['trip']['destination_city'])->toBe('حلب');
    expect($row['trip']['destination_area'])->toBe('الحمدانية');
    expect($row['trip']['price'])->toBe(50000);
    expect($row['trip']['departure_at'])->toBeString();
    expect($row['trip']['available_seats'])->toBe(3);

    expect($row['trip']['driver']['id'])->toBe($trip->driver_id);
    expect($row['trip']['driver']['first_name'])->toBe('درايفر');
    expect($row['trip']['driver']['last_name'])->toBe('تيست');
});

// ──────────────────────────────────────────────────
// Sensitive-field leakage checks
// ──────────────────────────────────────────────────

it('GET /v1/seat-requests does not leak driver phone or email', function () {
    $trip = myRequestsTrip();
    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/seat-requests');
    $response->assertOk();

    $driverPayload = $response->json('data.0.trip.driver');
    expect($driverPayload)->not->toHaveKey('phone');
    expect($driverPayload)->not->toHaveKey('email');
    // profile_photo_path (the internal column) must never leak. The
    // public `profile_photo_url` IS intentionally exposed for avatar
    // rendering — photos are not trust-sensitive (see product.md §9,
    // only phone / chat / WhatsApp / Telegram are gated by acceptance).
    expect($driverPayload)->not->toHaveKey('profile_photo_path');

    // The raw response body should not contain the driver's phone
    // string anywhere — defensive check against accidental serialization
    $body = $response->getContent();
    expect($body)->not->toContain($trip->driver->phone);
    expect($body)->not->toContain($trip->driver->email);
});

it('GET /v1/seat-requests does not nest the rider\'s own user object', function () {
    // The rider already knows who they are; no need to nest their own
    // user payload. The myIndex controller deliberately does NOT
    // eager-load the user relation, so `user` should be absent.
    $trip = myRequestsTrip();
    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/seat-requests');
    $response->assertOk();

    $row = $response->json('data.0');
    expect($row)->not->toHaveKey('user');
});

// ──────────────────────────────────────────────────
// Ordering + pagination
// ──────────────────────────────────────────────────

it('GET /v1/seat-requests returns requests sorted by created_at desc', function () {
    // Distinct trips — see unique-constraint note on the isolation test.
    $tripOld = myRequestsTrip();
    $tripNew = myRequestsTrip();
    $rider = User::factory()->create();

    $older = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $tripOld->id,
        'created_at' => now()->subDays(2),
    ]);
    $newer = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $tripNew->id,
        'created_at' => now(),
    ]);

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/seat-requests');
    $response->assertOk();

    $ids = array_map(fn ($row) => $row['id'], $response->json('data'));
    expect($ids)->toBe([$newer->id, $older->id]);
});

it('GET /v1/seat-requests paginates at 20 per page', function () {
    $trip = myRequestsTrip();
    $rider = User::factory()->create();

    // Create 25 requests for this rider across different trips
    // (one trip to keep it simple — the unique constraint is on
    // (user_id, trip_id, active statuses) so we vary trip_id).
    for ($i = 0; $i < 25; $i++) {
        $t = myRequestsTrip();
        SeatRequest::factory()->create([
            'user_id' => $rider->id,
            'trip_id' => $t->id,
        ]);
    }

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/seat-requests');
    $response->assertOk();
    expect($response->json('data'))->toHaveCount(20);
    expect($response->json('meta.per_page'))->toBe(20);
    expect($response->json('meta.total'))->toBe(25);

    $page2 = $this->getJson('/v1/seat-requests?page=2');
    $page2->assertOk();
    expect($page2->json('data'))->toHaveCount(5);
});

// ──────────────────────────────────────────────────
// N+1 guard — make sure trip.driver eager-load is in place
// ──────────────────────────────────────────────────

it('GET /v1/seat-requests does not N+1 on trip or driver relations', function () {
    $rider = User::factory()->create();

    // 5 requests across 5 distinct trips owned by 5 distinct drivers
    for ($i = 0; $i < 5; $i++) {
        $trip = myRequestsTrip();
        SeatRequest::factory()->create([
            'user_id' => $rider->id,
            'trip_id' => $trip->id,
        ]);
    }

    Sanctum::actingAs($rider);

    DB::enableQueryLog();
    $response = $this->getJson('/v1/seat-requests');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(5);

    // Ballpark ceiling — catches a regression where we forgot the
    // eager load and each row triggered two extra queries (trip +
    // driver). A naive N+1 implementation would be ~15+ queries
    // here. The with('trip.driver') path should stay well under 10.
    expect($queries)->toBeLessThan(10);
});
