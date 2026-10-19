<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

// Some tests freeze the clock to assert exact future/past boundaries.
// Always reset afterwards so the frozen time never leaks to other tests.
afterEach(function () {
    Carbon::setTestNow();
});

function createDriver(): User
{
    $user = User::factory()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->create();

    return $user;
}

function publishedTrip(array $overrides = []): Trip
{
    return Trip::factory()->create(array_merge([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_PUBLISHED,
    ], $overrides));
}

// ──────────────────────────────────────────────────
// GET /v1/trips — listing
// ──────────────────────────────────────────────────

it('shows only requestable published trips in browse — full / cancelled / completed excluded', function () {
    // The rider feed shows only bookable trips. A full trip is not
    // requestable, so it is hidden from browse (it stays reachable by
    // direct link / "My Trips" via the detail route). cancelled + completed
    // are hidden too.
    publishedTrip();
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_CANCELLED]);
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_COMPLETED]);
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_FULL]);

    $response = $this->getJson('/v1/trips');

    $response->assertOk();
    // Only the published-with-seats trip survives.
    expect($response->json('data'))->toHaveCount(1);
    $returnedStatuses = collect($response->json('data'))->pluck('status')->sort()->values()->all();
    expect($returnedStatuses)->toBe(['published']);
});

it('returns a paginated response with meta', function () {
    for ($i = 0; $i < 20; $i++) {
        publishedTrip();
    }

    $response = $this->getJson('/v1/trips');

    $response->assertOk();
    $response->assertJsonStructure([
        'data',
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($response->json('data'))->toHaveCount(15); // default per_page
    expect($response->json('meta.total'))->toBe(20);
});

it('sorts trips by departure_at ascending', function () {
    $later = publishedTrip(['departure_at' => now()->addDays(5)]);
    $sooner = publishedTrip(['departure_at' => now()->addDays(1)]);

    $response = $this->getJson('/v1/trips');

    $response->assertOk();
    $ids = collect($response->json('data'))->pluck('id')->values()->all();
    expect($ids[0])->toBe($sooner->id);
    expect($ids[1])->toBe($later->id);
});

it('does not return cancelled trips', function () {
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_CANCELLED]);

    $response = $this->getJson('/v1/trips');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});

it('does not return completed trips', function () {
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_COMPLETED]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('hides full trips from the rider feed (not requestable)', function () {
    // Full trips can't be booked, so they only add noise to browse. Hidden
    // from the feed; still reachable by direct link / "My Trips" (detail
    // route) and present in backend/admin/history.
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_FULL]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('hides a published trip whose available_seats has reached 0', function () {
    // Defensive guard: even if a row sits at status=published but its seats
    // dropped to 0 (status/seat drift), it is not requestable, so the feed
    // must not surface it.
    publishedTrip(['available_seats' => 0]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('includes a published trip with available seats', function () {
    publishedTrip(['available_seats' => 2]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('does not expose the vehicle plate number on the public trip feed', function () {
    $driver = User::factory()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($driver)->create([
        'plate_number' => 'SECRET-PLATE-123',
        'seat_count' => 8,
    ]);
    Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);

    $vehicle = $this->getJson('/v1/trips')
        ->assertOk()
        ->json('data.0.vehicle');

    expect($vehicle)
        ->not->toHaveKey('plate_number')
        ->and($vehicle['id'])->toBeInt()
        ->and($vehicle['seat_count'])->toBe(8);
});

it('keeps a full trip reachable via the detail route (direct link / My Trips)', function () {
    // Hidden from the feed, but a future full trip still opens by id so an
    // accepted rider or anyone with the link can view it.
    $trip = Trip::factory()->create([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_FULL,
        'departure_at' => now()->addDay(),
    ]);

    $this->getJson("/v1/trips/{$trip->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $trip->id)
        ->assertJsonPath('data.status', 'full');
});

it('hides in_progress trips from the rider feed', function () {
    // in_progress trips are never bookable and should not appear in the
    // public browse. Riders already on one reach it via the Activity tab
    // (seat-request endpoints), not the feed.
    Trip::factory()->create(['driver_id' => createDriver()->id, 'status' => Trip::STATUS_IN_PROGRESS]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

// ──────────────────────────────────────────────────
// Filters
// ──────────────────────────────────────────────────

it('filters by origin_area', function () {
    publishedTrip(['origin_area' => 'المزة']);
    publishedTrip(['origin_area' => 'المالكي']);

    $response = $this->getJson('/v1/trips?origin_area=المزة');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.origin_area'))->toBe('المزة');
});

it('filters by destination_area', function () {
    publishedTrip(['destination_area' => 'الحمدانية']);
    publishedTrip(['destination_area' => 'المالكي']);

    $response = $this->getJson('/v1/trips?destination_area=الحمدانية');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.destination_area'))->toBe('الحمدانية');
});

it('filters by origin_city', function () {
    publishedTrip(['origin_city' => 'دمشق']);
    publishedTrip(['origin_city' => 'حلب']);

    $response = $this->getJson('/v1/trips?origin_city=دمشق');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.origin_city'))->toBe('دمشق');
});

it('filters by destination_city', function () {
    publishedTrip(['destination_city' => 'حمص']);
    publishedTrip(['destination_city' => 'اللاذقية']);

    $response = $this->getJson('/v1/trips?destination_city=حمص');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.destination_city'))->toBe('حمص');
});

it('combines origin_city and destination_city', function () {
    $target = publishedTrip(['origin_city' => 'دمشق', 'destination_city' => 'حلب']);
    publishedTrip(['origin_city' => 'دمشق', 'destination_city' => 'حمص']); // wrong destination
    publishedTrip(['origin_city' => 'حمص', 'destination_city' => 'حلب']); // wrong origin

    $response = $this->getJson('/v1/trips?origin_city=دمشق&destination_city=حلب');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.id'))->toBe($target->id);
});

it('applies the city filter server-side ACROSS pages (not just the first page)', function () {
    // 18 matching trips + noise. The root fix: city filtering happens in SQL,
    // so the full matching set is paginated — page 2 returns the overflow,
    // instead of the client filtering only the first 15 it happened to load.
    for ($i = 0; $i < 18; $i++) {
        publishedTrip(['origin_city' => 'دمشق', 'destination_city' => 'حلب']);
    }
    publishedTrip(['origin_city' => 'حمص', 'destination_city' => 'حلب']); // noise

    $page1 = $this->getJson('/v1/trips?origin_city=دمشق&destination_city=حلب');
    $page1->assertOk();
    expect($page1->json('data'))->toHaveCount(15);
    expect($page1->json('meta.total'))->toBe(18);
    expect($page1->json('meta.last_page'))->toBe(2);

    $page2 = $this->getJson('/v1/trips?origin_city=دمشق&destination_city=حلب&page=2');
    $page2->assertOk();
    expect($page2->json('data'))->toHaveCount(3);
    // every returned trip matches the filter — no noise leaked in
    foreach ($page2->json('data') as $trip) {
        expect($trip['origin_city'])->toBe('دمشق');
        expect($trip['destination_city'])->toBe('حلب');
    }
});

it('filters by date (same day)', function () {
    publishedTrip(['departure_at' => now()->addDays(2)->setTime(8, 0)]);
    publishedTrip(['departure_at' => now()->addDays(3)->setTime(14, 0)]);

    $targetDate = now()->addDays(2)->format('Y-m-d');
    $response = $this->getJson("/v1/trips?date={$targetDate}");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('filters by minimum available seats', function () {
    publishedTrip(['available_seats' => 2]);
    publishedTrip(['available_seats' => 4]);

    $response = $this->getJson('/v1/trips?seats=3');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.available_seats'))->toBeGreaterThanOrEqual(3);
});

it('combines multiple filters', function () {
    $target = publishedTrip([
        'origin_area' => 'المزة',
        'destination_area' => 'الحمدانية',
        'departure_at' => now()->addDays(2)->setTime(10, 0),
        'available_seats' => 3,
    ]);
    publishedTrip(['origin_area' => 'المالكي']); // wrong origin
    publishedTrip(['origin_area' => 'المزة', 'available_seats' => 1]); // too few seats

    $date = now()->addDays(2)->format('Y-m-d');
    $response = $this->getJson("/v1/trips?origin_area=المزة&destination_area=الحمدانية&date={$date}&seats=2");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.id'))->toBe($target->id);
});

// ──────────────────────────────────────────────────
// GET /v1/trips/{id} — detail
// ──────────────────────────────────────────────────

it('returns a published trip by id', function () {
    $trip = publishedTrip(['origin_city' => 'دمشق']);

    $response = $this->getJson("/v1/trips/{$trip->id}");

    $response->assertOk();
    $response->assertJsonPath('data.id', $trip->id);
    $response->assertJsonPath('data.origin_city', 'دمشق');
    $response->assertJsonStructure([
        'data' => [
            'id', 'driver', 'origin_city', 'origin_area',
            'destination_city', 'destination_area',
            'departure_at', 'available_seats', 'price',
            'notes', 'status', 'created_at',
        ],
    ]);
});

it('returns 404 for a non-existent trip', function () {
    $this->getJson('/v1/trips/999999')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('returns 404 for a cancelled trip', function () {
    $trip = Trip::factory()->create([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_CANCELLED,
    ]);

    $this->getJson("/v1/trips/{$trip->id}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('returns 404 for a completed trip', function () {
    $trip = Trip::factory()->create([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_COMPLETED,
    ]);

    $this->getJson("/v1/trips/{$trip->id}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('includes the driver object in the detail response', function () {
    $trip = publishedTrip();

    $response = $this->getJson("/v1/trips/{$trip->id}");

    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [
            'driver' => ['id', 'first_name', 'last_name', 'profile_photo_url'],
        ],
    ]);
});

// ──────────────────────────────────────────────────
// Public access (no auth required)
// ──────────────────────────────────────────────────

it('allows unauthenticated access to trip listing', function () {
    publishedTrip();

    $this->getJson('/v1/trips')
        ->assertOk();
});

it('allows unauthenticated access to trip detail', function () {
    $trip = publishedTrip();

    $this->getJson("/v1/trips/{$trip->id}")
        ->assertOk();
});

// ──────────────────────────────────────────────────
// total_seats — remaining + accepted, never vehicle.seat_count
// ──────────────────────────────────────────────────

it('exposes total_seats = available_seats + sum(accepted seats_count) on list', function () {
    // Vehicle has 6 seats but the driver offered only 5. One rider accepted
    // with seats_count=3, so available_seats=2 after decrement. total_seats
    // must be 5, NOT 6 (vehicle capacity).
    $driver = createDriver();
    $driver->vehicle->update(['seat_count' => 6]);

    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 2, // after a 3-seat accept on an originally 5-seat trip
    ]);

    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => $rider->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);

    $data = $this->getJson('/v1/trips')->assertOk()->json('data.0');

    expect($data['available_seats'])->toBe(2);
    expect($data['total_seats'])->toBe(5);
});

it('exposes total_seats on trip detail', function () {
    $trip = publishedTrip(['available_seats' => 2]);
    SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 3,
    ]);

    $data = $this->getJson("/v1/trips/{$trip->id}")->assertOk()->json('data');

    expect($data['total_seats'])->toBe(5);
});

it('total_seats equals available_seats when no accepts exist', function () {
    $trip = publishedTrip(['available_seats' => 4]);

    $data = $this->getJson("/v1/trips/{$trip->id}")->assertOk()->json('data');

    expect($data['total_seats'])->toBe(4);
});

// ──────────────────────────────────────────────────
// Stale (past-departure) visibility — feed must hide trips whose
// departure has already passed, even before the scheduler expires them.
// ──────────────────────────────────────────────────

it('excludes a published trip whose departure_at is in the past', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    publishedTrip(['departure_at' => Carbon::now()->subDay()]); // still status=published

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('excludes a full trip whose departure_at is in the past', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    Trip::factory()->create([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_FULL,
        'departure_at' => Carbon::now()->subHour(),
    ]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('includes a future published trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    publishedTrip(['departure_at' => Carbon::now()->addDay()]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('hides a future full trip from the feed (not requestable)', function () {
    // Even though its departure is in the future, a full trip can't be
    // booked, so it does not appear in browse. (It stays reachable via the
    // detail route — covered above.)
    Carbon::setTestNow('2026-05-15 12:00:00');
    Trip::factory()->create([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_FULL,
        'departure_at' => Carbon::now()->addDay(),
    ]);

    $this->getJson('/v1/trips')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('boundary: a trip departing one minute in the future is visible, one minute in the past is hidden', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $future = publishedTrip(['departure_at' => Carbon::now()->addMinute()]);
    publishedTrip(['departure_at' => Carbon::now()->subMinute()]);

    $data = $this->getJson('/v1/trips')->assertOk()->json('data');
    expect($data)->toHaveCount(1);
    expect($data[0]['id'])->toBe($future->id);
});

// ──────────────────────────────────────────────────
// Trip details — stale published/full hidden from riders (404),
// but the trip's own driver still sees it (history).
// ──────────────────────────────────────────────────

it('returns 404 when a non-driver opens a stale published trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $trip = publishedTrip(['departure_at' => Carbon::now()->subDay()]);

    // Unauthenticated rider (guest) — public detail route.
    $this->getJson("/v1/trips/{$trip->id}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('returns 404 when a non-driver opens a stale full trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $trip = Trip::factory()->create([
        'driver_id' => createDriver()->id,
        'status' => Trip::STATUS_FULL,
        'departure_at' => Carbon::now()->subHour(),
    ]);

    Sanctum::actingAs(User::factory()->create()); // a rider, not the driver
    $this->getJson("/v1/trips/{$trip->id}")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('returns 200 when a non-driver opens a future published trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $trip = publishedTrip(['departure_at' => Carbon::now()->addDay()]);

    $this->getJson("/v1/trips/{$trip->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $trip->id);
});

it('lets the driver still view their own past trip (history)', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $driver = createDriver();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => Carbon::now()->subDay(),
    ]);

    Sanctum::actingAs($driver);
    $this->getJson("/v1/trips/{$trip->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $trip->id);
});
