<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;

/**
 * Behavior coverage for the chat gate across the trip lifecycle, under
 * the lifelong-chat policy (docs/trust-sensitive-areas.md):
 *
 *   READ  gate — participant AND `was_accepted_at` is set.
 *   WRITE gate — IDENTICAL to read: participant AND `was_accepted_at`.
 *                Trip terminal status (completed/cancelled/expired) does
 *                NOT make the chat read-only, and a booking cancelled
 *                after a prior acceptance stays writable.
 *   CONTACT gate (strict) — requires *currently* accepted; unchanged and
 *                covered in CancellationTest + ContactUnlockTest.
 *
 * These exercise the real endpoints, not the gate methods directly, so
 * they stay behavior-focused.
 */
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * @return array{User, User, SeatRequest}
 */
function lifecycleAcceptedBooking(array $tripOverrides = []): array
{
    $driver = User::factory()->create(['phone' => '+963900000001']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $tripOverrides));
    $rider = User::factory()->create(['phone' => '+963900000002']);
    // `->accepted()` stamps `was_accepted_at`, mirroring the real accept.
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    return [$driver, $rider, $sr];
}

// ──────────────────────────────────────────────────
// READ gate survives cancellation
// ──────────────────────────────────────────────────

it('keeps chat history readable after the rider cancels the booking', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();

    Message::create([
        'seat_request_id' => $sr->id,
        'sender_id' => $driver->id,
        'body' => 'نلتقي عند الجسر',
    ]);

    Sanctum::actingAs($rider);

    // Cancel through the real endpoint.
    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    // History is still readable — read gate keys off was_accepted_at.
    $this->getJson("/v1/seat-requests/{$sr->id}/messages")
        ->assertOk()
        ->assertJsonPath('data.0.body', 'نلتقي عند الجسر');
});

it('does not clear was_accepted_at when a booking is cancelled', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();
    expect($sr->was_accepted_at)->not->toBeNull();

    Sanctum::actingAs($rider);
    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();

    $fresh = $sr->fresh();
    expect($fresh->status)->toBe(SeatRequest::STATUS_CANCELLED);
    expect($fresh->was_accepted_at)->not->toBeNull(); // monotonic — never cleared
});

// ──────────────────────────────────────────────────
// WRITE gate stays open across terminal trip statuses (lifelong chat)
// ──────────────────────────────────────────────────

it('still allows sending after the trip is completed', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();
    $sr->trip->forceFill(['status' => Trip::STATUS_COMPLETED])->save();

    Sanctum::actingAs($rider);
    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'بعد الإكمال'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'بعد الإكمال');

    // And reading still works.
    $this->getJson("/v1/seat-requests/{$sr->id}/messages")->assertOk();
});

it('still allows sending after the trip is expired', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();
    $sr->trip->forceFill(['status' => Trip::STATUS_EXPIRED])->save();

    Sanctum::actingAs($driver);
    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'بعد انتهاء الصلاحية'])
        ->assertCreated();
});

it('still allows sending after the trip is cancelled', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();
    $sr->trip->forceFill(['status' => Trip::STATUS_CANCELLED])->save();

    Sanctum::actingAs($rider);
    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'بعد إلغاء الرحلة'])
        ->assertCreated();
});

it('still allows sending after the booking itself was cancelled (prior acceptance)', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();

    Sanctum::actingAs($rider);
    // Cancel the booking (trip stays live). was_accepted_at remains set.
    $this->postJson("/v1/seat-requests/{$sr->id}/cancel")->assertOk();
    expect($sr->fresh()->status)->toBe(SeatRequest::STATUS_CANCELLED);

    // Chat is still writable for life.
    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'بعد إلغاء الحجز'])
        ->assertCreated();
});

// ──────────────────────────────────────────────────
// chat_writable reflects the gate (server-authoritative)
// ──────────────────────────────────────────────────

it('reports chat_writable=true on an accepted booking even when the trip is terminal', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();

    Sanctum::actingAs($rider);

    // Live trip → writable.
    $this->getJson('/v1/seat-requests')
        ->assertOk()
        ->assertJsonPath('data.0.chat_writable', true);

    // Terminal trip → STILL writable (lifelong chat policy, computed
    // server-side; the mobile never re-derives it).
    $sr->trip->forceFill(['status' => Trip::STATUS_EXPIRED])->save();
    $this->getJson('/v1/seat-requests')
        ->assertOk()
        ->assertJsonPath('data.0.chat_writable', true);

    $sr->trip->forceFill(['status' => Trip::STATUS_COMPLETED])->save();
    $this->getJson('/v1/seat-requests')
        ->assertOk()
        ->assertJsonPath('data.0.chat_writable', true);
});

it('reports chat_writable=false only for a never-accepted booking', function () {
    [$driver, $rider, $sr] = lifecycleAcceptedBooking();
    // Genuinely never-accepted: pending AND no was_accepted_at.
    $sr->forceFill(['status' => SeatRequest::STATUS_PENDING, 'was_accepted_at' => null])->save();

    Sanctum::actingAs($rider);
    $this->getJson('/v1/seat-requests')
        ->assertOk()
        ->assertJsonPath('data.0.chat_writable', false);
});
