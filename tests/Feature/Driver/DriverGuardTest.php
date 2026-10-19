<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('blocks rider from GET /driver/profile', function () {
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/driver/profile');
    $response->assertStatus(403);
});

it('allows driver to GET /driver/profile', function () {
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->getJson('/v1/driver/profile');
    $response->assertOk();
});

it('blocks rider from POST /driver/profile/photo', function () {
    Storage::fake('public');
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('face.jpg', 100, 'image/jpeg'),
    ]);
    $response->assertStatus(403);
});

it('blocks rider from PUT /driver/vehicle', function () {
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->putJson('/v1/driver/vehicle', [
        'make' => 'Toyota',
        'model' => 'Corolla',
        'color' => 'white',
        'plate_number' => '123',
        'seat_count' => 4,
        'year' => 2020,
    ]);
    $response->assertStatus(403);
});

it('blocks rider from POST /driver/vehicle/photo', function () {
    Storage::fake('public');
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $response = $this->postJson('/v1/driver/vehicle/photo', [
        'photo' => UploadedFile::fake()->create('car.jpg', 100, 'image/jpeg'),
    ]);
    $response->assertStatus(403);
});

it('allows driver to upload vehicle photo after vehicle exists', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $vehicle = new Vehicle(['make' => 'Toyota', 'model' => 'Corolla', 'color' => 'white', 'plate_number' => '123', 'seat_count' => 4, 'year' => 2020]);
    $vehicle->user_id = $driver->id;
    $vehicle->save();

    // Multi-photo endpoint (commit d3635e6): requires `kind` param.
    // Response now returns the full VehicleResource with photos[].
    $response = $this->postJson('/v1/driver/vehicle/photos', [
        'kind' => 'exterior',
        'photo' => UploadedFile::fake()->create('car.jpg', 100, 'image/jpeg'),
    ]);
    $response->assertOk();
    $response->assertJsonStructure(['data' => ['id', 'make', 'model', 'photos']]);
    expect($response->json('data.photos'))->not->toBeEmpty();
});

it('returns 409 when uploading vehicle photo before vehicle exists', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/vehicle/photos', [
        'kind' => 'exterior',
        'photo' => UploadedFile::fake()->create('car.jpg', 100, 'image/jpeg'),
    ]);
    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'state_conflict');
});

it('rider cannot publish even with complete data', function () {
    $rider = User::factory()->create([
        'email_verified_at' => now(),
        'phone_verified_at' => now(),
        'profile_photo_path' => 'photos/test.jpg',
    ]);
    $vehicle = new Vehicle(['make' => 'Toyota', 'model' => 'Corolla', 'color' => 'white', 'plate_number' => '123', 'seat_count' => 4, 'year' => 2020]);
    $vehicle->user_id = $rider->id;
    $vehicle->save();

    Sanctum::actingAs($rider);

    $response = $this->getJson('/v1/auth/me');
    $response->assertJsonPath('data.can_publish', false);
});
