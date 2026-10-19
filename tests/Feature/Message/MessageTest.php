<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\NewMessage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

function acceptedBookingForChat(): array
{
    $driver = User::factory()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $rider = User::factory()->create();
    // `->accepted()` stamps `was_accepted_at` — the chat write/read
    // gates key off it, not `status`.
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    return [$driver, $rider, $sr];
}

// ──────────────────────────────────────────────────
// Send message
// ──────────────────────────────────────────────────

it('participant sends a message on accepted booking', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($rider);

    $response = $this->postJson("/v1/seat-requests/{$sr->id}/messages", [
        'body' => 'مرحباً، أنا جاهز',
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.sender_id', $rider->id);
    $response->assertJsonPath('data.body', 'مرحباً، أنا جاهز');
    expect(Message::count())->toBe(1);
});

it('driver can also send a message', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'تم'])
        ->assertCreated()
        ->assertJsonPath('data.sender_id', $driver->id);
});

it('rejects message on non-accepted booking', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();
    // A genuinely never-accepted booking: pending status AND no
    // `was_accepted_at`. The chat gates key off `was_accepted_at`, so
    // clearing it (not just the status) is what makes this case
    // unreachable — exactly the state a real pending request is in.
    $sr->forceFill(['status' => SeatRequest::STATUS_PENDING, 'was_accepted_at' => null])->save();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'test'])
        ->assertStatus(403);
});

it('rejects message from non-participant', function () {
    [, , $sr] = acceptedBookingForChat();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'test'])
        ->assertStatus(403);
});

it('rejects empty body', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", [])
        ->assertStatus(422);
});

it('returns 401 when unauthenticated', function () {
    [, , $sr] = acceptedBookingForChat();

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'test'])
        ->assertStatus(401);
});

// ──────────────────────────────────────────────────
// List messages
// ──────────────────────────────────────────────────

it('lists messages for an accepted booking', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();

    Message::factory()->count(3)->create([
        'seat_request_id' => $sr->id,
        'sender_id' => $rider->id,
    ]);

    Sanctum::actingAs($driver);

    $response = $this->getJson("/v1/seat-requests/{$sr->id}/messages");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(3);
    $response->assertJsonStructure([
        'data' => [['id', 'sender_id', 'body', 'created_at']],
    ]);
});

it('orders messages deterministically when timestamps are identical', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();

    $messages = Message::factory()->count(3)->create([
        'seat_request_id' => $sr->id,
        'sender_id' => $rider->id,
    ]);
    Message::query()
        ->whereKey($messages->modelKeys())
        ->update(['created_at' => '2026-01-01 12:00:00']);

    Sanctum::actingAs($driver);

    $response = $this->getJson("/v1/seat-requests/{$sr->id}/messages");

    $response->assertOk();
    expect($response->json('data.*.id'))->toBe(array_reverse($messages->modelKeys()));
});

it('rejects message listing from non-participant', function () {
    [, , $sr] = acceptedBookingForChat();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/v1/seat-requests/{$sr->id}/messages")
        ->assertStatus(403);
});

it('rejects message listing on non-accepted booking', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();
    // A genuinely never-accepted booking: pending status AND no
    // `was_accepted_at`. The chat gates key off `was_accepted_at`, so
    // clearing it (not just the status) is what makes this case
    // unreachable — exactly the state a real pending request is in.
    $sr->forceFill(['status' => SeatRequest::STATUS_PENDING, 'was_accepted_at' => null])->save();
    Sanctum::actingAs($rider);

    $this->getJson("/v1/seat-requests/{$sr->id}/messages")
        ->assertStatus(403);
});

// ──────────────────────────────────────────────────
// NewMessage notification dispatch (counterpart-only, sender excluded)
// ──────────────────────────────────────────────────

it('notifies the rider when the driver sends a message (sender excluded)', function () {
    Notification::fake();
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($driver);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'سلام'])
        ->assertCreated();

    expect(Message::count())->toBe(1);
    Notification::assertSentTo($rider, NewMessage::class);
    Notification::assertNotSentTo($driver, NewMessage::class);
});

it('notifies the driver when the rider sends a message (sender excluded)', function () {
    Notification::fake();
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'سلام'])
        ->assertCreated();

    Notification::assertSentTo($driver, NewMessage::class);
    Notification::assertNotSentTo($rider, NewMessage::class);
});

it('does not dispatch a notification when the sender is a non-participant (403)', function () {
    Notification::fake();
    [, , $sr] = acceptedBookingForChat();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'test'])
        ->assertStatus(403);

    Notification::assertNothingSent();
    expect(Message::count())->toBe(0);
});

it('does not dispatch a notification on a never-accepted booking (403)', function () {
    Notification::fake();
    [$driver, $rider, $sr] = acceptedBookingForChat();
    $sr->forceFill(['status' => SeatRequest::STATUS_PENDING, 'was_accepted_at' => null])->save();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'test'])
        ->assertStatus(403);

    Notification::assertNothingSent();
    expect(Message::count())->toBe(0);
});

it('does not dispatch a notification when validation fails (empty body, 422)', function () {
    Notification::fake();
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", [])
        ->assertStatus(422);

    Notification::assertNothingSent();
    expect(Message::count())->toBe(0);
});

it('returns the persisted message when notification enqueue fails', function () {
    [$driver, $rider, $sr] = acceptedBookingForChat();
    Sanctum::actingAs($rider);

    config([
        'queue.default' => 'database',
        'queue.connections.database.table' => 'missing_jobs',
    ]);
    Log::spy();

    $response = $this->postJson("/v1/seat-requests/{$sr->id}/messages", [
        'body' => 'تم حفظ الرسالة',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.body', 'تم حفظ الرسالة');
    expect(Message::count())->toBe(1);
    Log::shouldHaveReceived('warning')
        ->once()
        ->with('trust.notify.new_message.failed', Mockery::on(
            fn (array $context): bool => array_keys($context) === [
                'message_id',
                'seat_request_id',
                'recipient_id',
                'error_class',
            ]
                && $context['message_id'] === $response->json('data.id')
                && $context['seat_request_id'] === $sr->id
                && $context['recipient_id'] === $driver->id
                && $context['error_class'] === QueryException::class,
        ));
});

it('still notifies the counterpart after the trip is terminal (lifelong chat)', function () {
    Notification::fake();
    [$driver, $rider, $sr] = acceptedBookingForChat();
    // Trip is over, but the booking was ever-accepted → chat stays writable
    // (lifelong chat policy), so a message still dispatches NewMessage.
    $sr->trip->forceFill(['status' => Trip::STATUS_COMPLETED])->save();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'بعد الرحلة'])
        ->assertCreated();

    Notification::assertSentTo($driver, NewMessage::class);
    Notification::assertNotSentTo($rider, NewMessage::class);
});

it('NewMessage payload carries type + seat_request_id + sender name and leaks no phone', function () {
    Notification::fake();
    [$driver, $rider, $sr] = acceptedBookingForChat();
    $rider->forceFill(['first_name' => 'راكب', 'phone' => '+963900000123'])->save();
    Sanctum::actingAs($rider);

    $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'مرحبا كيف الحال؟'])
        ->assertCreated();

    Notification::assertSentTo($driver, NewMessage::class, function ($notification) use ($sr, $driver) {
        $data = $notification->toArray($driver);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);

        return $data['type'] === 'new_message'
            && $data['seat_request_id'] === $sr->id
            && $data['sender_name'] === 'راكب'
            && ! str_contains((string) $json, '963900000123'); // no phone leak
    });
});
