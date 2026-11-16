<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Trust-transition audit logging  (audit: testing-3)
|--------------------------------------------------------------------------
|
| Every trust-sensitive state transition records a row in `audit_logs` via
| App\Services\Audit\AuditLogger, immediately after commit (the one exception
| is account-type switch, recorded inside its own transaction). The row is the
| only record of who did what.
|
| This file pins each lifecycle key as a table row: entity_type + action
| (decomposed from the stable `trust.transition.<entity>.<action>` key),
| entity_id, the actor (user_id), and the required metadata fields. Exactly one
| row per transition — no duplicates.
|
| (Graduated from the interim Log::spy() assertions when the audit_logs table
| landed in Phase 4.)
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
});

/**
 * Assert exactly one audit_logs row exists for the given transition, carrying
 * (at least) the given metadata fields.
 *
 * @param  array<string, mixed>  $expectedMetadata
 */
function assertAudited(string $entityType, string $action, int $entityId, ?int $actorId, array $expectedMetadata = []): void
{
    $rows = AuditLog::query()
        ->where('entity_type', $entityType)
        ->where('action', $action)
        ->where('entity_id', $entityId)
        ->where('user_id', $actorId)
        ->get();

    expect($rows)->toHaveCount(1, "expected exactly one audit_logs row for {$entityType}.{$action} (entity {$entityId}, actor ".var_export($actorId, true).')');

    $metadata = $rows->first()->metadata ?? [];

    foreach ($expectedMetadata as $field => $value) {
        expect($metadata[$field] ?? null)->toBe($value);
    }
}

function trustTrip(array $overrides = []): Trip
{
    $driver = User::factory()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($driver)->create();

    return Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));
}

// ──────────────────────────────────────────────────────────────────
// Seat-request lifecycle
// ──────────────────────────────────────────────────────────────────

it('records seat_request.created on a new request', function () {
    $trip = trustTrip();
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->withHeader('Idempotency-Key', 'tl-created')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();

    assertAudited('seat_request', 'created', (int) $response->json('data.id'), $rider->id, [
        'trip_id' => $trip->id,
    ]);
});

it('records seat_request.accepted on accept', function () {
    $trip = trustTrip(['available_seats' => 3]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")->assertOk();

    assertAudited('seat_request', 'accepted', $sr->id, $trip->driver->id, [
        'trip_id' => $trip->id,
    ]);
});

it('records seat_request.rejected on reject', function () {
    $trip = trustTrip();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/reject")->assertOk();

    assertAudited('seat_request', 'rejected', $sr->id, $trip->driver->id, [
        'trip_id' => $trip->id,
    ]);
});

it('records seat_request.cancelled (rider, accepted booking) with was_accepted=true', function () {
    $trip = trustTrip(['available_seats' => 2]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    assertAudited('seat_request', 'cancelled', $sr->id, $rider->id, [
        'trip_id' => $trip->id,
        'cancelled_by' => 'rider',
        'was_accepted' => true,
    ]);
});

it('records seat_request.cancelled (rider, pending request) with was_accepted=false', function () {
    $trip = trustTrip();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    assertAudited('seat_request', 'cancelled', $sr->id, $rider->id, [
        'trip_id' => $trip->id,
        'cancelled_by' => 'rider',
        'was_accepted' => false,
    ]);
});

// ──────────────────────────────────────────────────────────────────
// Trip lifecycle
// ──────────────────────────────────────────────────────────────────

it('records trip.published on publish', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($driver)->withPhoto()->create(['seat_count' => 4]);
    Sanctum::actingAs($driver);

    $response = $this->withHeader('Idempotency-Key', 'tl-published')
        ->postJson('/v1/trips', [
            'origin_city' => 'istanbul',
            'origin_area' => 'Kadıköy',
            'destination_city' => 'ankara',
            'destination_area' => 'Kızılay',
            'departure_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'available_seats' => 3,
            'price' => 500,
            'notes' => 'رحلة',
        ])
        ->assertStatus(201);

    assertAudited('trip', 'published', (int) $response->json('data.id'), $driver->id, [
        'available_seats' => 3,
    ]);
});

it('records trip.started on start', function () {
    $trip = trustTrip(['status' => Trip::STATUS_PUBLISHED]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/trips/{$trip->id}/start")->assertOk();

    assertAudited('trip', 'started', $trip->id, $trip->driver->id);
});

it('records trip.completed on complete', function () {
    $trip = trustTrip(['status' => Trip::STATUS_IN_PROGRESS]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")->assertOk();

    assertAudited('trip', 'completed', $trip->id, $trip->driver->id);
});

it('records trip.cancelled on cancel', function () {
    $trip = trustTrip(['status' => Trip::STATUS_PUBLISHED]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/trips/{$trip->id}/cancel")->assertOk();

    assertAudited('trip', 'cancelled', $trip->id, $trip->driver->id, [
        'accepted_riders_affected' => 0,
    ]);
});
