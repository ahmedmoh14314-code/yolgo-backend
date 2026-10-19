<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

// Reset any frozen clock so it never leaks between tests.
afterEach(function () {
    Carbon::setTestNow();
});

function publishedTrip2(array $overrides = []): Trip
{
    $driver = User::factory()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($driver)->create();

    return Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));
}

// ──────────────────────────────────────────────────
// Create request
// ──────────────────────────────────────────────────

it('creates a seat request on a published trip', function () {
    $trip = publishedTrip2();
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->withHeader('Idempotency-Key', 'sr-1')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertCreated();
    $response->assertJsonPath('data.status', 'pending');
    $response->assertJsonPath('data.trip_id', $trip->id);
    $response->assertJsonPath('data.user_id', $rider->id);
    expect(SeatRequest::count())->toBe(1);
});

it('returns 401 when unauthenticated', function () {
    $trip = publishedTrip2();

    $this->postJson('/v1/seat-requests', ['trip_id' => $trip->id], ['Idempotency-Key' => 'sr-anon'])
        ->assertStatus(401);
});

it('returns 422 when trip_id is missing', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->withHeader('Idempotency-Key', 'sr-val1')
        ->postJson('/v1/seat-requests', [])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});

it('returns 422 when trip_id does not exist', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->withHeader('Idempotency-Key', 'sr-val2')
        ->postJson('/v1/seat-requests', ['trip_id' => 999999])
        ->assertStatus(422);
});

// ──────────────────────────────────────────────────
// Duplicate prevention
// ──────────────────────────────────────────────────

it('rejects a duplicate request (same user + same trip)', function () {
    $trip = publishedTrip2();
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $this->withHeader('Idempotency-Key', 'sr-dup1')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();

    $response = $this->withHeader('Idempotency-Key', 'sr-dup2')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'state_conflict');
});

// ──────────────────────────────────────────────────
// Re-apply after a terminal request (active-only blocks)
// ──────────────────────────────────────────────────

it('rider can request again after cancelling their own pending request', function () {
    $trip = publishedTrip2();
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    // Create a pending request.
    $first = $this->withHeader('Idempotency-Key', 'sr-reapply-1')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();
    $firstId = $first->json('data.id');

    // Cancel it before the driver acts.
    $this->withHeader('Idempotency-Key', 'sr-reapply-cancel')
        ->postJson("/v1/seat-requests/{$firstId}/cancel")
        ->assertOk();

    // Request the same trip again → must succeed (no permanent block).
    $second = $this->withHeader('Idempotency-Key', 'sr-reapply-2')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $second->assertCreated();
    $second->assertJsonPath('data.status', 'pending');
    expect($second->json('data.id'))->not->toBe($firstId);

    // Exactly one ACTIVE request, two rows total (one cancelled + one pending).
    $base = SeatRequest::where('user_id', $rider->id)->where('trip_id', $trip->id);
    expect((clone $base)->whereIn('status', ['pending', 'accepted'])->count())->toBe(1);
    expect((clone $base)->count())->toBe(2);
});

it('rider can request again after the driver rejects their request', function () {
    $trip = publishedTrip2();
    $rider = User::factory()->create();

    Sanctum::actingAs($rider);
    $req = $this->withHeader('Idempotency-Key', 'sr-rej-reapply-1')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();
    $reqId = $req->json('data.id');

    // Driver rejects it.
    Sanctum::actingAs($trip->driver);
    $this->postJson("/v1/seat-requests/{$reqId}/reject")->assertOk();

    // Rider requests again → allowed (rejected is terminal, frees the slot).
    Sanctum::actingAs($rider);
    $this->withHeader('Idempotency-Key', 'sr-rej-reapply-2')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');
});

it('rider cannot create a duplicate request once accepted', function () {
    $trip = publishedTrip2();
    $rider = User::factory()->create();

    Sanctum::actingAs($rider);
    $req = $this->withHeader('Idempotency-Key', 'sr-acc-dup-1')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();
    $reqId = $req->json('data.id');

    // Driver accepts.
    Sanctum::actingAs($trip->driver);
    $this->postJson("/v1/seat-requests/{$reqId}/accept")->assertOk();

    // Rider tries to request the same trip again → blocked (active request).
    Sanctum::actingAs($rider);
    $this->withHeader('Idempotency-Key', 'sr-acc-dup-2')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
});

// ──────────────────────────────────────────────────
// Authorization
// ──────────────────────────────────────────────────

it('forbids the driver from requesting a seat on their own trip', function () {
    $trip = publishedTrip2();
    Sanctum::actingAs($trip->driver);

    $response = $this->withHeader('Idempotency-Key', 'sr-own')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertStatus(403);
    $response->assertJsonPath('error.code', 'forbidden');
});

it('rejects a request on a non-published trip', function () {
    $trip = publishedTrip2(['status' => Trip::STATUS_CANCELLED]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->withHeader('Idempotency-Key', 'sr-cancel')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'state_conflict');
});

it('rejects a request on a full trip', function () {
    $trip = publishedTrip2(['available_seats' => 0, 'status' => Trip::STATUS_FULL]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->withHeader('Idempotency-Key', 'sr-full')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'state_conflict');
});

// ──────────────────────────────────────────────────
// Accept
// ──────────────────────────────────────────────────

it('driver accepts a pending request — seats decremented', function () {
    $trip = publishedTrip2(['available_seats' => 3]);
    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $sr = SeatRequest::first();
    $response = $this->postJson("/v1/seat-requests/{$sr->id}/accept");

    $response->assertOk();
    $response->assertJsonPath('data.status', 'accepted');
    expect($trip->fresh()->available_seats)->toBe(2);
});

it('trip becomes full when last seat is accepted', function () {
    $trip = publishedTrip2(['available_seats' => 1]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")
        ->assertOk();

    expect($trip->fresh()->available_seats)->toBe(0);
    expect($trip->fresh()->status)->toBe(Trip::STATUS_FULL);
});

it('accept is idempotent — already accepted returns success', function () {
    $trip = publishedTrip2(['available_seats' => 3]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($trip->driver);

    $response = $this->postJson("/v1/seat-requests/{$sr->id}/accept");

    $response->assertOk();
    $response->assertJsonPath('data.status', 'accepted');
    // Seats must NOT be decremented again.
    expect($trip->fresh()->available_seats)->toBe(3);
});

it('cannot accept a rejected request', function () {
    $trip = publishedTrip2();
    $sr = SeatRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_REJECTED,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
});

it('cannot accept when trip has 0 seats', function () {
    $trip = publishedTrip2(['available_seats' => 0, 'status' => Trip::STATUS_FULL]);
    $sr = SeatRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
});

it('only the trip driver can accept', function () {
    $trip = publishedTrip2();
    $sr = SeatRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    $stranger = User::factory()->create();
    Sanctum::actingAs($stranger);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('returns 404 for non-existent request on accept', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/seat-requests/999999/accept')
        ->assertStatus(404);
});

// ──────────────────────────────────────────────────
// Reject
// ──────────────────────────────────────────────────

it('driver rejects a pending request', function () {
    $trip = publishedTrip2();
    $sr = SeatRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $response = $this->postJson("/v1/seat-requests/{$sr->id}/reject");

    $response->assertOk();
    $response->assertJsonPath('data.status', 'rejected');
});

it('cannot reject a non-pending request', function () {
    $trip = publishedTrip2();
    $sr = SeatRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/reject")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
});

it('only the trip driver can reject', function () {
    $trip = publishedTrip2();
    $sr = SeatRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/seat-requests/{$sr->id}/reject")
        ->assertStatus(403);
});

// ──────────────────────────────────────────────────
// Concurrency safety
// ──────────────────────────────────────────────────

it('only one accept succeeds when two race for the last seat', function () {
    $trip = publishedTrip2(['available_seats' => 1]);

    $rider1 = User::factory()->create();
    $rider2 = User::factory()->create();

    $sr1 = SeatRequest::factory()->create([
        'user_id' => $rider1->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    $sr2 = SeatRequest::factory()->create([
        'user_id' => $rider2->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    Sanctum::actingAs($trip->driver);

    // First accept should succeed.
    $this->postJson("/v1/seat-requests/{$sr1->id}/accept")
        ->assertOk();

    // Second accept should fail — no seats left.
    $this->postJson("/v1/seat-requests/{$sr2->id}/accept")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    // Trip is full, only one seat was consumed.
    expect($trip->fresh()->available_seats)->toBe(0);
    expect($trip->fresh()->status)->toBe(Trip::STATUS_FULL);
    expect(SeatRequest::where('status', SeatRequest::STATUS_ACCEPTED)->count())->toBe(1);
});

// ──────────────────────────────────────────────────
// Stale (past-departure) trips are not requestable
// ──────────────────────────────────────────────────

it('rejects a seat request on a past published trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    // Still status=published (scheduler hasn't expired it), but departed.
    $trip = publishedTrip2(['departure_at' => Carbon::now()->subHour()]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->withHeader('Idempotency-Key', 'sr-past-pub')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'state_conflict');
    expect(SeatRequest::count())->toBe(0);
});

it('rejects a seat request on a past full trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $trip = publishedTrip2([
        'status' => Trip::STATUS_FULL,
        'available_seats' => 0,
        'departure_at' => Carbon::now()->subHour(),
    ]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->withHeader('Idempotency-Key', 'sr-past-full')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id]);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'state_conflict');
    expect(SeatRequest::count())->toBe(0);
});

it('still allows a seat request on a future published trip', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $trip = publishedTrip2(['departure_at' => Carbon::now()->addDay()]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $this->withHeader('Idempotency-Key', 'sr-future-pub')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');
});

it('boundary: seat request allowed one minute before departure, rejected one minute after', function () {
    Carbon::setTestNow('2026-05-15 12:00:00');
    $future = publishedTrip2(['departure_at' => Carbon::now()->addMinute()]);
    $past = publishedTrip2(['departure_at' => Carbon::now()->subMinute()]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $this->withHeader('Idempotency-Key', 'sr-bnd-future')
        ->postJson('/v1/seat-requests', ['trip_id' => $future->id])
        ->assertCreated();

    $this->withHeader('Idempotency-Key', 'sr-bnd-past')
        ->postJson('/v1/seat-requests', ['trip_id' => $past->id])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
});

// ──────────────────────────────────────────────────
// Self-dealing: cannot book while you own an active driver trip
// ──────────────────────────────────────────────────

it('forbids booking a seat while you own an active published trip', function () {
    $target = publishedTrip2(); // someone else's trip
    $me = User::factory()->create();
    Trip::factory()->create([
        'driver_id' => $me->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ]);
    Sanctum::actingAs($me);

    $response = $this->withHeader('Idempotency-Key', 'sr-active-pub')
        ->postJson('/v1/seat-requests', ['trip_id' => $target->id]);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'cannot_book_with_active_trip');
    expect(SeatRequest::count())->toBe(0);
});

it('forbids booking a seat while you own a full trip', function () {
    $target = publishedTrip2();
    $me = User::factory()->create();
    Trip::factory()->create([
        'driver_id' => $me->id,
        'status' => Trip::STATUS_FULL,
        'available_seats' => 0,
    ]);
    Sanctum::actingAs($me);

    $this->withHeader('Idempotency-Key', 'sr-active-full')
        ->postJson('/v1/seat-requests', ['trip_id' => $target->id])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'cannot_book_with_active_trip');
});

it('forbids booking a seat while you own an in_progress trip', function () {
    $target = publishedTrip2();
    $me = User::factory()->create();
    Trip::factory()->create([
        'driver_id' => $me->id,
        'status' => Trip::STATUS_IN_PROGRESS,
    ]);
    Sanctum::actingAs($me);

    $this->withHeader('Idempotency-Key', 'sr-active-prog')
        ->postJson('/v1/seat-requests', ['trip_id' => $target->id])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'cannot_book_with_active_trip');
});

it('allows booking when your owned trips are all terminal (completed/cancelled/expired)', function () {
    $target = publishedTrip2();
    $me = User::factory()->create();
    Trip::factory()->create(['driver_id' => $me->id, 'status' => Trip::STATUS_COMPLETED]);
    Trip::factory()->create(['driver_id' => $me->id, 'status' => Trip::STATUS_CANCELLED]);
    Trip::factory()->create(['driver_id' => $me->id, 'status' => Trip::STATUS_EXPIRED]);
    Sanctum::actingAs($me);

    $this->withHeader('Idempotency-Key', 'sr-terminal-ok')
        ->postJson('/v1/seat-requests', ['trip_id' => $target->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');
});

// ──────────────────────────────────────────────────
// Self-dealing: cannot accept/reject your own seat request (defensive)
// ──────────────────────────────────────────────────

it('forbids a driver from accepting their own (forged) seat request', function () {
    $trip = publishedTrip2();
    // Forge a self-booking that the create-guard would normally prevent.
    $sr = SeatRequest::factory()->create([
        'user_id' => $trip->driver->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/accept")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('forbids a driver from rejecting their own (forged) seat request', function () {
    $trip = publishedTrip2();
    $sr = SeatRequest::factory()->create([
        'user_id' => $trip->driver->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($trip->driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/reject")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});
