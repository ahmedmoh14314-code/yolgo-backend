<?php

declare(strict_types=1);

use App\Models\DeviceToken;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('registers a new device token (201)', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $token = 'fcm_token_aaaa1111bbbb2222';

    $response = $this->postJson('/v1/me/devices', [
        'token' => $token,
        'platform' => 'android',
        'app_version' => '1.0.0',
    ]);

    $response->assertStatus(201);
    $response->assertJsonPath('data.platform', 'android');

    $this->assertDatabaseHas('device_tokens', [
        'token' => $token,
        'user_id' => $user->id,
        'platform' => 'android',
        'app_version' => '1.0.0',
    ]);
});

it('refreshes last_seen_at when re-posting the same token (200, idempotent)', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $token = 'fcm_token_existing';

    DeviceToken::create([
        'user_id' => $user->id,
        'token' => $token,
        'platform' => 'ios',
        'last_seen_at' => now()->subDays(7),
    ]);

    $before = DeviceToken::where('token', $token)->first()->last_seen_at;

    $response = $this->postJson('/v1/me/devices', [
        'token' => $token,
        'platform' => 'ios',
    ]);

    $response->assertStatus(200);
    expect(DeviceToken::where('token', $token)->count())->toBe(1);

    $after = DeviceToken::where('token', $token)->first()->last_seen_at;
    expect($after->greaterThan($before))->toBeTrue();
});

it('transfers ownership when a different user registers the same token', function () {
    // Same physical device, user A signs out and user B signs in.
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $token = 'fcm_token_shared_device';

    DeviceToken::create([
        'user_id' => $userA->id,
        'token' => $token,
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    Sanctum::actingAs($userB);

    $response = $this->postJson('/v1/me/devices', [
        'token' => $token,
        'platform' => 'android',
    ]);

    $response->assertOk();

    $this->assertDatabaseHas('device_tokens', [
        'token' => $token,
        'user_id' => $userB->id,
    ]);
    $this->assertDatabaseMissing('device_tokens', [
        'token' => $token,
        'user_id' => $userA->id,
    ]);
});

it('rejects invalid platform with 422', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/v1/me/devices', [
        'token' => 'fcm_token_xxxx',
        'platform' => 'windows',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    $response->assertJsonPath('error.details.0.field', 'platform');
});

it('rejects missing token with 422', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/v1/me/devices', [
        'platform' => 'android',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    $response->assertJsonPath('error.details.0.field', 'token');
});

it('unregisters a token the caller owns (204)', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $token = 'fcm_token_to_remove';

    DeviceToken::create([
        'user_id' => $user->id,
        'token' => $token,
        'platform' => 'ios',
        'last_seen_at' => now(),
    ]);

    $response = $this->deleteJson('/v1/me/devices', ['token' => $token]);

    $response->assertNoContent();
    $this->assertDatabaseMissing('device_tokens', ['token' => $token]);
});

it('does not delete a token owned by another user (silent 204)', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $token = 'fcm_token_owned_by_owner';

    DeviceToken::create([
        'user_id' => $owner->id,
        'token' => $token,
        'platform' => 'ios',
        'last_seen_at' => now(),
    ]);

    Sanctum::actingAs($stranger);

    $response = $this->deleteJson('/v1/me/devices', ['token' => $token]);

    // Returns 204 to avoid leaking which tokens exist; row stays put.
    $response->assertNoContent();
    $this->assertDatabaseHas('device_tokens', [
        'token' => $token,
        'user_id' => $owner->id,
    ]);
});

it('returns 204 when unregistering a token that was never registered (idempotent)', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->deleteJson('/v1/me/devices', [
        'token' => 'fcm_token_never_existed',
    ]);

    $response->assertNoContent();
});

it('rejects unauthenticated callers on register with 401', function () {
    $response = $this->postJson('/v1/me/devices', [
        'token' => 'fcm_token_anon',
        'platform' => 'android',
    ]);

    $response->assertStatus(401);
});

it('rejects unauthenticated callers on unregister with 401', function () {
    $response = $this->deleteJson('/v1/me/devices', [
        'token' => 'fcm_token_anon',
    ]);

    $response->assertStatus(401);
});

it('cascade-deletes device_tokens when a user is deleted', function () {
    $user = User::factory()->create();
    DeviceToken::create([
        'user_id' => $user->id,
        'token' => 'fcm_token_cascade_check',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    $user->delete();

    $this->assertDatabaseMissing('device_tokens', [
        'token' => 'fcm_token_cascade_check',
    ]);
});
