<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('returns the authenticated user with verification flags', function () {
    $user = User::factory()->phoneUnverified()->create([
        'first_name' => 'سارة',
        'last_name' => 'الحلبي',
        'email' => 'sara@example.com',
        'phone' => '+905388888888',
    ]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/v1/auth/me');

    $response->assertOk();
    $response->assertJsonPath('data.first_name', 'سارة');
    $response->assertJsonPath('data.last_name', 'الحلبي');
    $response->assertJsonPath('data.email', 'sara@example.com');
    $response->assertJsonPath('data.phone', '+905388888888');
    $response->assertJsonPath('data.email_verified', true);
    $response->assertJsonPath('data.phone_verified', false);
});

it('does not expose the password hash', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/v1/auth/me');

    $response->assertOk();
    $content = $response->getContent();
    expect($content)->not->toContain('$2y$');
    expect($response->json('data.password'))->toBeNull();
});

it('reports has_usable_password true for an email/password user', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.has_usable_password', true);
});

it('reports has_usable_password false for a Google-only user', function () {
    // The password column is NOT NULL and Google accounts carry a random
    // filler value, so a password-presence check would wrongly say true here.
    $user = User::factory()->googleUser()->create();
    Sanctum::actingAs($user);

    expect($user->password)->not->toBeNull();

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.has_usable_password', false);
});

it('reports has_usable_password true for an email user who later linked Google', function () {
    // GoogleAuthService only attaches google_id to an existing email account;
    // auth_provider stays 'email' and the chosen password still works.
    $user = User::factory()->create([
        'google_id' => 'google-1234567890',
        'auth_provider' => 'email',
    ]);
    Sanctum::actingAs($user);

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.has_usable_password', true);
});

it('adds has_usable_password without disturbing the existing user fields', function () {
    Sanctum::actingAs(User::factory()->driver()->create());

    $this->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'id', 'first_name', 'last_name', 'email', 'phone',
            'account_type', 'has_usable_password', 'email_verified',
            'phone_verified', 'profile_photo_url', 'can_publish',
            'driver_onboarding_step', 'created_at',
        ]]);
});

it('returns 401 when unauthenticated', function () {
    $this->getJson('/v1/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
