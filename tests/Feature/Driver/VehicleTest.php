<?php

declare(strict_types=1);

use App\Http\Requests\Driver\UpsertVehicleRequest;
use App\Models\User;
use App\Models\Vehicle;
use Laravel\Sanctum\Sanctum;

it('creates a vehicle when the user has none', function () {
    $user = User::factory()->driver()->create();
    Sanctum::actingAs($user);

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'فضي',
        'plate_number' => 'دمشق 123456',
        'seat_count' => 4,
        'year' => 2020,
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.make', 'تويوتا');
    $response->assertJsonPath('data.seat_count', 4);
    $response->assertJsonPath('data.year', 2020);

    expect(Vehicle::where('user_id', $user->id)->count())->toBe(1);
});

it('replaces the existing vehicle on a second PUT', function () {
    $user = User::factory()->driver()->create();
    Vehicle::factory()->for($user)->create(['make' => 'كيا']);
    Sanctum::actingAs($user);

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'هيونداي',
        'model' => 'سوناتا',
        'color' => 'أسود',
        'plate_number' => 'حلب 654321',
        'seat_count' => 3,
    ]);

    // Update = 200 (Laravel returns 201 only when wasRecentlyCreated).
    $response->assertOk();
    $response->assertJsonPath('data.make', 'هيونداي');
    expect(Vehicle::where('user_id', $user->id)->count())->toBe(1);
    expect(Vehicle::where('user_id', $user->id)->first()->make)->toBe('هيونداي');
});

it('rejects seat_count above 8', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'هايس',
        'color' => 'أبيض',
        'plate_number' => '123',
        'seat_count' => 9,
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('seat_count');
});

it('rejects seat_count below 1', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'أبيض',
        'plate_number' => '123',
        'seat_count' => 0,
    ]);

    $response->assertStatus(422);
});

it('accepts plate_number as optional (nullable)', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'أبيض',
        'seat_count' => 4,
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.plate_number', null);
});

it('accepts year as optional (nullable)', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'أبيض',
        'seat_count' => 4,
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.year', null);
});

it('rejects missing required fields', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->putJson('/v1/driver/vehicle', []);

    $response->assertStatus(422);
    $fields = collect($response->json('error.details'))->pluck('field');
    expect($fields)->toContain('make');
    expect($fields)->toContain('model');
    expect($fields)->toContain('color');
    expect($fields)->toContain('seat_count');
});

it('accepts wifi and usb_charger as vehicle features', function () {
    // The mobile driver-onboarding form has always offered these two chips.
    // Until they were allowlisted here the client had to strip them before
    // sending, so the driver's choice was silently discarded.
    $user = User::factory()->driver()->create();
    Sanctum::actingAs($user);

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'فضي',
        'seat_count' => 4,
        'features' => ['wifi', 'usb_charger'],
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.features', ['wifi', 'usb_charger']);

    expect(Vehicle::where('user_id', $user->id)->first()->features)
        ->toBe(['wifi', 'usb_charger']);
});

it('accepts every allowlisted feature at once', function () {
    // Guards the `max:count(ALLOWED_FEATURES)` rule: it must grow with the
    // list, otherwise selecting all features would start failing the moment
    // a new one is added.
    $user = User::factory()->driver()->create();
    Sanctum::actingAs($user);

    $all = UpsertVehicleRequest::ALLOWED_FEATURES;

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'فضي',
        'seat_count' => 4,
        'features' => $all,
    ]);

    $response->assertCreated();
    expect(Vehicle::where('user_id', $user->id)->first()->features)->toBe($all);
});

it('still rejects a feature that is not allowlisted', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'تويوتا',
        'model' => 'كامري',
        'color' => 'فضي',
        'seat_count' => 4,
        'features' => ['wifi', 'ejector_seat'],
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('returns 401 when unauthenticated', function () {
    $this->putJson('/v1/driver/vehicle', ['make' => 'test'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
