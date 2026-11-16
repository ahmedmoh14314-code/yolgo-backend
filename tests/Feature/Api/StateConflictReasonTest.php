<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Finder\Finder;

/*
| 409 responses carry a stable, language-neutral `error.reason` so clients
| (the mobile EditTripScreen in particular) never parse translated messages.
| The field is additive: `error.code` stays "state_conflict" and the status
| stays 409.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    config(['app.supported_locales' => ['en', 'tr']]);
});

afterEach(fn () => Carbon::setTestNow());

function reasonDriverTrip(array $trip = [], array $vehicle = []): array
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create(array_merge(['seat_count' => 8], $vehicle));

    return [$driver, Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
        'departure_at' => Carbon::now()->addDays(5),
    ], $trip))];
}

function acceptedRider(Trip $trip, int $seats = 1): SeatRequest
{
    return SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => User::factory()->create()->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
        'seats_count' => $seats,
    ]);
}

function assertConflictReason($response, string $reason): void
{
    $response->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict')
        ->assertJsonPath('error.reason', $reason);
}

it('reports trip_edit_window_closed when editing within 4 hours of departure', function (?string $language) {
    [$driver, $trip] = reasonDriverTrip(['departure_at' => Carbon::now()->addHours(2)]);
    acceptedRider($trip);
    Sanctum::actingAs($driver);

    $headers = $language === null ? [] : ['Accept-Language' => $language];
    assertConflictReason($this->patchJson("/v1/trips/{$trip->id}", ['price' => 100], $headers), 'trip_edit_window_closed');
})->with(['no header' => null, 'turkish' => 'tr', 'arabic' => 'ar']);

it('reports trip_seats_exceed_capacity when seats exceed the vehicle capacity', function () {
    [$driver, $trip] = reasonDriverTrip([], ['seat_count' => 4]);
    Sanctum::actingAs($driver);

    assertConflictReason($this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 6]), 'trip_seats_exceed_capacity');
});

it('reports trip_seats_below_accepted when reducing seats below accepted passengers', function () {
    [$driver, $trip] = reasonDriverTrip();
    acceptedRider($trip, 2);
    Sanctum::actingAs($driver);

    assertConflictReason($this->patchJson("/v1/trips/{$trip->id}", ['available_seats' => 1]), 'trip_seats_below_accepted');
});

it('reports trip_ended when editing a completed trip', function () {
    [$driver, $trip] = reasonDriverTrip(['status' => Trip::STATUS_COMPLETED]);
    Sanctum::actingAs($driver);

    assertConflictReason($this->patchJson("/v1/trips/{$trip->id}", ['price' => 100]), 'trip_ended');
});

it('reports specific reasons for illegal start and complete transitions', function () {
    [$driver, $published] = reasonDriverTrip();
    [, $completed] = reasonDriverTrip(['driver_id' => $driver->id, 'status' => Trip::STATUS_COMPLETED]);
    Sanctum::actingAs($driver);

    assertConflictReason($this->postJson("/v1/trips/{$published->id}/complete"), 'trip_not_in_progress');
    assertConflictReason($this->postJson("/v1/trips/{$completed->id}/start"), 'trip_cannot_start');
});

it('reports booking reasons for seat requests', function () {
    [, $trip] = reasonDriverTrip(['available_seats' => 1]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    assertConflictReason(
        $this->withHeader('Idempotency-Key', 'reason-seats')->postJson('/v1/seat-requests', ['trip_id' => $trip->id, 'seats_count' => 2]),
        'not_enough_seats',
    );

    $this->withHeader('Idempotency-Key', 'reason-first')->postJson('/v1/seat-requests', ['trip_id' => $trip->id])->assertCreated();

    assertConflictReason(
        $this->withHeader('Idempotency-Key', 'reason-dup')->postJson('/v1/seat-requests', ['trip_id' => $trip->id]),
        'duplicate_request',
    );
});

it('omits reason from envelopes that are not state conflicts', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertJsonMissingPath('error.reason');

    $this->getJson('/v1/auth/me')
        ->assertStatus(401)
        ->assertJsonMissingPath('error.reason');
});

it('gives every state conflict thrown by the application a reason', function () {
    // Guard: a new `new StateConflictException(...)` without a reason would
    // silently push clients back to parsing messages.
    $offenders = collect(Finder::create()->files()->in(app_path())->name('*.php'))
        ->filter(fn ($file) => str_contains($file->getContents(), 'new StateConflictException('))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
