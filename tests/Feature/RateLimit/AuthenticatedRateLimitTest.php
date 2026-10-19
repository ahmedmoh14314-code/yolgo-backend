<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

// Local accepted-booking arrange. Named uniquely so it cannot collide with the
// `acceptedBookingForChat` helper in MessageTest.php — Pest loads every test
// file into a single process, so duplicate top-level function names are fatal.
function acceptedBookingForThrottle(): array
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    $rider = User::factory()->create();
    $sr = SeatRequest::factory()->accepted()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
    ]);

    return [$driver, $rider, $sr];
}

it('allows normal authenticated reads (the broad cap does not bite normal use)', function () {
    Sanctum::actingAs(User::factory()->create());

    // A handful of ordinary reads all succeed — well under the 120/min backstop.
    foreach (range(1, 5) as $ignored) {
        $this->getJson('/v1/seat-requests')->assertOk();
    }
});

it('throttles chat message sending after the per-user limit (30/min)', function () {
    Notification::fake();
    [, $rider, $sr] = acceptedBookingForThrottle();
    Sanctum::actingAs($rider);

    // First send succeeds (normal use) and the next 29 too = 30 allowed.
    for ($i = 0; $i < 30; $i++) {
        $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => "رسالة {$i}"])
            ->assertCreated();
    }

    // The 31st within the window is rate-limited via the central envelope.
    $blocked = $this->postJson("/v1/seat-requests/{$sr->id}/messages", ['body' => 'زيادة']);
    $blocked->assertStatus(429);
    $blocked->assertJsonPath('error.code', 'rate_limited');
});

it('throttles profile photo upload after the per-user limit (10/min)', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->driver()->create(['profile_photo_path' => null]));

    // First upload succeeds (normal use) and up to 10 are allowed.
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/v1/driver/profile/photo', [
            'photo' => UploadedFile::fake()->create("p{$i}.jpg", 500, 'image/jpeg'),
        ])->assertOk();
    }

    // The 11th within the window is rate-limited.
    $blocked = $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('over.jpg', 500, 'image/jpeg'),
    ]);
    $blocked->assertStatus(429);
    $blocked->assertJsonPath('error.code', 'rate_limited');
});
