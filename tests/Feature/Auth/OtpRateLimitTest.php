<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Otp\OtpSenderContract;
use Laravel\Sanctum\Sanctum;

/**
 * Dedicated rate-limiter tests for the OTP endpoints. These tests leave the
 * Laravel ThrottleRequests middleware ENABLED — the other OTP test files
 * disable it so they can exercise the core logic in isolation.
 */
function bindNoopSenderForRateLimit(): void
{
    $noop = new class implements OtpSenderContract
    {
        public function send(string $phone, string $code): void
        {
            // no-op
        }
    };
    app()->instance(OtpSenderContract::class, $noop);
}

it('throttles the second send-otp within 60 seconds for the same phone', function () {
    bindNoopSenderForRateLimit();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'rl-send-1')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    // The second call within 60s must hit the otp-send limiter (1 per 60s
    // per phone) BEFORE reaching the handler or the idempotency middleware.
    $response = $this->withHeader('Idempotency-Key', 'rl-send-2')
        ->postJson('/v1/auth/send-otp');

    $response->assertStatus(429);
    $response->assertJsonPath('error.code', 'rate_limited');
});

it('throttles verify-otp after 5 attempts in 5 minutes for the same phone', function () {
    bindNoopSenderForRateLimit();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    // Issue an OTP so the verify endpoint has something to work against.
    // (Without an OTP the service would return NotFound 404, which is still
    // a legitimate handler response — but we want the limiter specifically.)
    $this->withHeader('Idempotency-Key', 'rl-issue')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    // The otp-verify limiter allows 5 attempts per 5 minutes per phone.
    // Five wrong guesses are still allowed by the limiter, though the OTP
    // service's own attempt counter will have flipped to TooManyAttempts.
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/v1/auth/verify-otp', ['code' => '000000']);
    }

    // The 6th call hits the Laravel rate limiter, not the service.
    $response = $this->postJson('/v1/auth/verify-otp', ['code' => '000000']);

    $response->assertStatus(429);
    $response->assertJsonPath('error.code', 'rate_limited');
});
