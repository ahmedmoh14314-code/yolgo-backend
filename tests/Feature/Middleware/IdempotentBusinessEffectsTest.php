<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\TripCancelled;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

it('replays a duplicate booking creation without duplicating business effects', function () {
    Queue::fake();

    $driver = User::factory()->driver()->create();
    $rider = User::factory()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'available_seats' => 2,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    Sanctum::actingAs($rider);

    $first = $this->withHeader('Idempotency-Key', 'booking-create-retry')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();
    $second = $this->withHeader('Idempotency-Key', 'booking-create-retry')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated();

    expect($second->getContent())->toBe($first->getContent());
    expect(SeatRequest::where('trip_id', $trip->id)->where('user_id', $rider->id)->count())->toBe(1);
    expect(DB::table('audit_logs')
        ->where('entity_type', 'seat_request')
        ->where('action', 'created')
        ->count())->toBe(1);
    Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($driver): bool {
        return $job->notification instanceof SeatRequestCreated
            && $job->notifiables->contains('id', $driver->id);
    });
    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

it('replays a duplicate acceptance without consuming seats or notifying twice', function () {
    Queue::fake();

    $driver = User::factory()->driver()->create();
    $rider = User::factory()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'available_seats' => 1,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $seatRequest = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_PENDING,
        'active_slot' => $rider->id.'-'.$trip->id,
    ]);
    Sanctum::actingAs($driver);

    $first = $this->withHeader('Idempotency-Key', 'booking-accept-retry')
        ->postJson("/v1/seat-requests/{$seatRequest->id}/accept")
        ->assertOk();
    $second = $this->withHeader('Idempotency-Key', 'booking-accept-retry')
        ->postJson("/v1/seat-requests/{$seatRequest->id}/accept")
        ->assertOk();

    expect($second->getContent())->toBe($first->getContent());
    expect($trip->fresh()->available_seats)->toBe(0);
    expect($seatRequest->fresh()->status)->toBe(SeatRequest::STATUS_ACCEPTED);
    expect(DB::table('audit_logs')
        ->where('entity_type', 'seat_request')
        ->where('entity_id', $seatRequest->id)
        ->where('action', 'accepted')
        ->count())->toBe(1);
    Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($rider): bool {
        return $job->notification instanceof SeatRequestAccepted
            && $job->notifiables->contains('id', $rider->id);
    });
    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

it('replays a duplicate trip cancellation without repeating fan-out effects', function () {
    Queue::fake();

    $driver = User::factory()->driver()->create();
    $rider = User::factory()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $seatRequest = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'active_slot' => $rider->id.'-'.$trip->id,
    ]);
    Sanctum::actingAs($driver);

    $first = $this->withHeader('Idempotency-Key', 'trip-cancel-retry')
        ->postJson("/v1/trips/{$trip->id}/cancel")
        ->assertOk();
    $second = $this->withHeader('Idempotency-Key', 'trip-cancel-retry')
        ->postJson("/v1/trips/{$trip->id}/cancel")
        ->assertOk();

    expect($second->getContent())->toBe($first->getContent());
    expect($trip->fresh()->status)->toBe(Trip::STATUS_CANCELLED);
    expect($seatRequest->fresh()->status)->toBe(SeatRequest::STATUS_CANCELLED);
    expect(DB::table('audit_logs')
        ->where('entity_type', 'trip')
        ->where('entity_id', $trip->id)
        ->where('action', 'cancelled')
        ->count())->toBe(1);
    Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($rider): bool {
        return $job->notification instanceof TripCancelled
            && $job->notifiables->contains('id', $rider->id);
    });
    Queue::assertPushed(SendQueuedNotifications::class, 2);
});
