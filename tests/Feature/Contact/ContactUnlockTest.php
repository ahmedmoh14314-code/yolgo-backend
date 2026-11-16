<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Laravel\Sanctum\Sanctum;

function acceptedBooking(): array
{
    $driver = User::factory()->create([
        'profile_photo_path' => 'photos/driver.jpg',
        'phone' => '+905311111111',
    ]);
    Vehicle::factory()->for($driver)->create();

    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);

    $rider = User::factory()->create(['phone' => '+905322222222']);

    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);

    return [$driver, $rider, $sr, $trip];
}

// ──────────────────────────────────────────────────
// Contact unlock — happy paths
// ──────────────────────────────────────────────────

it('rider gets driver phone after acceptance', function () {
    [$driver, $rider, $sr] = acceptedBooking();
    Sanctum::actingAs($rider);

    $response = $this->getJson("/v1/seat-requests/{$sr->id}/contact");

    $response->assertOk();
    $response->assertJsonPath('data.phone', '+905311111111');
    $response->assertJsonPath('data.first_name', $driver->first_name);
});

it('driver gets rider phone after acceptance', function () {
    [$driver, $rider, $sr] = acceptedBooking();
    Sanctum::actingAs($driver);

    $response = $this->getJson("/v1/seat-requests/{$sr->id}/contact");

    $response->assertOk();
    $response->assertJsonPath('data.phone', '+905322222222');
    $response->assertJsonPath('data.first_name', $rider->first_name);
});

// ──────────────────────────────────────────────────
// Contact unlock — rejection paths (CRITICAL)
// ──────────────────────────────────────────────────

it('returns 403 when request is pending', function () {
    [$driver, $rider, $sr] = acceptedBooking();
    $sr->forceFill(['status' => SeatRequest::STATUS_PENDING])->save();
    Sanctum::actingAs($rider);

    $this->getJson("/v1/seat-requests/{$sr->id}/contact")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('returns 403 when request is rejected', function () {
    [$driver, $rider, $sr] = acceptedBooking();
    $sr->forceFill(['status' => SeatRequest::STATUS_REJECTED])->save();
    Sanctum::actingAs($rider);

    $this->getJson("/v1/seat-requests/{$sr->id}/contact")
        ->assertStatus(403);
});

it('returns 403 for a non-participant', function () {
    [, , $sr] = acceptedBooking();
    $stranger = User::factory()->create();
    Sanctum::actingAs($stranger);

    $this->getJson("/v1/seat-requests/{$sr->id}/contact")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('returns 401 when unauthenticated', function () {
    [, , $sr] = acceptedBooking();

    $this->getJson("/v1/seat-requests/{$sr->id}/contact")
        ->assertStatus(401);
});

it('phone is NOT in SeatRequestResource even when accepted', function () {
    [$driver, $rider, $sr] = acceptedBooking();
    Sanctum::actingAs($driver);

    // Accept endpoint returns SeatRequestResource — verify no phone leak.
    $response = $this->postJson("/v1/seat-requests/{$sr->id}/accept");

    $response->assertOk();
    $body = $response->getContent();
    expect($body)->not->toContain('+905322222222');
    expect($body)->not->toContain('+905311111111');
});

it('phone is NOT in trip detail response', function () {
    [$driver, $rider, $sr, $trip] = acceptedBooking();

    $response = $this->getJson("/v1/trips/{$trip->id}");

    $response->assertOk();
    $body = $response->getContent();
    expect($body)->not->toContain('+905311111111');
});

it('forbids revealing your own contact (self-dealing, forged self-booking)', function () {
    $driver = User::factory()->create([
        'profile_photo_path' => 'photos/driver.jpg',
        'phone' => '+905311111111',
    ]);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    // Forge a booking where the driver is also the rider — impossible via
    // the API, but the guard must hold against corrupt data.
    $sr = SeatRequest::factory()->create([
        'user_id' => $driver->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($driver);

    $this->getJson("/v1/seat-requests/{$sr->id}/contact")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});
