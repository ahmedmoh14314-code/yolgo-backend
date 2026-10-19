<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\NewMessage;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\SeatRequestRejected;
use App\Notifications\TripCancelled;
use App\Notifications\TripCompleted;
use App\Notifications\TripStarted;
use App\Services\Notification\NotificationDispatchService;
use Illuminate\Support\Facades\Notification;

/*
|--------------------------------------------------------------------------
| NotificationDispatchService — recipient targeting & privacy
|--------------------------------------------------------------------------
| Wrong recipient = privacy breach. These tests pin that each trust event
| reaches ONLY its intended recipient: never the actor/sender, never an
| unrelated user.
*/

beforeEach(function () {
    Notification::fake();
});

function dispatcher(): NotificationDispatchService
{
    return new NotificationDispatchService;
}

/**
 * driver + rider + an unrelated third user, plus a published trip owned by
 * the driver.
 *
 * @return array{0: User, 1: User, 2: User, 3: Trip}
 */
function dispatchActors(): array
{
    $driver = User::factory()->driver()->create();
    $rider = User::factory()->create();
    $stranger = User::factory()->create();
    $trip = Trip::factory()->for($driver, 'driver')->create(['status' => Trip::STATUS_PUBLISHED]);

    return [$driver, $rider, $stranger, $trip];
}

it('seatRequestCreated notifies the driver only', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);

    dispatcher()->seatRequestCreated($sr);

    Notification::assertSentTo($driver, SeatRequestCreated::class);
    Notification::assertNotSentTo([$rider, $stranger], SeatRequestCreated::class);
});

it('seatRequestAccepted notifies the rider only', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);

    dispatcher()->seatRequestAccepted($sr);

    Notification::assertSentTo($rider, SeatRequestAccepted::class);
    Notification::assertNotSentTo([$driver, $stranger], SeatRequestAccepted::class);
});

it('seatRequestRejected notifies the rider only', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);

    dispatcher()->seatRequestRejected($sr);

    Notification::assertSentTo($rider, SeatRequestRejected::class);
    Notification::assertNotSentTo([$driver, $stranger], SeatRequestRejected::class);
});

it('bookingCancelled by the rider notifies the driver, never the rider', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);

    dispatcher()->bookingCancelled($sr, $rider);

    Notification::assertSentTo($driver, BookingCancelled::class);
    Notification::assertNotSentTo([$rider, $stranger], BookingCancelled::class);
});

it('bookingCancelled by the driver notifies the rider, never the driver', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);

    dispatcher()->bookingCancelled($sr, $driver);

    Notification::assertSentTo($rider, BookingCancelled::class);
    Notification::assertNotSentTo([$driver, $stranger], BookingCancelled::class);
});

it('tripStarted notifies accepted riders only, not pending or unrelated users', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $pendingRider = User::factory()->create();
    SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    SeatRequest::factory()->create(['user_id' => $pendingRider->id, 'trip_id' => $trip->id]); // pending

    dispatcher()->tripStarted($trip);

    Notification::assertSentTo($rider, TripStarted::class);
    Notification::assertNotSentTo([$driver, $stranger, $pendingRider], TripStarted::class);
});

it('tripCompleted notifies accepted riders only', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);

    dispatcher()->tripCompleted($trip);

    Notification::assertSentTo($rider, TripCompleted::class);
    Notification::assertNotSentTo([$driver, $stranger], TripCompleted::class);
});

it('tripCancelled notifies the captured accepted riders only', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $accepted = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    $accepted->load('user');

    dispatcher()->tripCancelled($trip, collect([$accepted]));

    Notification::assertSentTo($rider, TripCancelled::class);
    Notification::assertNotSentTo([$driver, $stranger], TripCancelled::class);
});

it('newMessage from the rider notifies the driver, never the sender', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    $message = Message::create(['seat_request_id' => $sr->id, 'sender_id' => $rider->id, 'body' => 'مرحبا']);

    dispatcher()->newMessage($message);

    Notification::assertSentTo($driver, NewMessage::class);
    Notification::assertNotSentTo([$rider, $stranger], NewMessage::class);
});

it('newMessage from the driver notifies the rider, never the sender', function () {
    [$driver, $rider, $stranger, $trip] = dispatchActors();
    $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rider->id, 'trip_id' => $trip->id]);
    $message = Message::create(['seat_request_id' => $sr->id, 'sender_id' => $driver->id, 'body' => 'أهلا']);

    dispatcher()->newMessage($message);

    Notification::assertSentTo($rider, NewMessage::class);
    Notification::assertNotSentTo([$driver, $stranger], NewMessage::class);
});
