<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;

// Disable throttle so idempotency + rate-limiter don't interfere with tests
// that call publish multiple times.
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

function eligibleDriver(array $overrides = []): User
{
    $user = User::factory()->driver()->create(array_merge([
        'profile_photo_path' => 'photos/test.jpg',
    ], $overrides));
    // withPhoto(): a vehicle with no car photo now blocks publishing
    // (vehicle_photos_missing), so a fully-eligible driver needs one.
    Vehicle::factory()->for($user)->withPhoto()->create(['seat_count' => 4]);

    return $user;
}

function validTripPayload(array $overrides = []): array
{
    return array_merge([
        'origin_city' => 'istanbul',
        'origin_area' => 'Kadıköy',
        'destination_city' => 'ankara',
        'destination_area' => 'Kızılay',
        'departure_at' => now()->addDay()->format('Y-m-d H:i:s'),
        'available_seats' => 3,
        'price' => 500,
        'notes' => 'رحلة مريحة',
    ], $overrides);
}

// ──────────────────────────────────────────────────
// Eligibility gate (trust-sensitive)
// ──────────────────────────────────────────────────

it('rejects a user with unverified email', function () {
    $user = User::factory()->driver()->emailUnverified()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'elig-1')
        ->postJson('/v1/trips', validTripPayload());

    $response->assertStatus(403);
    $response->assertJsonPath('error.code', 'driver_not_eligible');
    // Email verification is REQUIRED to publish — no trip is created.
    expect(Trip::count())->toBe(0);
});

// v1 PUBLISH POLICY: phone verification is intentionally NOT required to
// publish for v1 (deferred until OTP/WhatsApp is production-ready). A
// driver with a VERIFIED email but an UNVERIFIED phone — and a valid
// profile photo + vehicle + payload — CAN publish. This replaces the old
// "rejects unverified phone" expectation, which encoded the post-v1 gate.
it('allows a driver with verified email but unverified phone to publish (v1: phone gate deferred)', function () {
    $user = User::factory()->driver()->phoneUnverified()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create(['seat_count' => 4]);
    Sanctum::actingAs($user);

    // Precondition: email verified, phone NOT verified.
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->phone_verified_at)->toBeNull();

    $response = $this->withHeader('Idempotency-Key', 'elig-2')
        ->postJson('/v1/trips', validTripPayload());

    $response->assertStatus(201);
    $response->assertJsonPath('data.status', 'published');
    expect(Trip::count())->toBe(1);
    expect(Trip::first()->driver_id)->toBe($user->id);
});

it('rejects a user without a profile photo', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Vehicle::factory()->for($user)->create();
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'elig-3')
        ->postJson('/v1/trips', validTripPayload());

    $response->assertStatus(403);
    $response->assertJsonPath('error.code', 'driver_not_eligible');
});

it('rejects a user without a vehicle', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    // no vehicle
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'elig-4')
        ->postJson('/v1/trips', validTripPayload());

    $response->assertStatus(403);
    $response->assertJsonPath('error.code', 'driver_not_eligible');
});

it('rejects a driver whose vehicle has no photo (vehicle_photos_missing)', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->create(['seat_count' => 4]); // NO photo
    Sanctum::actingAs($user);

    // Publish is blocked. (The publish-time 403 carries no blocker detail —
    // StoreTripRequest::authorize() throws DriverNotEligibleException without
    // blockers; the client reads the specific codes from /driver/profile.)
    $this->withHeader('Idempotency-Key', 'elig-5')
        ->postJson('/v1/trips', validTripPayload())
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'driver_not_eligible');
    expect(Trip::count())->toBe(0);

    // The new blocker is surfaced to the client via /driver/profile.
    $this->getJson('/v1/driver/profile')
        ->assertOk()
        ->assertJsonPath('data.can_publish', false)
        ->assertJsonPath('data.publish_blockers', ['vehicle_photos_missing']);
});

// ──────────────────────────────────────────────────
// Validation
// ──────────────────────────────────────────────────

it('rejects missing required fields', function () {
    Sanctum::actingAs(eligibleDriver());

    $response = $this->withHeader('Idempotency-Key', 'val-1')
        ->postJson('/v1/trips', []);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');

    $fields = collect($response->json('error.details'))->pluck('field');
    expect($fields)->toContain('origin_city');
    expect($fields)->toContain('origin_area');
    expect($fields)->toContain('destination_city');
    expect($fields)->toContain('destination_area');
    expect($fields)->toContain('departure_at');
    expect($fields)->toContain('available_seats');
    expect($fields)->toContain('price');
});

it('rejects departure_at in the past', function () {
    Sanctum::actingAs(eligibleDriver());

    $response = $this->withHeader('Idempotency-Key', 'val-2')
        ->postJson('/v1/trips', validTripPayload([
            'departure_at' => now()->subDay()->format('Y-m-d H:i:s'),
        ]));

    $response->assertStatus(422);
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('departure_at');
});

it('rejects price above 10000000', function () {
    Sanctum::actingAs(eligibleDriver());

    $response = $this->withHeader('Idempotency-Key', 'val-3')
        ->postJson('/v1/trips', validTripPayload(['price' => 10000001]));

    $response->assertStatus(422);
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('price');
});

it('rejects notes longer than 500 characters', function () {
    Sanctum::actingAs(eligibleDriver());

    $response = $this->withHeader('Idempotency-Key', 'val-4')
        ->postJson('/v1/trips', validTripPayload(['notes' => str_repeat('أ', 501)]));

    $response->assertStatus(422);
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('notes');
});

// ──────────────────────────────────────────────────
// Seat count cap
// ──────────────────────────────────────────────────

it('rejects available_seats exceeding vehicle seat_count', function () {
    $user = eligibleDriver(); // vehicle has seat_count=4
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'seat-1')
        ->postJson('/v1/trips', validTripPayload(['available_seats' => 5]));

    $response->assertStatus(422);
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('available_seats');
});

it('accepts available_seats equal to vehicle seat_count (boundary)', function () {
    $user = eligibleDriver();
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'seat-2')
        ->postJson('/v1/trips', validTripPayload(['available_seats' => 4]));

    $response->assertCreated();
    $response->assertJsonPath('data.available_seats', 4);
});

// ──────────────────────────────────────────────────
// Successful publish
// ──────────────────────────────────────────────────

it('publishes a trip and returns 201 with TripResource', function () {
    $user = eligibleDriver();
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'pub-1')
        ->postJson('/v1/trips', validTripPayload());

    $response->assertCreated();
    $response->assertJsonStructure([
        'data' => [
            'id', 'driver', 'origin_city', 'origin_area',
            'destination_city', 'destination_area',
            'departure_at', 'available_seats', 'price',
            'notes', 'status', 'created_at',
        ],
    ]);
    $response->assertJsonPath('data.origin_city', 'istanbul');
    $response->assertJsonPath('data.status', 'published');
    $response->assertJsonPath('data.driver.id', $user->id);
    $response->assertJsonPath('data.driver.first_name', $user->first_name);

    expect(Trip::where('driver_id', $user->id)->count())->toBe(1);
});

it('returns 401 when unauthenticated', function () {
    $this->postJson('/v1/trips', validTripPayload(), ['Idempotency-Key' => 'anon-1'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('requires an Idempotency-Key header', function () {
    Sanctum::actingAs(eligibleDriver());

    $this->postJson('/v1/trips', validTripPayload())
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});
