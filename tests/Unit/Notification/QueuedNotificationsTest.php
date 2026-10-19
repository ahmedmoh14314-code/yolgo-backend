<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\AdminBroadcast;
use App\Notifications\BookingCancelled;
use App\Notifications\NewMessage;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\SeatRequestRejected;
use App\Notifications\TripAutoCompletedBySystem;
use App\Notifications\TripCancelled;
use App\Notifications\TripCompleted;
use App\Notifications\TripExpiredBySystem;
use App\Notifications\TripStarted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('marks every notification as queued (ShouldQueue)', function (string $class) {
    expect(is_subclass_of($class, ShouldQueue::class))
        ->toBeTrue("{$class} must implement ShouldQueue so it never blocks the request path");
})->with([
    SeatRequestCreated::class,
    SeatRequestAccepted::class,
    SeatRequestRejected::class,
    BookingCancelled::class,
    TripStarted::class,
    TripCompleted::class,
    TripCancelled::class,
    TripExpiredBySystem::class,
    TripAutoCompletedBySystem::class,
    NewMessage::class,
    AdminBroadcast::class,
]);

it('survives queue serialization with its payload intact (seat request created)', function () {
    $driver = User::factory()->driver()->create();
    $rider = User::factory()->create(['first_name' => 'سامر']);
    $trip = Trip::factory()->for($driver, 'driver')->create();
    $sr = SeatRequest::factory()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    $sr->loadMissing('user', 'trip.driver');

    /** @var SeatRequestCreated $restored */
    $restored = unserialize(serialize(new SeatRequestCreated($sr)));

    $payload = $restored->toArray($driver);
    expect($payload['type'])->toBe('seat_request_created');
    expect($payload['seat_request_id'])->toBe($sr->id);
    expect($payload['rider_name'])->toBe('سامر');
});

it('survives queue serialization with its payload intact (new message)', function () {
    $driver = User::factory()->driver()->create();
    $rider = User::factory()->create(['first_name' => 'ليلى']);
    $trip = Trip::factory()->for($driver, 'driver')->create();
    $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    $message = Message::create(['seat_request_id' => $sr->id, 'sender_id' => $rider->id, 'body' => 'وين نلتقي؟']);
    $message->loadMissing('sender');

    /** @var NewMessage $restored */
    $restored = unserialize(serialize(new NewMessage($message)));

    $payload = $restored->toArray($driver);
    expect($payload['type'])->toBe('new_message');
    expect($payload['sender_name'])->toBe('ليلى');
    expect($payload['preview'])->toBe('وين نلتقي؟');
});
