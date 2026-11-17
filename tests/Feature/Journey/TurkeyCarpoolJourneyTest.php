<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\BookingCancelled;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\TripCompleted;
use App\Notifications\TripStarted;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/*
| End-to-end journey through the real API (Yolgo, Turkey):
| register → publish a TRY trip between provinces → search by province →
| request two seats → driver accepts → seats decrease → chat unlocks →
| start → complete → rate, with a Turkish-speaking driver and an
| English-speaking rider. Plus the guard rails: overbooking, duplicate
| requests, wrong-actor authorization and idempotent replays.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
});

afterEach(fn () => Carbon::setTestNow());

function journeyRegister(string $email, string $phone, string $type): User
{
    test()->postJson('/v1/auth/register', [
        'account_type' => $type,
        'first_name' => $type === 'driver' ? 'Mehmet' : 'Emily',
        'last_name' => $type === 'driver' ? 'Yılmaz' : 'Clark',
        'email' => $email,
        'phone' => $phone,
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    return User::where('email', $email)->firstOrFail();
}

it('runs the full intercity carpool journey', function () {
    // 1–4. Register a driver (local Turkish phone format) and complete the
    // driver profile + vehicle (photo uploads are covered by their own tests).
    $driver = journeyRegister('mehmet@example.com', '0532 111 22 33', 'driver');
    expect($driver->phone)->toBe('+905321112233');
    $driver->forceFill([
        'email_verified_at' => now(),
        'phone_verified_at' => now(),
        'profile_photo_path' => 'photos/mehmet.jpg',
        'locale' => 'tr',
    ])->save();
    Vehicle::factory()->for($driver)->withPhoto()->create(['seat_count' => 4]);

    $rider = journeyRegister('emily@example.com', '+90 555 444 33 22', 'rider');
    $rider->forceFill(['email_verified_at' => now(), 'locale' => 'en'])->save();

    // 5. Publish a Turkish intercity trip.
    Sanctum::actingAs($driver);
    $tripId = $this->withHeaders(['Accept-Language' => 'tr', 'Idempotency-Key' => 'trip-1'])
        ->postJson('/v1/trips', [
            'origin_city' => 'istanbul',
            'origin_area' => 'Kadıköy',
            'destination_city' => 'ankara',
            'destination_area' => 'Kızılay',
            'departure_at' => Carbon::now()->addDays(2)->toIso8601String(),
            'available_seats' => 3,
            'price' => 650,
        ])
        ->assertCreated()
        ->assertJsonPath('data.currency', 'TRY')
        ->assertJsonPath('data.origin_city_name', 'İstanbul')
        ->json('data.id');

    // 6–7. Rider searches by province and views the trip (in English).
    $this->flushHeaders();
    Sanctum::actingAs($rider);
    $this->getJson('/v1/trips?origin_city=istanbul&destination_city=ankara')
        ->assertOk()
        ->assertJsonPath('data.0.id', $tripId);
    $this->getJson("/v1/trips/{$tripId}")
        ->assertOk()
        ->assertJsonPath('data.origin_city_name', 'Istanbul')
        ->assertJsonPath('data.available_seats', 3);

    // 8. Request two seats (multi-seat).
    $requestId = $this->withHeader('Idempotency-Key', 'req-1')
        ->postJson('/v1/seat-requests', ['trip_id' => $tripId, 'seats_count' => 2])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->json('data.id');

    // Duplicate request is refused with a stable reason; an idempotent
    // replay returns the original instead of creating a second one.
    $this->withHeader('Idempotency-Key', 'req-2')
        ->postJson('/v1/seat-requests', ['trip_id' => $tripId])
        ->assertStatus(409)
        ->assertJsonPath('error.reason', 'duplicate_request');
    $this->withHeader('Idempotency-Key', 'req-1')
        ->postJson('/v1/seat-requests', ['trip_id' => $tripId, 'seats_count' => 2])
        ->assertJsonPath('data.id', $requestId);
    expect(SeatRequest::where('trip_id', $tripId)->count())->toBe(1);
    $this->flushHeaders(); // withHeader() persists across requests in a test

    // Chat stays locked before acceptance; the rider cannot accept their own request.
    $this->postJson("/v1/seat-requests/{$requestId}/messages", ['body' => 'Hi!'])->assertStatus(403);
    $this->postJson("/v1/seat-requests/{$requestId}/accept")->assertStatus(403);

    // 9–11, 14. Driver receives and accepts; seats drop from 3 to 1.
    Sanctum::actingAs($driver);
    $this->getJson("/v1/trips/{$tripId}/seat-requests")->assertOk()->assertJsonPath('data.0.id', $requestId);
    $this->postJson("/v1/seat-requests/{$requestId}/accept")
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted');
    expect(Trip::find($tripId)->available_seats)->toBe(1);

    // 13. Notifications went to the right people.
    Notification::assertSentTo($driver, SeatRequestCreated::class);
    Notification::assertSentTo($rider, SeatRequestAccepted::class);

    // No overbooking: a second rider cannot take 2 of the 1 remaining seats.
    $other = User::factory()->create();
    Sanctum::actingAs($other);
    $this->flushHeaders();
    $this->withHeader('Idempotency-Key', 'req-3')
        ->postJson('/v1/seat-requests', ['trip_id' => $tripId, 'seats_count' => 2])
        ->assertStatus(409)
        ->assertJsonPath('error.reason', 'not_enough_seats');

    // 12. Chat unlocks for both participants after acceptance.
    $this->flushHeaders();
    Sanctum::actingAs($rider);
    $this->postJson("/v1/seat-requests/{$requestId}/messages", ['body' => 'See you at Kadıköy pier!'])->assertCreated();
    Sanctum::actingAs($driver);
    $this->postJson("/v1/seat-requests/{$requestId}/messages", ['body' => 'Görüşürüz!'])->assertCreated();
    $this->getJson("/v1/seat-requests/{$requestId}/messages")->assertOk()->assertJsonCount(2, 'data');

    // 15–16. Start and complete the trip.
    $this->postJson("/v1/trips/{$tripId}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');
    $this->postJson("/v1/trips/{$tripId}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
    Notification::assertSentTo($rider, TripStarted::class);
    Notification::assertSentTo($rider, TripCompleted::class);

    // 17. Rider rates the driver; the driver cannot rate themself.
    Sanctum::actingAs($rider);
    $this->postJson("/v1/drivers/{$driver->id}/ratings", ['seat_request_id' => $requestId, 'rating' => 5])
        ->assertSuccessful();
    Sanctum::actingAs($driver);
    $this->postJson("/v1/drivers/{$driver->id}/ratings", ['seat_request_id' => $requestId, 'rating' => 5])
        ->assertStatus(422);
});

it('handles the cancelled and expired paths', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->withPhoto()->create(['seat_count' => 4]);
    $rider = User::factory()->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'origin_city' => 'izmir',
        'destination_city' => 'antalya',
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
        'departure_at' => Carbon::now()->addDay(),
    ]);
    $request = SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => $rider->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => 1,
    ]);

    // Rider cancels an accepted booking before departure → seat returned.
    Sanctum::actingAs($rider);
    $this->postJson("/v1/seat-requests/{$request->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    Notification::assertSentTo($driver, BookingCancelled::class);

    // Driver cancels the trip.
    Sanctum::actingAs($driver);
    $this->postJson("/v1/trips/{$trip->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/v1/trips/{$trip->id}/cancel")->assertStatus(409)->assertJsonPath('error.reason', 'trip_already_cancelled');

    // A published trip that never started expires automatically.
    $stale = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => Carbon::now()->subHours(13),
    ]);
    $this->artisan('trips:expire-stale')->assertSuccessful();
    expect($stale->fresh()->status)->toBe(Trip::STATUS_EXPIRED);
});
