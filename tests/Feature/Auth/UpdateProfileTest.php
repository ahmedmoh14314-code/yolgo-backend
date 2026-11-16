<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
});

it('updates name and phone without touching email or sending any verification', function () {
    $user = User::factory()->create([
        'first_name' => 'قديم',
        'last_name' => 'قديم',
        'phone' => '+905311111111',
    ]); // factory default = verified
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', [
        'first_name' => 'جديد',
        'last_name' => 'جديد2',
        'phone' => '+905322222222',
    ])->assertOk()
        ->assertJsonPath('data.email_changed', false);

    $fresh = $user->fresh();
    expect($fresh->first_name)->toBe('جديد');
    expect($fresh->last_name)->toBe('جديد2');
    expect($fresh->phone)->toBe('+905322222222');
    expect($fresh->phone_verified_at)->toBeNull();      // phone change resets phone verification
    expect($fresh->email_verified_at)->not->toBeNull(); // email untouched → still verified
    Notification::assertNothingSent();
});

it('lets an UNVERIFIED user change their email via updateMe and sends a fresh verification', function () {
    $user = User::factory()->emailUnverified()->create(['email' => 'old@demo.test']);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['email' => 'new@demo.test'])
        ->assertOk()
        ->assertJsonPath('data.email_changed', true);

    $fresh = $user->fresh();
    expect($fresh->email)->toBe('new@demo.test');
    expect($fresh->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('lets an UNVERIFIED user change name and email together — persists both and sends a link', function () {
    $user = User::factory()->emailUnverified()->create([
        'first_name' => 'قديم',
        'email' => 'old@demo.test',
    ]);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', [
        'first_name' => 'جديد',
        'email' => 'new@demo.test',
    ])->assertOk()
        ->assertJsonPath('data.email_changed', true);

    $fresh = $user->fresh();
    expect($fresh->first_name)->toBe('جديد');
    expect($fresh->email)->toBe('new@demo.test');
    expect($fresh->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects an email change for a VERIFIED user with 409 and keeps them verified', function () {
    $user = User::factory()->create(['email' => 'me@demo.test']); // verified
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['email' => 'new@demo.test'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    $fresh = $user->fresh();
    expect($fresh->email)->toBe('me@demo.test');
    expect($fresh->email_verified_at)->not->toBeNull();
    Notification::assertNothingSent();
});

it('aborts the whole update atomically when a verified user changes name AND email together', function () {
    $user = User::factory()->create([
        'first_name' => 'قديم',
        'email' => 'me@demo.test',
    ]); // verified
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', [
        'first_name' => 'جديد',
        'email' => 'new@demo.test',
    ])->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict');

    $fresh = $user->fresh();
    expect($fresh->first_name)->toBe('قديم'); // name NOT persisted — atomic abort
    expect($fresh->email)->toBe('me@demo.test');
    Notification::assertNothingSent();
});

it('treats the unchanged email (case-insensitive) as a no-op so a verified user can still edit other fields', function () {
    $user = User::factory()->create([
        'first_name' => 'قديم',
        'email' => 'me@demo.test',
    ]); // verified
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', [
        'first_name' => 'جديد',
        'email' => 'ME@Demo.TEST', // same address, different case
    ])->assertOk()
        ->assertJsonPath('data.email_changed', false);

    $fresh = $user->fresh();
    expect($fresh->first_name)->toBe('جديد');
    expect($fresh->email)->toBe('me@demo.test');
    expect($fresh->email_verified_at)->not->toBeNull();
    Notification::assertNothingSent();
});

it('rejects an email already taken by another user with 422', function () {
    User::factory()->create(['email' => 'taken@demo.test']);
    $user = User::factory()->emailUnverified()->create(['email' => 'me@demo.test']);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['email' => 'taken@demo.test'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');

    expect($user->fresh()->email)->toBe('me@demo.test');
    Notification::assertNothingSent();
});

it('throttles more than one email change per minute via updateMe', function () {
    $user = User::factory()->emailUnverified()->create(['email' => 'a@demo.test']);
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['email' => 'b@demo.test'])->assertOk();

    // Second email change within the minute is rate-limited (same cap as the
    // dedicated /me/email endpoint), closing the verification-email spam vector.
    $this->patchJson('/v1/auth/me', ['email' => 'c@demo.test'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
});

it('does NOT throttle name/phone-only updates', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['first_name' => 'أ'])->assertOk();
    $this->patchJson('/v1/auth/me', ['first_name' => 'ب'])->assertOk();
    $this->patchJson('/v1/auth/me', ['first_name' => 'ج'])->assertOk();

    expect($user->fresh()->first_name)->toBe('ج');
});

it('requires authentication', function () {
    $this->patchJson('/v1/auth/me', ['first_name' => 'X'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
