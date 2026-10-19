<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

it('revokes the current token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    expect(PersonalAccessToken::count())->toBe(1);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/v1/auth/logout')
        ->assertNoContent();

    expect(PersonalAccessToken::count())->toBe(0);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/v1/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('does not revoke other tokens belonging to the same user', function () {
    $user = User::factory()->create();
    $tokenA = $user->createToken('phone-a')->plainTextToken;
    $tokenB = $user->createToken('phone-b')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$tokenA}")
        ->postJson('/v1/auth/logout')
        ->assertNoContent();

    $this->withHeader('Authorization', "Bearer {$tokenB}")
        ->getJson('/v1/auth/me')
        ->assertOk();
});

it('rejects unauthenticated logout with 401', function () {
    $this->postJson('/v1/auth/logout')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
