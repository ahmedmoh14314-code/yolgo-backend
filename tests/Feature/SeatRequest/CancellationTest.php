<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\BookingCancelled;
use App\Notifications\TripCancelled;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

function tripWithDriver3(array $tripOverrides = []): array
{
    $driver = User::factory()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $tripOverrides));

    return [$driver, $trip];
}

// ──────────────────────────────────────────────────
// Rider cancels pending request
// ──────────────────────────────────────────────────

it('rider cancels a pending request', function () {
    [, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($rider);

    $response = $this->postJson("/v1/seat-requests/{$sr->id}/cancel");

    $response->assertOk();
    $response->assertJsonPath('data.status', 'cancelled');
    expect($trip->fresh()->available_seats)->toBe(3); // no seat change
});

it('rider withdrawing a pending request notifies the driver only', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $rider = User::factory()->create(['phone' => '+963955555555']);
    $stranger = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    Notification::assertSentTo(
        $driver,
        BookingCancelled::class,
        function ($notification, $channels) use ($driver, $sr, $trip) {
            $data = $notification->toArray($driver);

            return in_array('database', $channels, true)
                && in_array('fcm', $channels, true)
                && $data['type'] === 'booking_cancelled'
                && $data['seat_request_id'] === $sr->id
                && $data['trip_id'] === $trip->id
                && $data['was_accepted'] === false
                && ! str_contains((string) json_encode($data), '+963');
        },
    );
    Notification::assertNotSentTo([$rider, $stranger], BookingCancelled::class);
});

it('pending withdrawal push body says the request was withdrawn, not a booking cancelled', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    Notification::assertSentTo(
        $driver,
        BookingCancelled::class,
        function ($notification) use ($driver) {
            $fcm = $notification->toFcm($driver);

            return $fcm['title'] === 'Booking request withdrawn'
                && $fcm['body'] === 'The rider withdrew their booking request before you accepted it.';
        },
    );
});

// ──────────────────────────────────────────────────
// Rider cancels accepted booking
// ──────────────────────────────────────────────────

it('rider cancels an accepted booking — seats restored', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $response = $this->postJson("/v1/seat-requests/{$sr->id}/cancel");

    $response->assertOk();
    $response->assertJsonPath('data.status', 'cancelled');
    expect($trip->fresh()->available_seats)->toBe(3);
});

it('rider cancel on a full trip reverts trip to published', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 0, 'status' => Trip::STATUS_FULL]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    expect($trip->fresh()->status)->toBe(Trip::STATUS_PUBLISHED);
    expect($trip->fresh()->available_seats)->toBe(1);
});

it('rider cancel notifies the driver', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel");

    Notification::assertSentTo($driver, BookingCancelled::class);
});

// ──────────────────────────────────────────────────
// Driver cancels a specific accepted booking
// ──────────────────────────────────────────────────

it('driver cancels an accepted booking — seats restored', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    expect($trip->fresh()->available_seats)->toBe(3);
    expect($sr->fresh()->status)->toBe(SeatRequest::STATUS_CANCELLED);
});

it('driver cancel notifies the rider', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel");

    Notification::assertSentTo($rider, BookingCancelled::class);
});

// ──────────────────────────────────────────────────
// Cannot cancel rejected/already-cancelled
// ──────────────────────────────────────────────────

it('cannot cancel a rejected request', function () {
    [, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_REJECTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');
});

it('non-participant cannot cancel', function () {
    [, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(403);
});

// ──────────────────────────────────────────────────
// Accepted cancellation is locked once the trip starts / ends
// (seats are NOT restored and the seat request is NOT mutated)
// ──────────────────────────────────────────────────

it('cannot cancel an accepted booking once the trip is in_progress — 409, no mutation', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2, 'status' => Trip::STATUS_IN_PROGRESS]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    // No seat restore, no status change, was_accepted_at intact.
    expect($trip->fresh()->available_seats)->toBe(2);
    expect($trip->fresh()->status)->toBe(Trip::STATUS_IN_PROGRESS);
    $fresh = $sr->fresh();
    expect($fresh->status)->toBe(SeatRequest::STATUS_ACCEPTED);
    expect($fresh->was_accepted_at)->not->toBeNull();
});

it('cannot cancel an accepted booking once the trip is completed — 409, no mutation', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2, 'status' => Trip::STATUS_COMPLETED]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->available_seats)->toBe(2);
    expect($sr->fresh()->status)->toBe(SeatRequest::STATUS_ACCEPTED);
});

it('cannot cancel an accepted booking once the trip is cancelled — 409, no mutation', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2, 'status' => Trip::STATUS_CANCELLED]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->available_seats)->toBe(2);
    expect($sr->fresh()->status)->toBe(SeatRequest::STATUS_ACCEPTED);
});

it('cannot cancel an accepted booking once the trip is expired — 409, no mutation', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2, 'status' => Trip::STATUS_EXPIRED]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($trip->fresh()->available_seats)->toBe(2);
    expect($sr->fresh()->status)->toBe(SeatRequest::STATUS_ACCEPTED);
});

// ──────────────────────────────────────────────────
// Double-cancel safety: seats restored at most once
// ──────────────────────────────────────────────────

it('restores seats exactly once on accepted cancellation', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    // Restored by exactly one seat (2 → 3), not more.
    expect($trip->fresh()->available_seats)->toBe(3);
    expect($sr->fresh()->status)->toBe(SeatRequest::STATUS_CANCELLED);
});

it('a second cancel after cancellation returns 409 and does not restore seats again', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    // First cancel succeeds and restores the seat once.
    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();
    expect($trip->fresh()->available_seats)->toBe(3);

    // Second cancel is rejected — the seat request is no longer accepted.
    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    // Seats are NOT restored a second time (still 3, not 4), and
    // was_accepted_at remains intact (lifelong chat).
    expect($trip->fresh()->available_seats)->toBe(3);
    $fresh = $sr->fresh();
    expect($fresh->status)->toBe(SeatRequest::STATUS_CANCELLED);
    expect($fresh->was_accepted_at)->not->toBeNull();
});

// ──────────────────────────────────────────────────
// Contact revoked after cancellation
// ──────────────────────────────────────────────────

it('contact is revoked after rider cancels accepted booking', function () {
    [$driver, $trip] = tripWithDriver3();
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);

    // Before cancel: contact works.
    Sanctum::actingAs($rider);
    $this->getJson("/v1/seat-requests/{$sr->id}/contact")->assertOk();

    // Cancel.
    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    // After cancel: contact revoked.
    $this->getJson("/v1/seat-requests/{$sr->id}/contact")
        ->assertStatus(403);
});

// ──────────────────────────────────────────────────
// Driver cancels entire trip
// ──────────────────────────────────────────────────

it('driver cancels entire trip — all requests cancelled', function () {
    [$driver, $trip] = tripWithDriver3(['available_seats' => 1]);
    $rider1 = User::factory()->create();
    $rider2 = User::factory()->create();

    SeatRequest::factory()->create([
        'user_id' => $rider1->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    SeatRequest::factory()->create([
        'user_id' => $rider2->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    Sanctum::actingAs($driver);

    $response = $this->postJson("/v1/trips/{$trip->id}/cancel");

    $response->assertOk();
    $response->assertJsonPath('data.status', 'cancelled');

    expect(SeatRequest::where('trip_id', $trip->id)
        ->where('status', SeatRequest::STATUS_CANCELLED)->count())->toBe(2);
});

it('driver cancel trip notifies all accepted riders', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $rider1 = User::factory()->create();
    $rider2 = User::factory()->create();

    SeatRequest::factory()->create([
        'user_id' => $rider1->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    SeatRequest::factory()->create([
        'user_id' => $rider2->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);

    Sanctum::actingAs($driver);
    $this->postJson("/v1/trips/{$trip->id}/cancel");

    Notification::assertSentTo($rider1, TripCancelled::class);
    Notification::assertNotSentTo($rider2, TripCancelled::class);
});

it('only the driver can cancel the trip', function () {
    [, $trip] = tripWithDriver3();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/trips/{$trip->id}/cancel")
        ->assertStatus(403);
});

it('cannot cancel an already cancelled trip', function () {
    [$driver, $trip] = tripWithDriver3(['status' => Trip::STATUS_CANCELLED]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/cancel")
        ->assertStatus(409);
});

// ──────────────────────────────────────────────────
// Cancellation push (FCM) coverage — v1 requires affected
// users to be push-notified, not only via the database channel.
// ──────────────────────────────────────────────────

it('BookingCancelled is database + fcm capable and carries safe routing data', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $rider = User::factory()->create(['phone' => '+963955555555']);
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    Notification::assertSentTo(
        $driver,
        BookingCancelled::class,
        function ($notification, $channels) use ($driver, $trip, $sr) {
            $data = $notification->toArray($driver);

            return in_array('database', $channels, true)
                && in_array('fcm', $channels, true)
                && $data['type'] === 'booking_cancelled'
                && $data['seat_request_id'] === $sr->id
                && $data['trip_id'] === $trip->id
                && $data['was_accepted'] === true
                && ! str_contains((string) json_encode($data), '+963');
        },
    );
});

it('TripCancelled is database + fcm capable to accepted riders only', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3();
    $accepted = User::factory()->create(['phone' => '+963955555555']);
    $pending = User::factory()->create();
    SeatRequest::factory()->create([
        'user_id' => $accepted->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    SeatRequest::factory()->create([
        'user_id' => $pending->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
    ]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/cancel")->assertOk();

    Notification::assertSentTo(
        $accepted,
        TripCancelled::class,
        function ($notification, $channels) use ($accepted, $trip) {
            $data = $notification->toArray($accepted);

            return in_array('database', $channels, true)
                && in_array('fcm', $channels, true)
                && $data['type'] === 'trip_cancelled'
                && $data['trip_id'] === $trip->id
                && ! str_contains((string) json_encode($data), '+963');
        },
    );
    Notification::assertNotSentTo($pending, TripCancelled::class);
});

it('no cancellation notification is sent when an accepted cancel is blocked after start', function () {
    Notification::fake();
    [$driver, $trip] = tripWithDriver3(['available_seats' => 2, 'status' => Trip::STATUS_IN_PROGRESS]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")
        ->assertStatus(409);

    Notification::assertNothingSent();
});
