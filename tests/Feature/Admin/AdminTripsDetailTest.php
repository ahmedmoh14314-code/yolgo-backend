<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;

function adminTripsDetailToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated detail request', function () {
    $trip = Trip::factory()->create();
    $this->getJson('/v1/admin/trips/'.$trip->id)->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability on detail', function () {
    $trip = Trip::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/trips/'.$trip->id)->assertForbidden();
});

it('rejects a mobile User token on detail', function () {
    $trip = Trip::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/trips/'.$trip->id)->assertUnauthorized();
});

it('allows both moderator and super_admin on detail', function () {
    $trip = Trip::factory()->create();
    foreach ([AdminUser::factory()->create(), AdminUser::factory()->superAdmin()->create()] as $admin) {
        $token = $admin->createToken('t', ['admin'])->plainTextToken;
        $this->withToken($token)->getJson('/v1/admin/trips/'.$trip->id)->assertOk();
    }
});

// --- not found -------------------------------------------------------------

it('returns a 404 not_found envelope for a missing id', function () {
    $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/999999')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

// --- shape + PII + driver/vehicle ------------------------------------------

it('returns a stable trip detail shape with driver, vehicle and a rider seat-request sample', function () {
    $driver = User::factory()->driver()->create([
        'email' => 'driver@example.com', 'phone' => '+963900111000',
    ]);
    Vehicle::factory()->withPhoto()->for($driver)->create(['plate_number' => '737373']);
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $rider = User::factory()->create([
        'first_name' => 'Lina', 'last_name' => 'Haddad', 'phone' => '+963900222111',
    ]);
    SeatRequest::factory()->accepted()->create([
        'trip_id' => $trip->id, 'user_id' => $rider->id, 'seats_count' => 2,
    ]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    $res->assertJsonStructure([
        'data' => [
            'id', 'status', 'origin_city', 'origin_area', 'destination_city', 'destination_area',
            'departure_at', 'created_at', 'updated_at', 'price', 'currency', 'is_women_only',
            'notes', 'features',
            'seats' => ['available', 'accepted', 'total'],
            'lifecycle' => ['departure_at', 'expired_at', 'auto_completed_at'],
            'driver' => ['id', 'full_name', 'phone', 'email', 'account_type', 'profile_photo_url'],
            'vehicle_summary' => [
                'id', 'make', 'model', 'color', 'plate_number', 'seat_count', 'year', 'archived', 'has_photo', 'photos',
            ],
            'seat_requests' => [['id', 'rider' => ['id', 'full_name', 'phone'], 'seats_count', 'status', 'was_accepted_at', 'created_at']],
            'seat_requests_total', 'seat_requests_truncated',
            'seat_request_status_breakdown' => ['pending', 'accepted', 'rejected', 'cancelled'],
            'accepted_seats_total',
            'chat' => ['has_messages', 'message_count'],
        ],
    ]);

    // Intentional T&S PII: driver email/phone + vehicle plate + rider phone.
    expect($res->json('data.driver.email'))->toBe('driver@example.com')
        ->and($res->json('data.driver.phone'))->toBe('+963900111000')
        ->and($res->json('data.vehicle_summary.plate_number'))->toBe('737373')
        ->and($res->json('data.seat_requests.0.rider.full_name'))->toBe('Lina Haddad')
        ->and($res->json('data.seat_requests.0.rider.phone'))->toBe('+963900222111');
});

it('returns a null vehicle_summary when the driver has no current vehicle', function () {
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)
        ->assertOk()->assertJsonPath('data.vehicle_summary', null);
});

// --- seat-request breakdown + seat maths -----------------------------------

it('returns an authoritative status breakdown, accepted-seat total and derived seats.total', function () {
    $trip = Trip::factory()->create(['available_seats' => 1]);

    SeatRequest::factory()->count(2)->create(['trip_id' => $trip->id, 'status' => SeatRequest::STATUS_PENDING]);
    SeatRequest::factory()->count(3)->accepted()->create(['trip_id' => $trip->id, 'seats_count' => 2]);
    SeatRequest::factory()->create(['trip_id' => $trip->id, 'status' => SeatRequest::STATUS_REJECTED]);
    SeatRequest::factory()->create(['trip_id' => $trip->id, 'status' => SeatRequest::STATUS_CANCELLED]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();
    $breakdown = $res->json('data.seat_request_status_breakdown');

    expect($breakdown)->toHaveKeys(['pending', 'accepted', 'rejected', 'cancelled'])
        ->and($breakdown['pending'])->toBe(2)
        ->and($breakdown['accepted'])->toBe(3)
        ->and($breakdown['rejected'])->toBe(1)
        ->and($breakdown['cancelled'])->toBe(1)
        ->and($res->json('data.seat_requests_total'))->toBe(7)
        ->and($res->json('data.accepted_seats_total'))->toBe(6)
        // available (1) + accepted seats (6) = 7
        ->and($res->json('data.seats.available'))->toBe(1)
        ->and($res->json('data.seats.accepted'))->toBe(6)
        ->and($res->json('data.seats.total'))->toBe(7);
});

it('returns all breakdown keys at 0 and an empty sample for a trip with no seat requests', function () {
    $trip = Trip::factory()->create();

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    expect($res->json('data.seat_request_status_breakdown'))
        ->toBe(['pending' => 0, 'accepted' => 0, 'rejected' => 0, 'cancelled' => 0])
        ->and($res->json('data.seat_requests'))->toHaveCount(0)
        ->and($res->json('data.seat_requests_total'))->toBe(0)
        ->and($res->json('data.seat_requests_truncated'))->toBeFalse()
        ->and($res->json('data.accepted_seats_total'))->toBe(0);
});

// --- bounded sample (cap 50) -----------------------------------------------

it('caps the seat_requests sample at 50 and flags truncation while totals stay authoritative', function () {
    $trip = Trip::factory()->create();
    SeatRequest::factory()->count(51)->create(['trip_id' => $trip->id]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    expect($res->json('data.seat_requests'))->toHaveCount(50)
        ->and($res->json('data.seat_requests_total'))->toBe(51)
        ->and($res->json('data.seat_requests_truncated'))->toBeTrue();
});

it('does not flag truncation when the sample fits under the cap', function () {
    $trip = Trip::factory()->create();
    SeatRequest::factory()->count(3)->create(['trip_id' => $trip->id]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    expect($res->json('data.seat_requests'))->toHaveCount(3)
        ->and($res->json('data.seat_requests_total'))->toBe(3)
        ->and($res->json('data.seat_requests_truncated'))->toBeFalse();
});

// --- lifecycle timestamps --------------------------------------------------

it('exposes only existing lifecycle timestamps and surfaces expired_at / auto_completed_at when set', function () {
    $expiredAt = now()->subDay();
    $autoCompletedAt = now()->subHours(2);
    $trip = Trip::factory()->create([
        'status' => Trip::STATUS_EXPIRED,
        'expired_at' => $expiredAt,
        'auto_completed_at' => $autoCompletedAt,
    ]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();
    $lifecycle = $res->json('data.lifecycle');

    expect($lifecycle)->toHaveKeys(['departure_at', 'expired_at', 'auto_completed_at'])
        // No invented timestamps.
        ->and($lifecycle)->not->toHaveKey('started_at')
        ->and($lifecycle)->not->toHaveKey('completed_at')
        ->and($lifecycle['expired_at'])->not->toBeNull()
        ->and($lifecycle['auto_completed_at'])->not->toBeNull();
});

it('returns null expired_at / auto_completed_at for an ordinary trip', function () {
    $trip = Trip::factory()->create(['status' => Trip::STATUS_PUBLISHED]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    expect($res->json('data.lifecycle.expired_at'))->toBeNull()
        ->and($res->json('data.lifecycle.auto_completed_at'))->toBeNull();
});

// --- chat existence/count (NO bodies) --------------------------------------

it('returns chat existence + count across the trip seat requests without any message body', function () {
    $trip = Trip::factory()->create();
    $sr1 = SeatRequest::factory()->accepted()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id]);
    $sr2 = SeatRequest::factory()->accepted()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id]);

    Message::factory()->count(2)->create(['seat_request_id' => $sr1->id, 'body' => 'SECRET-CHAT-BODY']);
    Message::factory()->create(['seat_request_id' => $sr2->id, 'body' => 'SECRET-CHAT-BODY']);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    expect($res->json('data.chat.has_messages'))->toBeTrue()
        ->and($res->json('data.chat.message_count'))->toBe(3)
        ->and($res->json('data.chat'))->not->toHaveKey('body')
        ->and($res->json('data.chat'))->not->toHaveKey('messages');

    // Defence in depth: no message body text anywhere in the payload.
    expect(json_encode($res->json()))->not->toContain('SECRET-CHAT-BODY');
});

it('reports has_messages=false and count=0 for a trip with no chat', function () {
    $trip = Trip::factory()->create();
    SeatRequest::factory()->create(['trip_id' => $trip->id]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();

    expect($res->json('data.chat.has_messages'))->toBeFalse()
        ->and($res->json('data.chat.message_count'))->toBe(0);
});

// --- sensitive-field absence -----------------------------------------------

it('never exposes sensitive fields, moderation surfaces or rating comments', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);
    SeatRequest::factory()->accepted()->create(['trip_id' => $trip->id, 'user_id' => User::factory()->create()->id]);

    $res = $this->withToken(adminTripsDetailToken())->getJson('/v1/admin/trips/'.$trip->id)->assertOk();
    $data = $res->json('data');

    foreach (['password', 'remember_token', 'google_id', 'auth_provider', 'reports', 'notes_internal',
        'moderation_notes', 'audit_logs', 'ratings', 'recent_ratings'] as $forbidden) {
        expect($data)->not->toHaveKey($forbidden);
    }
    expect($data['driver'])->not->toHaveKey('password')
        ->and($data['driver'])->not->toHaveKey('remember_token')
        ->and($data['driver'])->not->toHaveKey('google_id');

    // No OTP / device-token / chat-body / rating-comment leakage anywhere.
    $blob = json_encode($res->json());
    foreach (['otp', 'remember_token', 'fcm_token', 'device_token'] as $needle) {
        expect($blob)->not->toContain($needle);
    }
});

// --- regression: mobile resources unchanged --------------------------------

it('does not change the mobile /v1/auth/me resource shape', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $res = $this->withToken($token)->getJson('/v1/auth/me')->assertOk();
    $res->assertJsonPath('data.id', $user->id);
    expect($res->json('data'))->not->toHaveKey('seat_requests')->not->toHaveKey('chat');
});

it('does not change the public mobile /v1/trips browse shape', function () {
    Trip::factory()->create(['status' => Trip::STATUS_PUBLISHED, 'departure_at' => now()->addDays(3), 'available_seats' => 3]);

    $res = $this->getJson('/v1/trips')->assertOk();

    expect($res->json('data'))->not->toHaveCount(0);
    // The mobile browse row must NOT carry the admin-only investigation fields.
    expect($res->json('data.0'))->not->toHaveKey('seat_requests')
        ->and($res->json('data.0'))->not->toHaveKey('chat')
        ->and($res->json('data.0'))->not->toHaveKey('accepted_seats_total');
});
