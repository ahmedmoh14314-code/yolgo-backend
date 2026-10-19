<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Admin\AdminDashboardService;
use App\Services\Trip\TripQueryService;
use App\Services\Trip\TripService;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

it('loads rider booking chat summaries with a fixed query count', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->create();
    $rider = User::factory()->create();

    foreach (range(1, 8) as $sequence) {
        $trip = Trip::factory()->create([
            'driver_id' => $driver->id,
            'departure_at' => now()->addDays($sequence),
        ]);
        $seatRequest = SeatRequest::factory()->accepted()->create([
            'trip_id' => $trip->id,
            'user_id' => $rider->id,
        ]);
        Message::factory()->create([
            'seat_request_id' => $seatRequest->id,
            'sender_id' => $driver->id,
            'body' => "message {$sequence}",
        ]);
    }

    Sanctum::actingAs($rider);
    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->getJson('/v1/seat-requests')->assertOk();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $response->assertJsonCount(8, 'data');
    expect($response->json('data.0.unread_count'))->toBe(1)
        ->and($response->json('data.0.last_message.body'))->not->toBeNull()
        ->and($queryCount)->toBeLessThanOrEqual(6);
});

it('loads driver booking chat summaries with a fixed query count', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    foreach (range(1, 8) as $sequence) {
        $rider = User::factory()->create();
        $seatRequest = SeatRequest::factory()->accepted()->create([
            'trip_id' => $trip->id,
            'user_id' => $rider->id,
        ]);
        Message::factory()->create([
            'seat_request_id' => $seatRequest->id,
            'sender_id' => $rider->id,
            'body' => "message {$sequence}",
        ]);
    }

    Sanctum::actingAs($driver);
    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->getJson("/v1/trips/{$trip->id}/seat-requests")->assertOk();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $response->assertJsonCount(8, 'data');
    expect($response->json('data.0.unread_count'))->toBe(1)
        ->and($response->json('data.0.last_message.body'))->not->toBeNull()
        ->and($queryCount)->toBeLessThanOrEqual(7);
});

it('builds dashboard headline statistics without repeated table scans', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();

    app(AdminDashboardService::class)->stats();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBeLessThanOrEqual(7);
});

it('calculates accepted capacity in SQL instead of hydrating every booking', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->create(['seat_count' => 8]);
    $trip = Trip::factory()->create([
        'driver_id' => $driver->id,
        'available_seats' => 6,
        'departure_at' => now()->addDay(),
    ]);

    SeatRequest::factory()->accepted()->count(2)->create([
        'trip_id' => $trip->id,
        'seats_count' => 2,
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(TripService::class)->updateTrip($driver, $trip->id, ['price' => 75000]);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->contains(
        fn (string $query): bool => str_contains(strtolower($query), 'sum(')
            && str_contains(strtolower($query), 'seat_requests')
    ))->toBeTrue();
});

it('uses a sargable range for the public trip date filter', function () {
    $request = Request::create('/v1/trips', 'GET', [
        'date' => now()->addDay()->toDateString(),
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(TripQueryService::class)->list($request);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->contains(
        fn (string $query): bool => (
            str_contains(strtolower($query), 'date(')
            || str_contains(strtolower($query), 'strftime(')
        ) && str_contains(strtolower($query), 'departure_at')
    ))->toBeFalse();
});
