<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Laravel\Sanctum\Sanctum;

it('shows the public profile for a current driver', function () {
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/v1/drivers/{$driver->id}/profile")
        ->assertOk()
        ->assertJsonPath('data.id', $driver->id);
});

it('shows the profile for a former driver (now rider) who still has a trip', function () {
    // A driver who switches to rider keeps their published trips
    // (AccountTypeSwitchService preserves them), so those trips stay in the
    // feed and their profile must remain reachable from them.
    $exDriver = User::factory()->create(); // account_type defaults to rider
    Trip::factory()->create(['driver_id' => $exDriver->id]);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/v1/drivers/{$exDriver->id}/profile")
        ->assertOk()
        ->assertJsonPath('data.id', $exDriver->id);
});

it('shows the profile for a former driver (now rider) who still has a vehicle', function () {
    $exDriver = User::factory()->create(); // rider, but archived vehicle preserved
    Vehicle::factory()->create(['user_id' => $exDriver->id]);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/v1/drivers/{$exDriver->id}/profile")
        ->assertOk()
        ->assertJsonPath('data.id', $exDriver->id);
});

it('still 404s for a pure rider with no driver footprint', function () {
    $rider = User::factory()->create(); // rider, no vehicle, no trips
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/v1/drivers/{$rider->id}/profile")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('exposes the public vehicle subset but never leaks plate_number or seat_count', function () {
    // Trust boundary: the public profile must show make/model/color/photos
    // but NOT the plate number or seat count (the internal VehicleResource
    // exposes those — this profile must stay a curated subset).
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->withPhoto()->create([
        'make' => 'Toyota',
        'plate_number' => 'SECRET-PLATE-123',
        'seat_count' => 4,
    ]);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->getJson("/v1/drivers/{$driver->id}/profile")->assertOk();

    // Public-safe fields ARE present.
    $response->assertJsonPath('data.vehicle.make', 'Toyota');
    expect($response->json('data.vehicle.photos'))->not->toBeEmpty();

    // Private fields must NOT leak.
    $vehicle = $response->json('data.vehicle');
    expect($vehicle)->not->toHaveKey('plate_number');
    expect($vehicle)->not->toHaveKey('seat_count');
    expect($vehicle)->not->toHaveKey('id');
    expect($response->getContent())->not->toContain('SECRET-PLATE-123');
});
