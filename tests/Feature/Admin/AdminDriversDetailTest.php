<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\DriverRating;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;

function adminDriversDetailToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated detail request', function () {
    $driver = User::factory()->driver()->create();
    $this->getJson('/v1/admin/drivers/'.$driver->id)->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability on detail', function () {
    $driver = User::factory()->driver()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/drivers/'.$driver->id)->assertForbidden();
});

it('rejects a mobile User token on detail', function () {
    $driver = User::factory()->driver()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/drivers/'.$driver->id)->assertUnauthorized();
});

it('allows both moderator and super_admin on detail', function () {
    $driver = User::factory()->driver()->create();
    foreach ([AdminUser::factory()->create(), AdminUser::factory()->superAdmin()->create()] as $admin) {
        $token = $admin->createToken('t', ['admin'])->plainTextToken;
        $this->withToken($token)->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();
    }
});

// --- driver scope on detail ------------------------------------------------

it('returns a 404 not_found envelope for a missing id', function () {
    $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/999999')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

it('returns 404 for a pure rider (no driver footprint)', function () {
    $rider = User::factory()->create(); // no vehicle, no trips

    $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$rider->id)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

it('allows a former driver: a rider with an archived vehicle', function () {
    $user = User::factory()->create();
    Vehicle::factory()->archived()->for($user)->create();

    $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$user->id)->assertOk();
});

it('allows a former driver: a rider with trips as driver', function () {
    $user = User::factory()->create();
    Trip::factory()->create(['driver_id' => $user->id]);

    $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$user->id)->assertOk();
});

// --- shape + PII + sensitive-absence ---------------------------------------

it('returns a stable driver detail shape with intentional PII and no sensitive fields', function () {
    $driver = User::factory()->driver()->create([
        'email' => 'seen@example.com', 'phone' => '+963900222333',
    ]);
    Vehicle::factory()->withPhoto()->for($driver)->create(['plate_number' => '424242']);

    $res = $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();

    $res->assertJsonStructure([
        'data' => [
            'id', 'first_name', 'last_name', 'full_name', 'email', 'phone',
            'account_type', 'profile_photo_url', 'created_at',
            'email_verified', 'phone_verified', 'can_publish', 'driver_onboarding_step',
            'vehicle_summary' => [
                'id', 'make', 'model', 'color', 'plate_number', 'seat_count', 'year', 'archived', 'has_photo', 'photos',
            ],
            'recent_trips_as_driver', 'trip_status_breakdown',
            'rating_received' => ['average', 'count'],
            'recent_ratings',
        ],
    ]);

    expect($res->json('data.email'))->toBe('seen@example.com')
        ->and($res->json('data.phone'))->toBe('+963900222333')
        ->and($res->json('data.vehicle_summary.plate_number'))->toBe('424242');

    $data = $res->json('data');
    expect($data)->not->toHaveKey('password')
        ->and($data)->not->toHaveKey('remember_token')
        ->and($data)->not->toHaveKey('google_id')
        ->and($data)->not->toHaveKey('auth_provider')
        // Driver detail is driver-focused — no rider-booking history here.
        ->and($data)->not->toHaveKey('recent_bookings_as_rider');
});

// --- vehicle photos --------------------------------------------------------

it('includes vehicle photos when present', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->withPhoto()->for($driver)->create();

    $res = $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();

    expect($res->json('data.vehicle_summary.has_photo'))->toBeTrue()
        ->and($res->json('data.vehicle_summary.photos'))->toHaveCount(1)
        ->and($res->json('data.vehicle_summary.photos.0'))->toHaveKeys(['id', 'kind', 'url']);
});

it('returns a null vehicle_summary when a driver (via trips) has no vehicle', function () {
    $driver = User::factory()->driver()->create();
    Trip::factory()->create(['driver_id' => $driver->id]);

    $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)
        ->assertOk()->assertJsonPath('data.vehicle_summary', null);
});

// --- trip status breakdown -------------------------------------------------

it('returns trip_status_breakdown with every status key', function () {
    $driver = User::factory()->driver()->create();
    Trip::factory()->count(2)->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_COMPLETED]);
    Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED]);
    Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_CANCELLED]);

    $res = $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();
    $breakdown = $res->json('data.trip_status_breakdown');

    expect($breakdown)->toHaveKeys(['published', 'full', 'in_progress', 'completed', 'cancelled', 'expired'])
        ->and($breakdown['completed'])->toBe(2)
        ->and($breakdown['published'])->toBe(1)
        ->and($breakdown['cancelled'])->toBe(1)
        ->and($breakdown['full'])->toBe(0)
        ->and($breakdown['in_progress'])->toBe(0)
        ->and($breakdown['expired'])->toBe(0);
});

// --- ratings (aggregate + recent summaries, no comment) --------------------

it('returns recent rating summaries and an aggregate without exposing comment text', function () {
    $driver = User::factory()->driver()->create();

    foreach ([4, 5] as $stars) {
        $trip = Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_COMPLETED]);
        $rater = User::factory()->create(['first_name' => 'Sara', 'last_name' => 'Khalil']);
        $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rater->id, 'trip_id' => $trip->id]);
        DriverRating::create([
            'rater_user_id' => $rater->id,
            'driver_user_id' => $driver->id,
            'seat_request_id' => $sr->id,
            'rating' => $stars,
            'comment' => 'secret feedback',
        ]);
    }

    $res = $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();

    expect($res->json('data.rating_received.count'))->toBe(2)
        ->and($res->json('data.rating_received.average'))->toBe(4.5)
        ->and($res->json('data.rating_received'))->not->toHaveKey('comment')
        ->and($res->json('data.recent_ratings'))->toHaveCount(2)
        ->and($res->json('data.recent_ratings.0'))->toHaveKeys(['rating', 'created_at', 'rater_display_name'])
        ->and($res->json('data.recent_ratings.0'))->not->toHaveKey('comment');

    // Defence in depth: the comment text must not leak anywhere in the payload.
    expect(json_encode($res->json()))->not->toContain('secret feedback');
});

it('returns null rating + empty recent_ratings for an unrated driver', function () {
    $driver = User::factory()->driver()->create();

    $res = $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();

    expect($res->json('data.rating_received.average'))->toBeNull()
        ->and($res->json('data.rating_received.count'))->toBe(0)
        ->and($res->json('data.recent_ratings'))->toHaveCount(0);
});

// --- capped recent trips ---------------------------------------------------

it('caps recent_trips_as_driver at 10', function () {
    $driver = User::factory()->driver()->create();
    Trip::factory()->count(12)->create(['driver_id' => $driver->id]);

    $res = $this->withToken(adminDriversDetailToken())->getJson('/v1/admin/drivers/'.$driver->id)->assertOk();
    expect($res->json('data.recent_trips_as_driver'))->toHaveCount(10);
});

// --- regression: mobile resource unchanged ---------------------------------

it('does not change the mobile /v1/auth/me resource shape', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $res = $this->withToken($token)->getJson('/v1/auth/me')->assertOk();
    $res->assertJsonPath('data.id', $user->id);
    expect($res->json('data'))->toHaveKey('can_publish')->not->toHaveKey('trip_status_breakdown');
});
