<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
});

it('lets an unverified user change their email and sends a fresh verification', function () {
    $user = User::factory()->emailUnverified()->create(['email' => 'old@demo.test']);
    Sanctum::actingAs($user);

    $response = $this->patchJson('/v1/auth/me/email', ['email' => 'new@demo.test']);

    $response->assertOk()
        ->assertJsonPath('data.email', 'new@demo.test');

    $user->refresh();
    expect($user->email)->toBe('new@demo.test');
    expect($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('normalizes and lowercases the incoming email', function () {
    $user = User::factory()->emailUnverified()->create(['email' => 'old@demo.test']);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/email', ['email' => '  NEW@Demo.TEST  '])
        ->assertOk();

    expect($user->fresh()->email)->toBe('new@demo.test');
});

it('rejects change when the user has already verified', function () {
    $user = User::factory()->create(['email' => 'me@demo.test']); // factory default = verified
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/email', ['email' => 'new@demo.test'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    expect($user->fresh()->email)->toBe('me@demo.test');
    Notification::assertNothingSent();
});

it('rejects when the new email is the same as the current', function () {
    $user = User::factory()->emailUnverified()->create(['email' => 'me@demo.test']);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/email', ['email' => 'me@demo.test'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    Notification::assertNothingSent();
});

it('rejects when the email is already taken by another user', function () {
    User::factory()->create(['email' => 'taken@demo.test']);
    $user = User::factory()->emailUnverified()->create(['email' => 'me@demo.test']);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/email', ['email' => 'taken@demo.test'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');

    expect($user->fresh()->email)->toBe('me@demo.test');
    Notification::assertNothingSent();
});

it('rejects invalid email format', function () {
    $user = User::factory()->emailUnverified()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/email', ['email' => 'not-an-email'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});

it('requires authentication', function () {
    $this->patchJson('/v1/auth/me/email', ['email' => 'new@demo.test'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('throttles more than one change per minute per user', function () {
    $user = User::factory()->emailUnverified()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/email', ['email' => 'a@demo.test'])
        ->assertOk();

    // Second attempt in the same minute — throttle kicks in.
    $this->patchJson('/v1/auth/me/email', ['email' => 'b@demo.test'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
});
