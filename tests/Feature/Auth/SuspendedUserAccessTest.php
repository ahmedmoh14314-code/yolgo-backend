<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Services\Auth\GoogleTokenVerifier;
use App\Services\Auth\VerifiedGoogleUser;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeGoogleTokenVerifier;

// Drop the auth throttle so this file can make several login/google calls.
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/** Mark a user suspended directly (bypasses the admin endpoint + token revoke). */
function markSuspended(User $user, ?DateTimeInterface $until = null): User
{
    $user->forceFill([
        'suspended_at' => now(),
        'suspended_until' => $until,
        'suspension_reason' => 'INTERNAL-REASON-XYZ',
        'suspension_note' => 'INTERNAL-NOTE-XYZ',
    ])->save();

    return $user;
}

// --- login gate ------------------------------------------------------------

it('still logs in a normal, non-suspended user', function () {
    User::factory()->create(['email' => 'ok@example.com', 'password' => Hash::make('correct-password')]);

    $this->postJson('/v1/auth/login', ['email' => 'ok@example.com', 'password' => 'correct-password'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'email', 'account_type']]]);
});

it('blocks a suspended user login with 403 account_suspended and leaks no reason/note', function () {
    $user = User::factory()->create(['email' => 'banned@example.com', 'password' => Hash::make('correct-password')]);
    markSuspended($user);

    $res = $this->postJson('/v1/auth/login', ['email' => 'banned@example.com', 'password' => 'correct-password'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'account_suspended');

    $blob = json_encode($res->json());
    expect($blob)->not->toContain('INTERNAL-REASON-XYZ')
        ->and($blob)->not->toContain('INTERNAL-NOTE-XYZ');
});

it('blocks a suspended user Google login with 403 account_suspended', function () {
    $user = User::factory()->create(['email' => 'g-banned@example.com']);
    markSuspended($user);

    app()->instance(GoogleTokenVerifier::class, new FakeGoogleTokenVerifier(new VerifiedGoogleUser(
        sub: 'sub-xyz', email: 'g-banned@example.com', emailVerified: true,
        name: 'G User', givenName: 'G', familyName: 'User',
    )));

    $this->postJson('/v1/auth/google', ['id_token' => 'x'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'account_suspended');
});

it('lets the user log in again once the suspension is lifted', function () {
    $user = User::factory()->create(['email' => 'lift@example.com', 'password' => Hash::make('correct-password')]);
    markSuspended($user);
    $this->postJson('/v1/auth/login', ['email' => 'lift@example.com', 'password' => 'correct-password'])->assertStatus(403);

    // Lift (clear columns, as unsuspend does).
    $user->forceFill([
        'suspended_at' => null, 'suspended_until' => null,
        'suspension_reason' => null, 'suspension_note' => null,
    ])->save();

    $this->postJson('/v1/auth/login', ['email' => 'lift@example.com', 'password' => 'correct-password'])->assertOk();
});

it('lets a user with a lapsed temporary suspension log in (lazy expiry)', function () {
    $user = User::factory()->create(['email' => 'lapsed@example.com', 'password' => Hash::make('correct-password')]);
    markSuspended($user, until: now()->subDay()); // suspended_until in the past

    $this->postJson('/v1/auth/login', ['email' => 'lapsed@example.com', 'password' => 'correct-password'])->assertOk();
});

// --- write-route backstop --------------------------------------------------

it('blocks a suspended user (surviving token) on a write route', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken; // token issued BEFORE suspension
    markSuspended($user); // direct mark — does NOT revoke the token

    // A write route → the not.suspended backstop returns 403 before the controller.
    $this->withToken($token)->patchJson('/v1/auth/me', ['first_name' => 'Hax'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'account_suspended');
});

it('still allows public read routes (no auth)', function () {
    Trip::factory()->create(['status' => Trip::STATUS_PUBLISHED, 'departure_at' => now()->addDays(3), 'available_seats' => 3]);
    $this->getJson('/v1/trips')->assertOk();
});

// --- no mobile exposure of suspension --------------------------------------

it('does not change the /v1/auth/me shape and exposes no suspension fields', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $res = $this->withToken($token)->getJson('/v1/auth/me')->assertOk();
    $data = $res->json('data');

    expect($data)->toHaveKey('can_publish')
        ->and($data)->not->toHaveKey('is_suspended')
        ->and($data)->not->toHaveKey('suspended_at')
        ->and($data)->not->toHaveKey('suspended_until')
        ->and($data)->not->toHaveKey('suspension')
        ->and($data)->not->toHaveKey('suspension_reason')
        ->and($data)->not->toHaveKey('suspension_note');
});

it('exposes no suspension fields on the public /v1/trips browse shape', function () {
    $driver = markSuspended(User::factory()->driver()->create());
    Trip::factory()->create([
        'driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED,
        'departure_at' => now()->addDays(2), 'available_seats' => 2,
    ]);

    $res = $this->getJson('/v1/trips')->assertOk();
    expect($res->json('data'))->not->toHaveCount(0);
    $blob = json_encode($res->json());
    expect($blob)->not->toContain('suspend')
        ->and($blob)->not->toContain('INTERNAL-REASON-XYZ')
        ->and($blob)->not->toContain('INTERNAL-NOTE-XYZ');
});

it('does not reveal a driver suspension state to another user via the public profile', function () {
    $driver = markSuspended(User::factory()->driver()->create());
    $viewer = User::factory()->create();
    $token = $viewer->createToken('mobile')->plainTextToken;

    $res = $this->withToken($token)->getJson("/v1/drivers/{$driver->id}/profile")->assertOk();
    $blob = json_encode($res->json());
    expect($blob)->not->toContain('suspend')
        ->and($blob)->not->toContain('INTERNAL-REASON-XYZ')
        ->and($blob)->not->toContain('INTERNAL-NOTE-XYZ');
});
