<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('uploads a profile photo and returns the URL', function () {
    Storage::fake('public');

    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('face.jpg', 1024, 'image/jpeg'),
    ]);

    $response->assertOk();
    expect($response->json('data.profile_photo_url'))->toBeString()->not->toBeEmpty();
    expect($user->fresh()->profile_photo_path)->not->toBeNull();

    Storage::disk('public')->assertExists($user->fresh()->profile_photo_path);
});

it('replaces the old photo when a new one is uploaded', function () {
    Storage::fake('public');

    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Sanctum::actingAs($user);

    // Upload first photo.
    $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('first.jpg', 500, 'image/jpeg'),
    ])->assertOk();

    $firstPath = $user->fresh()->profile_photo_path;

    // Upload second photo.
    $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('second.jpg', 500, 'image/jpeg'),
    ])->assertOk();

    $secondPath = $user->fresh()->profile_photo_path;

    expect($secondPath)->not->toBe($firstPath);
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);
});

it('rejects a non-image file', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('document.pdf', 500, 'application/pdf'),
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('photo');
});

it('rejects a file larger than 5MB', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->postJson('/v1/driver/profile/photo', [
        'photo' => UploadedFile::fake()->create('huge.jpg', 6000, 'image/jpeg'),
    ]);

    $response->assertStatus(422);
});

it('rejects missing photo field', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->driver()->create());

    $response = $this->postJson('/v1/driver/profile/photo', []);

    $response->assertStatus(422);
});

it('returns 401 when unauthenticated', function () {
    $this->postJson('/v1/driver/profile/photo', [])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
