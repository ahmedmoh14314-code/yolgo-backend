<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Vehicle;
use Laravel\Sanctum\Sanctum;

it('returns the driver profile with user, vehicle, and eligibility', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    // withPhoto(): a car photo is now required to be publishable.
    Vehicle::factory()->for($user)->withPhoto()->create([
        'make' => 'كيا',
        'model' => 'ريو',
        'color' => 'أبيض',
        'plate_number' => '123456',
        'seat_count' => 4,
    ]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/v1/driver/profile');

    $response->assertOk();
    $response->assertJsonPath('data.user.first_name', $user->first_name);
    $response->assertJsonPath('data.vehicle.make', 'كيا');
    $response->assertJsonPath('data.vehicle.seat_count', 4);
    $response->assertJsonPath('data.can_publish', true);
    $response->assertJsonPath('data.publish_blockers', []);
});

it('returns null vehicle and blockers when vehicle is missing', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/v1/driver/profile');

    $response->assertOk();
    $response->assertJsonPath('data.vehicle', null);
    $response->assertJsonPath('data.can_publish', false);
    expect($response->json('data.publish_blockers'))->toContain('profile_photo_missing');
    expect($response->json('data.publish_blockers'))->toContain('vehicle_missing');
});

it('returns 401 when unauthenticated', function () {
    $this->getJson('/v1/driver/profile')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
