<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Laravel\Sanctum\Sanctum;

it('registers a rider with account_type=rider', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'سارة',
        'last_name' => 'حسن',
        'email' => 'sara@example.com',
        'phone' => '+905312345678',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.user.account_type', 'rider');
    $response->assertJsonPath('data.user.driver_onboarding_step', null);

    $user = User::where('email', 'sara@example.com')->firstOrFail();
    expect($user->account_type)->toBe('rider');
});

it('registers a driver with account_type=driver', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'driver',
        'first_name' => 'محمد',
        'last_name' => 'أحمد',
        'email' => 'driver@example.com',
        'phone' => '+905311111111',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.user.account_type', 'driver');
    $response->assertJsonPath('data.user.driver_onboarding_step', 'photo');

    $user = User::where('email', 'driver@example.com')->firstOrFail();
    expect($user->account_type)->toBe('driver');
});

it('rejects registration without account_type', function () {
    $response = $this->postJson('/v1/auth/register', [
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'noacctype@example.com',
        'phone' => '+905322222222',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('account_type');
});

it('rejects registration with invalid account_type', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'admin',
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'badtype@example.com',
        'phone' => '+905333333333',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('account_type');
});

it('prevents mass-assignment of account_type on existing user', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Sneaky',
        'last_name' => 'User',
        'email' => 'sneaky2@example.com',
        'phone' => '+905344444444',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'email_verified_at' => now()->toIso8601String(),
    ]);

    $response->assertCreated();
    $user = User::where('email', 'sneaky2@example.com')->firstOrFail();
    expect($user->account_type)->toBe('rider');
    expect($user->email_verified_at)->toBeNull();
});

it('computes driver_onboarding_step progression correctly', function () {
    $user = User::factory()->driver()->create();
    Sanctum::actingAs($user);

    // Step 1: no photo → 'photo'
    $response = $this->getJson('/v1/auth/me');
    $response->assertJsonPath('data.driver_onboarding_step', 'photo');

    // Step 2: add photo → 'vehicle'
    $user->forceFill(['profile_photo_path' => 'photos/test.jpg'])->save();
    $response = $this->getJson('/v1/auth/me');
    $response->assertJsonPath('data.driver_onboarding_step', 'vehicle');

    // Step 3: add vehicle without photo → 'car_photo'
    $vehicle = new Vehicle(['make' => 'Toyota', 'model' => 'Corolla', 'color' => 'white', 'plate_number' => '123', 'seat_count' => 4, 'year' => 2020]);
    $vehicle->user_id = $user->id;
    $vehicle->save();
    $user->unsetRelation('vehicle');
    $response = $this->getJson('/v1/auth/me');
    $response->assertJsonPath('data.driver_onboarding_step', 'car_photo');

    // Step 4: add vehicle photo → null (complete)
    $vehicle->photo_path = 'vehicle-photos/test.jpg';
    $vehicle->save();
    $user->unsetRelation('vehicle');
    $response = $this->getJson('/v1/auth/me');
    $response->assertJsonPath('data.driver_onboarding_step', null);
});

it('onboarding step becomes null after a vehicle_photos row (multi-photo path)', function () {
    // Regression: the mobile upload flow writes to the vehicle_photos
    // table (POST /v1/driver/vehicle/photos), NOT to the legacy
    // vehicles.photo_path column. Eligibility must recognize both.
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    $vehicle = new Vehicle(['make' => 'Toyota', 'model' => 'Corolla', 'color' => 'white', 'plate_number' => '123', 'seat_count' => 4, 'year' => 2020]);
    $vehicle->user_id = $user->id;
    $vehicle->save();
    Sanctum::actingAs($user);

    // With vehicle but no photos → 'car_photo'
    $this->getJson('/v1/auth/me')->assertJsonPath('data.driver_onboarding_step', 'car_photo');

    // After a vehicle_photos row is added (photo_path stays NULL) → null
    VehiclePhoto::create([
        'vehicle_id' => $vehicle->id,
        'kind' => 'exterior',
        'path' => 'vehicle-photos/1/abc.jpg',
    ]);
    $user->unsetRelation('vehicle');
    $this->getJson('/v1/auth/me')->assertJsonPath('data.driver_onboarding_step', null);
});

it('rider always has driver_onboarding_step = null', function () {
    $user = User::factory()->create();
    $user->refresh(); // reload DB defaults (account_type = 'rider')
    Sanctum::actingAs($user);

    $response = $this->getJson('/v1/auth/me');
    $response->assertJsonPath('data.driver_onboarding_step', null);
    $response->assertJsonPath('data.account_type', 'rider');
});

// ──────────────────────────────────────────────────
// Runtime account-type switch — PATCH /v1/auth/me/account-type
// ──────────────────────────────────────────────────

it('lets a rider switch to driver and starts onboarding at photo', function () {
    $user = User::factory()->create();
    $user->refresh();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver']);

    $response->assertOk();
    $response->assertJsonPath('data.account_type', 'driver');
    $response->assertJsonPath('data.driver_onboarding_step', 'photo');
    $response->assertJsonPath('data.can_publish', false);
    expect($user->fresh()->account_type)->toBe('driver');
});

it('switching to driver with a profile photo lands on the vehicle step', function () {
    $user = User::factory()->create(['profile_photo_path' => 'photos/me.jpg']);
    $user->refresh();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver'])
        ->assertOk()
        ->assertJsonPath('data.driver_onboarding_step', 'vehicle');
});

it('switching to driver reuses complete data and is immediately publishable', function () {
    // A returning driver: profile photo + vehicle + vehicle photo all
    // already exist (kept from a previous driver stint).
    $user = User::factory()->create(['profile_photo_path' => 'photos/me.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create();
    $user->refresh();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver'])
        ->assertOk()
        ->assertJsonPath('data.account_type', 'driver')
        ->assertJsonPath('data.driver_onboarding_step', null)
        ->assertJsonPath('data.can_publish', true);
});

it('lets a driver switch back to rider', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/me.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'rider']);

    $response->assertOk();
    $response->assertJsonPath('data.account_type', 'rider');
    $response->assertJsonPath('data.driver_onboarding_step', null);
    $response->assertJsonPath('data.can_publish', false);
    expect($user->fresh()->account_type)->toBe('rider');
});

it('switching to rider preserves vehicle, photos, and trips and archives the vehicle', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/me.jpg']);
    $vehicle = Vehicle::factory()->for($user)->withPhoto()->create();
    Trip::factory()->create([
        'driver_id' => $user->id,
        'status' => Trip::STATUS_PUBLISHED,
    ]);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'rider'])->assertOk();

    // Nothing is deleted.
    expect(Vehicle::where('user_id', $user->id)->exists())->toBeTrue();
    expect(VehiclePhoto::where('vehicle_id', $vehicle->id)->count())->toBe(1);
    expect(Trip::where('driver_id', $user->id)->count())->toBe(1);

    // The vehicle is soft-archived (row kept, marker set).
    expect($vehicle->fresh()->archived_at)->not->toBeNull();
});

it('switching rider->driver again un-archives and reuses the vehicle', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/me.jpg']);
    $vehicle = Vehicle::factory()->for($user)->withPhoto()->create();
    Sanctum::actingAs($user);

    // driver -> rider (archives) -> driver (un-archives + reuses)
    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'rider'])->assertOk();
    expect($vehicle->fresh()->archived_at)->not->toBeNull();

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver'])
        ->assertOk()
        ->assertJsonPath('data.driver_onboarding_step', null)
        ->assertJsonPath('data.can_publish', true);

    expect($vehicle->fresh()->archived_at)->toBeNull();
});

it('switching to the current type is an idempotent no-op', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/me.jpg']);
    $vehicle = Vehicle::factory()->for($user)->withPhoto()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver'])
        ->assertOk()
        ->assertJsonPath('data.account_type', 'driver');

    // A no-op must NOT archive the active vehicle.
    expect($vehicle->fresh()->archived_at)->toBeNull();
});

it('rejects an invalid account_type', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'admin'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});

it('rejects an account-type switch when unauthenticated', function () {
    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
