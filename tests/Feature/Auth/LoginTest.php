<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('logs a user in with valid credentials', function () {
    User::factory()->create([
        'email' => 'login@example.com',
        'password' => Hash::make('correct-password'),
    ]);

    $response = $this->postJson('/v1/auth/login', [
        'email' => 'login@example.com',
        'password' => 'correct-password',
    ]);

    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [
            'token',
            'user' => ['id', 'email'],
        ],
    ]);
    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
});

it('rejects a wrong password with 401 unauthenticated', function () {
    User::factory()->create([
        'email' => 'login@example.com',
        'password' => Hash::make('correct-password'),
    ]);

    $response = $this->postJson('/v1/auth/login', [
        'email' => 'login@example.com',
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(401);
    $response->assertJsonPath('error.code', 'unauthenticated');
});

it('rejects an unknown email with 401 unauthenticated (no user enumeration)', function () {
    $response = $this->postJson('/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'whatever',
    ]);

    $response->assertStatus(401);
    $response->assertJsonPath('error.code', 'unauthenticated');
});

it('returns the same error shape for wrong password and unknown email', function () {
    User::factory()->create([
        'email' => 'real@example.com',
        'password' => Hash::make('real-password'),
    ]);

    $wrongPass = $this->postJson('/v1/auth/login', [
        'email' => 'real@example.com',
        'password' => 'wrong',
    ]);

    $unknown = $this->postJson('/v1/auth/login', [
        'email' => 'ghost@example.com',
        'password' => 'wrong',
    ]);

    expect($wrongPass->status())->toBe($unknown->status());
    expect($wrongPass->json('error.code'))->toBe($unknown->json('error.code'));
    expect($wrongPass->json('error.message'))->toBe($unknown->json('error.message'));
});

it('rejects a missing email with 422', function () {
    $response = $this->postJson('/v1/auth/login', [
        'password' => 'whatever',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('rejects a missing password with 422', function () {
    $response = $this->postJson('/v1/auth/login', [
        'email' => 'someone@example.com',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});
