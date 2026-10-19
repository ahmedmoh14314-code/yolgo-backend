<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

it('dispatches a verify-email notification to an unverified user', function () {
    Notification::fake();

    $user = User::factory()->emailUnverified()->create();
    Sanctum::actingAs($user);

    $this->postJson('/v1/auth/send-email-verification')
        ->assertNoContent();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('is idempotent for an already-verified user (no notification, 204)', function () {
    Notification::fake();

    $user = User::factory()->create(); // default factory marks email verified
    Sanctum::actingAs($user);

    $this->postJson('/v1/auth/send-email-verification')
        ->assertNoContent();

    Notification::assertNothingSent();
});

it('requires authentication', function () {
    $this->postJson('/v1/auth/send-email-verification')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('throttles more than one send per minute per user', function () {
    Notification::fake();

    $user = User::factory()->emailUnverified()->create();
    Sanctum::actingAs($user);

    $this->postJson('/v1/auth/send-email-verification')->assertNoContent();

    $response = $this->postJson('/v1/auth/send-email-verification');

    $response->assertStatus(429);
    $response->assertJsonPath('error.code', 'rate_limited');
});
