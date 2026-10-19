<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * The base64 JSON transport on /driver/profile/photo and /driver/vehicle/photo
 * is a dev-only fallback because RN 0.85's OkHttp streams multipart with
 * chunked transfer encoding that PHP's artisan serve rejects. These tests
 * cover the fallback path specifically — multipart path is covered by
 * PhotoUploadTest and DriverGuardTest.
 */
function onePixelPngBinary(): string
{
    return (string) base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
        strict: true,
    );
}

it('driver uploads a profile photo via base64 JSON', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => base64_encode(onePixelPngBinary()),
        'photo_name' => 'profile.png',
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['data' => ['profile_photo_url']]);

    $driver->refresh();
    expect($driver->profile_photo_path)->not->toBeNull();
    expect($driver->profile_photo_path)->toStartWith("profile-photos/{$driver->id}/");
    Storage::disk('public')->assertExists($driver->profile_photo_path);
});

it('driver uploads a vehicle photo via base64 JSON', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    $vehicle = new Vehicle([
        'make' => 'Toyota', 'model' => 'Corolla', 'color' => 'white',
        'plate_number' => '123', 'seat_count' => 4, 'year' => 2020,
    ]);
    $vehicle->user_id = $driver->id;
    $vehicle->save();
    Sanctum::actingAs($driver);

    // Multi-photo endpoint (commit d3635e6): requires `kind` param.
    // Photos now go into the vehicle_photos table, not vehicles.photo_path.
    $response = $this->postJson('/v1/driver/vehicle/photos', [
        'kind' => 'exterior',
        'photo_base64' => base64_encode(onePixelPngBinary()),
        'photo_name' => 'vehicle.png',
    ]);

    $response->assertOk();
    expect($response->json('data.photos'))->not->toBeEmpty();
    expect($response->json('data.photos.0.url'))->not->toBeNull();
    expect($response->json('data.photos.0.kind'))->toBe('exterior');
});

it('rejects a base64 payload whose decoded binary exceeds 5 MB', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    // A 7 MB string of 'A' is valid base64 (length is a multiple of 4,
    // no padding) and decodes to ~5.25 MB — over the 5 MB cap. Built
    // directly with str_repeat (not base64_encode of a real 6 MB binary)
    // so the *test itself* stays cheap, and so the server rejects it on
    // the pre-decode size estimate WITHOUT ever decoding it into memory.
    $oversizedBase64 = str_repeat('A', 7 * 1024 * 1024);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => $oversizedBase64,
        'photo_name' => 'big.jpg',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))
        ->toContain('photo_base64');
});

it('rejects a base64 payload with a disallowed extension', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => base64_encode(onePixelPngBinary()),
        'photo_name' => 'malicious.exe',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))
        ->toContain('photo_name');
});

it('rejects base64 content that is not a real image despite an allowed extension', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => base64_encode('<?php echo "not an image";'),
        'photo_name' => 'profile.jpg',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))
        ->toContain('photo_base64');
});

it('stores base64 images with an extension derived from their content', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => base64_encode(onePixelPngBinary()),
        'photo_name' => 'profile.jpg',
    ]);

    $response->assertOk();

    $path = (string) $driver->fresh()->profile_photo_path;
    expect($path)->toEndWith('.png');
    Storage::disk('public')->assertExists($path);
});

it('rejects a malformed base64 string', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => 'not-valid-base64!!!@@@###',
        'photo_name' => 'profile.jpg',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('rejects when neither photo nor photo_base64 is provided', function () {
    Storage::fake('public');
    $driver = User::factory()->driver()->create();
    Sanctum::actingAs($driver);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_name' => 'profile.jpg',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('blocks riders from the base64 transport too', function () {
    Storage::fake('public');
    $rider = User::factory()->create(); // default account_type = rider
    Sanctum::actingAs($rider);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo_base64' => base64_encode(onePixelPngBinary()),
        'photo_name' => 'profile.png',
    ]);

    $response->assertStatus(403);
});
