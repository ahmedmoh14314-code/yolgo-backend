<?php

declare(strict_types=1);

use App\Models\DriverRating;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lets a rider rate the driver of their accepted booking once the trip is completed', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_COMPLETED,
    ]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/drivers/{$driver->id}/ratings", [
        'seat_request_id' => $sr->id,
        'rating' => 5,
        'comment' => 'سائق ممتاز',
    ])->assertCreated();

    expect(DriverRating::where('driver_user_id', $driver->id)
        ->where('rater_user_id', $rider->id)
        ->count())->toBe(1);
});

it('allows rating a trip that the system auto-completed', function () {
    // Zombie in_progress trips are flipped to `completed` (with
    // auto_completed_at stamped) by the trips:expire-stale scheduler.
    // Those are real, finished rides and must remain rateable.
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_COMPLETED,
        'auto_completed_at' => now(),
    ]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/drivers/{$driver->id}/ratings", [
        'seat_request_id' => $sr->id,
        'rating' => 4,
    ])->assertCreated();

    expect(DriverRating::where('driver_user_id', $driver->id)
        ->where('rater_user_id', $rider->id)
        ->count())->toBe(1);
});

it('edits an existing rating in place on the same booking instead of duplicating', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_COMPLETED,
    ]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/drivers/{$driver->id}/ratings", [
        'seat_request_id' => $sr->id,
        'rating' => 5,
        'comment' => 'ممتاز',
    ])->assertCreated();

    // Second submission for the same booking = edit, not a new row.
    $this->postJson("/v1/drivers/{$driver->id}/ratings", [
        'seat_request_id' => $sr->id,
        'rating' => 3,
        'comment' => 'مقبول',
    ])->assertCreated();

    expect(DriverRating::where('seat_request_id', $sr->id)->count())->toBe(1);
    $row = DriverRating::where('seat_request_id', $sr->id)->first();
    expect($row->rating)->toBe(3);
    expect($row->comment)->toBe('مقبول');
});

it('rejects rating when the trip has not been completed yet', function (string $status) {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => $status,
    ]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->postJson("/v1/drivers/{$driver->id}/ratings", [
        'seat_request_id' => $sr->id,
        'rating' => 5,
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');

    expect(DriverRating::count())->toBe(0);
})->with([
    'published' => [Trip::STATUS_PUBLISHED],
    'full' => [Trip::STATUS_FULL],
    'in_progress' => [Trip::STATUS_IN_PROGRESS],
    'cancelled' => [Trip::STATUS_CANCELLED],
    'expired' => [Trip::STATUS_EXPIRED],
]);

it('forbids a user from rating themselves (forged self-booking)', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_COMPLETED,
    ]);
    // Forge a self-booking — impossible via the API, but the guard must hold.
    $sr = SeatRequest::factory()->create([
        'user_id' => $driver->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/drivers/{$driver->id}/ratings", [
        'seat_request_id' => $sr->id,
        'rating' => 5,
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');

    expect(DriverRating::count())->toBe(0);
});

it('does not offer can_rate on the profile until the trip is completed', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $rider = User::factory()->create();
    SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->getJson("/v1/drivers/{$driver->id}/profile")
        ->assertOk()
        ->assertJsonPath('data.can_rate', false)
        ->assertJsonPath('data.eligible_seat_request_id', null);
});

it('offers can_rate on the profile once the trip is completed', function () {
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_COMPLETED,
    ]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);
    Sanctum::actingAs($rider);

    $this->getJson("/v1/drivers/{$driver->id}/profile")
        ->assertOk()
        ->assertJsonPath('data.can_rate', true)
        ->assertJsonPath('data.eligible_seat_request_id', $sr->id);
});
