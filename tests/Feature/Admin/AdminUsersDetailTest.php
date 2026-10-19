<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\DriverRating;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;

function adminUsersDetailToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated detail request', function () {
    $user = User::factory()->create();
    $this->getJson('/v1/admin/users/'.$user->id)->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability on detail', function () {
    $user = User::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/users/'.$user->id)->assertForbidden();
});

it('rejects a mobile User token on detail', function () {
    $user = User::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/users/'.$user->id)->assertUnauthorized();
});

it('allows both moderator and super_admin on detail', function () {
    $user = User::factory()->create();
    foreach ([AdminUser::factory()->create(), AdminUser::factory()->superAdmin()->create()] as $admin) {
        $token = $admin->createToken('t', ['admin'])->plainTextToken;
        $this->withToken($token)->getJson('/v1/admin/users/'.$user->id)->assertOk();
    }
});

it('returns a 404 not_found envelope for a missing user', function () {
    $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/999999')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

// --- shape + PII + sensitive-absence ---------------------------------------

it('returns a stable shape with intentional PII and no sensitive fields', function () {
    $user = User::factory()->driver()->create([
        'email' => 'seen@example.com', 'phone' => '+963900222333',
    ]);
    Vehicle::factory()->withPhoto()->for($user)->create();

    $res = $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$user->id)->assertOk();

    $res->assertJsonStructure([
        'data' => [
            'id', 'first_name', 'last_name', 'full_name', 'email', 'phone',
            'account_type', 'profile_photo_url', 'created_at',
            'email_verified', 'phone_verified', 'can_publish', 'driver_onboarding_step',
            'vehicle_summary' => [
                'id', 'make', 'model', 'color', 'plate_number', 'seat_count', 'year', 'archived', 'has_photo',
            ],
            'recent_trips_as_driver', 'recent_bookings_as_rider',
            'rating_received' => ['average', 'count'],
        ],
    ]);

    expect($res->json('data.email'))->toBe('seen@example.com')
        ->and($res->json('data.phone'))->toBe('+963900222333');

    $data = $res->json('data');
    expect($data)->not->toHaveKey('password')
        ->and($data)->not->toHaveKey('remember_token')
        ->and($data)->not->toHaveKey('google_id')
        ->and($data)->not->toHaveKey('auth_provider')
        ->and($res->json('data.rating_received'))->not->toHaveKey('comment');
});

// --- vehicle_summary / has_photo -------------------------------------------

it('computes has_photo from the legacy photo_path column', function () {
    $user = User::factory()->driver()->create();
    Vehicle::factory()->for($user)->create()->forceFill(['photo_path' => 'legacy/car.jpg'])->save();

    $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$user->id)
        ->assertOk()->assertJsonPath('data.vehicle_summary.has_photo', true);
});

it('computes has_photo from a vehicle_photos row', function () {
    $user = User::factory()->driver()->create();
    Vehicle::factory()->withPhoto()->for($user)->create();

    $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$user->id)
        ->assertOk()->assertJsonPath('data.vehicle_summary.has_photo', true);
});

it('returns a null vehicle_summary when the user has no vehicle', function () {
    $user = User::factory()->create();

    $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$user->id)
        ->assertOk()->assertJsonPath('data.vehicle_summary', null);
});

// --- capped recent lists ---------------------------------------------------

it('caps recent_trips_as_driver at 10', function () {
    $driver = User::factory()->driver()->create();
    Trip::factory()->count(12)->create(['driver_id' => $driver->id]);

    $res = $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$driver->id)->assertOk();
    expect($res->json('data.recent_trips_as_driver'))->toHaveCount(10);
});

it('caps recent_bookings_as_rider at 10', function () {
    $rider = User::factory()->create();
    for ($i = 0; $i < 12; $i++) {
        $trip = Trip::factory()->create();
        SeatRequest::factory()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    }

    $res = $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$rider->id)->assertOk();
    expect($res->json('data.recent_bookings_as_rider'))->toHaveCount(10);
});

// --- ratings aggregate (no comment) ----------------------------------------

it('aggregates ratings received without exposing comment text', function () {
    $driver = User::factory()->driver()->create();

    foreach ([4, 5] as $stars) {
        $trip = Trip::factory()->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_COMPLETED]);
        $rater = User::factory()->create();
        $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rater->id, 'trip_id' => $trip->id]);
        DriverRating::create([
            'rater_user_id' => $rater->id,
            'driver_user_id' => $driver->id,
            'seat_request_id' => $sr->id,
            'rating' => $stars,
            'comment' => 'secret feedback',
        ]);
    }

    $res = $this->withToken(adminUsersDetailToken())->getJson('/v1/admin/users/'.$driver->id)->assertOk();

    expect($res->json('data.rating_received.count'))->toBe(2)
        ->and($res->json('data.rating_received.average'))->toBe(4.5)
        ->and($res->json('data.rating_received'))->not->toHaveKey('comment');

    expect(json_encode($res->json()))->not->toContain('secret feedback');
});

// --- regression: mobile resource unchanged ---------------------------------

it('does not change the mobile /v1/auth/me resource shape', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $res = $this->withToken($token)->getJson('/v1/auth/me')->assertOk();
    $res->assertJsonPath('data.id', $user->id);
    expect($res->json('data'))->toHaveKey('can_publish')->not->toHaveKey('trips_count');
});
