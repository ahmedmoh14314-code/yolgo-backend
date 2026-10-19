<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

/**
 * @return array{User, User, SeatRequest}
 */
function makeAcceptedBooking(): array
{
    $driver = User::factory()->create();
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $rider = User::factory()->create();
    // `->accepted()` stamps `was_accepted_at` (exactly like the real
    // SeatRequestService::accept does). The chat read/write gates key
    // off `was_accepted_at`, not `status`, so this is required for the
    // booking to be chat-reachable.
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    return [$driver, $rider, $sr];
}

// ──────────────────────────────────────────────────
// POST /v1/seat-requests/{id}/read
// ──────────────────────────────────────────────────

it('rider can mark a chat as read', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/read")
        ->assertNoContent();

    expect($sr->fresh()->rider_last_read_at)->not->toBeNull();
    expect($sr->fresh()->driver_last_read_at)->toBeNull();
});

it('driver can mark a chat as read', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    Sanctum::actingAs($driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/read")
        ->assertNoContent();

    expect($sr->fresh()->driver_last_read_at)->not->toBeNull();
    expect($sr->fresh()->rider_last_read_at)->toBeNull();
});

it('non-participant cannot mark read — returns 403', function () {
    [, , $sr] = makeAcceptedBooking();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/seat-requests/{$sr->id}/read")
        ->assertStatus(403);
});

it('cannot mark read on a non-accepted booking — returns 403', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    // Genuinely never-accepted: clear `was_accepted_at` too (the read
    // gate keys off it, not `status`).
    $sr->forceFill(['status' => SeatRequest::STATUS_PENDING, 'was_accepted_at' => null])->save();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/read")
        ->assertStatus(403);
});

it('mark-read is idempotent — second call does not error', function () {
    [, $rider, $sr] = makeAcceptedBooking();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/read")->assertNoContent();
    $this->postJson("/v1/seat-requests/{$sr->id}/read")->assertNoContent();

    expect($sr->fresh()->rider_last_read_at)->not->toBeNull();
});

it('unauthenticated request returns 401', function () {
    [, , $sr] = makeAcceptedBooking();

    $this->postJson("/v1/seat-requests/{$sr->id}/read")
        ->assertStatus(401);
});

// ──────────────────────────────────────────────────
// GET /v1/me/chats/unread-summary
// ──────────────────────────────────────────────────

it('returns 0 when caller has no chats', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/v1/me/chats/unread-summary')
        ->assertOk()
        ->assertJsonPath('data.total', 0);
});

it('counts messages from the counterpart as unread when never opened', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'سلام',
    ]);
    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'وين أنت؟',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertOk()
        ->assertJsonPath('data.total', 2);
});

it('does not count messages sent by the caller themselves', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $rider->id,
        'body' => 'مرحبا',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertOk()
        ->assertJsonPath('data.total', 0);
});

it('drops to 0 after marking read', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'مرحبا',
    ]);

    Sanctum::actingAs($rider);

    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);

    $this->postJson("/v1/seat-requests/{$sr->id}/read")->assertNoContent();

    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 0);
});

it('counts only messages newer than last_read_at', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();

    // Older message — created before the mark-read.
    $old = Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'old',
    ]);
    $old->forceFill(['created_at' => Carbon::now()->subHour()])->save();

    // Mark read at "now-30min" — leaves the older message read, the
    // newer one (written after) unread.
    $sr->forceFill(['rider_last_read_at' => Carbon::now()->subMinutes(30)])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'new',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);
});

it('counts only driver-side unread messages while the driver role is active', function () {
    // User who is BOTH a driver on one trip AND a rider on another's trip.
    $self = User::factory()->driver()->create();
    Vehicle::factory()->for($self)->create();

    // As driver: someone else's accepted ride on self's trip.
    $myTrip = Trip::factory()->create([
        'driver_id' => $self->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $someRider = User::factory()->create();
    $srAsDriver = SeatRequest::factory()->accepted()->create([
        'user_id' => $someRider->id,
        'trip_id' => $myTrip->id,
    ]);
    Message::create([
        'seat_request_id' => $srAsDriver->id,
        'sender_id' => $someRider->id,
        'body' => 'rider→me',
    ]);

    // As rider: self requested a seat on another driver's trip.
    $otherDriver = User::factory()->create();
    Vehicle::factory()->for($otherDriver)->create();
    $otherTrip = Trip::factory()->create([
        'driver_id' => $otherDriver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $srAsRider = SeatRequest::factory()->accepted()->create([
        'user_id' => $self->id,
        'trip_id' => $otherTrip->id,
    ]);
    Message::create([
        'seat_request_id' => $srAsRider->id,
        'sender_id' => $otherDriver->id,
        'body' => 'driver→me',
    ]);
    Message::create([
        'seat_request_id' => $srAsRider->id,
        'sender_id' => $otherDriver->id,
        'body' => 'driver→me again',
    ]);

    Sanctum::actingAs($self);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);
});

it('counts only rider-side unread messages while the rider role is active', function () {
    $self = User::factory()->create(['account_type' => 'rider']);
    Vehicle::factory()->for($self)->create();

    $myTrip = Trip::factory()->create([
        'driver_id' => $self->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $someRider = User::factory()->create();
    $srAsDriver = SeatRequest::factory()->accepted()->create([
        'user_id' => $someRider->id,
        'trip_id' => $myTrip->id,
    ]);
    Message::create([
        'seat_request_id' => $srAsDriver->id,
        'sender_id' => $someRider->id,
        'body' => 'rider→me',
    ]);

    $otherDriver = User::factory()->create();
    Vehicle::factory()->for($otherDriver)->create();
    $otherTrip = Trip::factory()->create([
        'driver_id' => $otherDriver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $srAsRider = SeatRequest::factory()->accepted()->create([
        'user_id' => $self->id,
        'trip_id' => $otherTrip->id,
    ]);
    Message::factory()->count(2)->create([
        'seat_request_id' => $srAsRider->id,
        'sender_id' => $otherDriver->id,
    ]);

    Sanctum::actingAs($self);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 2);
});

// ──────────────────────────────────────────────────
// SeatRequestResource exposes unread_count + last_message
// ──────────────────────────────────────────────────

// Lifelong-READ policy is unchanged: once a booking was ever accepted
// the chat stays readable forever. What changed (owner decision) is the
// COUNTER: a terminal trip (completed/cancelled/expired) stops feeding
// the badge. `*_last_read_at` is only written when the thread is opened,
// so a never-opened old thread otherwise carries a badge its owner can
// never clear — the "starts at 4 and never goes away" report.
// Departure date is deliberately NOT part of the rule; only status is.
foreach ([
    'completed' => Trip::STATUS_COMPLETED,
    'cancelled' => Trip::STATUS_CANCELLED,
    'expired' => Trip::STATUS_EXPIRED,
] as $label => $terminalStatus) {
    it("stops counting unread once the trip is {$label}", function () use ($terminalStatus) {
        [$driver, $rider, $sr] = makeAcceptedBooking();
        $sr->trip->forceFill(['status' => $terminalStatus])->save();

        Message::create([
            'seat_request_id' => $sr->id,
            'sender_id' => $driver->id,
            'body' => 'بعد الرحلة',
        ]);

        Sanctum::actingAs($rider);
        $this->getJson('/v1/me/chats/unread-summary')
            ->assertJsonPath('data.total', 0);
    });
}

it('still counts unread while the trip is in progress', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    $sr->trip->forceFill(['status' => Trip::STATUS_IN_PROGRESS])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'وصلنا؟',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);
});

it('stops counting unread for the driver once the trip is completed', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    $driver->forceFill(['account_type' => 'driver'])->save();
    $sr->trip->forceFill(['status' => Trip::STATUS_COMPLETED])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $rider->id,
        'body' => 'شكرًا',
    ]);

    Sanctum::actingAs($driver);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 0);
});

it('keeps the messages of a terminal trip readable — only the counter stops', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    $sr->trip->forceFill(['status' => Trip::STATUS_COMPLETED])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'بعد الرحلة',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson("/v1/seat-requests/{$sr->id}/messages")
        ->assertOk()
        ->assertJsonPath('data.0.body', 'بعد الرحلة');
});

it('does not report a per-thread unread_count for a terminal trip', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    $sr->trip->forceFill(['status' => Trip::STATUS_COMPLETED])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'بعد الرحلة',
    ]);

    Sanctum::actingAs($rider);
    $rows = $this->getJson('/v1/seat-requests')->assertOk()->json('data');

    // The list row and the badge must never disagree: both are 0 here.
    expect($rows[0]['unread_count'])->toBe(0);
});

it('still counts unread on a trip whose departure was a previous day', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    $sr->trip->forceFill([
        'departure_at' => Carbon::now()->subDay(),
    ])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'رسالة من البارحة',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);
});

it('keeps chats active for trips departing today even if departure already passed', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    // Set departure to early this morning (still "today"), past the
    // current time but before midnight tonight.
    $earlyToday = Carbon::now()->startOfDay()->addHours(2);
    if ($earlyToday->isFuture()) {
        $earlyToday = Carbon::now()->subMinutes(30);
    }
    $sr->trip->forceFill(['departure_at' => $earlyToday])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'صباحاً',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);
});

it('still counts chats on trips currently in progress regardless of departure_at', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();
    $sr->trip->forceFill([
        'status' => Trip::STATUS_IN_PROGRESS,
        'departure_at' => Carbon::now()->subHours(3),
    ])->save();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'بنشتغل',
    ]);

    Sanctum::actingAs($rider);
    $this->getJson('/v1/me/chats/unread-summary')
        ->assertJsonPath('data.total', 1);
});

it('exposes unread_count and last_message in /trips/{id}/seat-requests for the driver', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $rider->id,
        'body' => 'متى الانطلاق؟',
    ]);

    Sanctum::actingAs($driver);
    $response = $this->getJson("/v1/trips/{$sr->trip_id}/seat-requests")->assertOk();

    $first = $response->json('data.0');
    expect($first['unread_count'])->toBe(1);
    expect($first['last_message']['body'])->toBe('متى الانطلاق؟');
    expect($first['last_message']['sender_id'])->toBe($rider->id);
});

it('exposes unread_count and last_message in /seat-requests for the rider', function () {
    [$driver, $rider, $sr] = makeAcceptedBooking();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'تم القبول',
    ]);

    Sanctum::actingAs($rider);
    $response = $this->getJson('/v1/seat-requests')->assertOk();

    $first = $response->json('data.0');
    expect($first['unread_count'])->toBe(1);
    expect($first['last_message']['body'])->toBe('تم القبول');
    expect($first['last_message']['sender_id'])->toBe($driver->id);
});
