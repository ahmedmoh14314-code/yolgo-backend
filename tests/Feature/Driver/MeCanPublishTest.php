<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Vehicle;
use Laravel\Sanctum\Sanctum;

it('/me includes can_publish=true when all requirements are met', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create();
    Sanctum::actingAs($user);

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.can_publish', true);
});

it('/me includes can_publish=true for a phone-UNVERIFIED driver (phone OTP not required in v1)', function () {
    // MVP guarantee: WhatsApp/phone OTP is disabled for v1, so a driver who
    // has never verified their phone must still be able to publish as long as
    // email + photo + vehicle (with photo) are present. If phone verification
    // is ever re-added as a publish blocker, this test must be revisited.
    $user = User::factory()->driver()->phoneUnverified()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create();
    Sanctum::actingAs($user);

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.phone_verified', false)
        ->assertJsonPath('data.can_publish', true);
});

it('/me includes can_publish=false when requirements are missing', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Sanctum::actingAs($user);

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.can_publish', false);
});

it('/me includes profile_photo_url when photo is set', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'profile-photos/1_abc.jpg']);
    Sanctum::actingAs($user);

    $response = $this->getJson('/v1/auth/me');

    $response->assertOk();
    expect($response->json('data.profile_photo_url'))->toBeString()->not->toBeEmpty();
});

it('/me returns profile_photo_url as null when no photo', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Sanctum::actingAs($user);

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.profile_photo_url', null);
});
