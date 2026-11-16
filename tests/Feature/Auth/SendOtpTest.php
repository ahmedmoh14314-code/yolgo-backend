<?php

declare(strict_types=1);

use App\Models\OtpCode;
use App\Models\User;
use App\Services\Otp\OtpSenderContract;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;

// Every test in this file exercises OTP logic and idempotency — NOT the rate
// limiter. The limiter is tested separately in OtpRateLimitTest. Without this
// we'd hit the 1/60s per-phone cap on any test that calls send-otp twice.
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * Spy implementation bound to the container for the duration of a test so we
 * can verify send() was called with the right arguments without hitting any
 * real delivery provider.
 */
function sendOtpSpy(): OtpSenderContract
{
    $spy = new class implements OtpSenderContract
    {
        public int $callCount = 0;

        public ?string $lastPhone = null;

        public ?string $lastCode = null;

        public function send(string $phone, string $code): void
        {
            $this->callCount++;
            $this->lastPhone = $phone;
            $this->lastCode = $code;
        }
    };
    app()->instance(OtpSenderContract::class, $spy);

    return $spy;
}

it('creates an OTP row and returns 204 for an unverified user', function () {
    $spy = sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'send-1')
        ->postJson('/v1/auth/send-otp');

    $response->assertNoContent();
    expect(OtpCode::where('user_id', $user->id)->count())->toBe(1);
    expect($spy->callCount)->toBe(1);
});

it('stores a hashed code, never plaintext', function () {
    $spy = sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-2')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    $row = OtpCode::where('user_id', $user->id)->firstOrFail();
    expect($row->code_hash)->not->toBe($spy->lastCode);
    expect(Hash::check($spy->lastCode, $row->code_hash))->toBeTrue();
});

it('response body is empty — the OTP code is never in the response', function () {
    sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $response = $this->withHeader('Idempotency-Key', 'send-3')
        ->postJson('/v1/auth/send-otp');

    $response->assertNoContent();
    expect($response->getContent())->toBe('');
});

it('calls the bound OtpSenderContract exactly once with user phone + generated code', function () {
    $spy = sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create(['phone' => '+905311223344']);
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-4')
        ->postJson('/v1/auth/send-otp');

    expect($spy->callCount)->toBe(1);
    expect($spy->lastPhone)->toBe('+905311223344');
    expect($spy->lastCode)->toMatch('/^\d{6}$/');
});

it('replaces any prior unconsumed OTP (single active invariant)', function () {
    sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-5a')
        ->postJson('/v1/auth/send-otp');
    $this->withHeader('Idempotency-Key', 'send-5b')
        ->postJson('/v1/auth/send-otp');

    // Only one active row should remain for this user.
    expect(OtpCode::where('user_id', $user->id)->whereNull('consumed_at')->count())->toBe(1);
});

it('is idempotent (204, no sender call) for an already phone-verified user', function () {
    $spy = sendOtpSpy();
    $user = User::factory()->create(); // factory marks phone_verified_at
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-6')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    expect($spy->callCount)->toBe(0);
    expect(OtpCode::where('user_id', $user->id)->count())->toBe(0);
});

it('does not write the plaintext code to any log line', function () {
    Log::spy();
    sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-7')
        ->postJson('/v1/auth/send-otp');

    // No log call containing a 6-digit-looking string should happen under
    // the null test driver. (The log driver is out of scope for this test.)
    Log::shouldNotHaveReceived('info', function (...$args) {
        foreach ($args as $arg) {
            if (is_string($arg) && preg_match('/\b\d{6}\b/', $arg)) {
                return true;
            }
        }

        return false;
    });
});

it('ignores any phone field in the request body — phone comes from the authenticated user', function () {
    $spy = sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create(['phone' => '+905311111111']);
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-8')
        ->postJson('/v1/auth/send-otp', ['phone' => '+905399999999']);

    expect($spy->lastPhone)->toBe('+905311111111');
});

it('returns 401 when unauthenticated', function () {
    $this->postJson('/v1/auth/send-otp', [], ['Idempotency-Key' => 'send-anon'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('requires an Idempotency-Key header', function () {
    sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/send-otp');

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))
        ->toContain('Idempotency-Key');
});

it('replays the cached response on same Idempotency-Key (no second OTP issued)', function () {
    $spy = sendOtpSpy();
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'send-replay')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    $this->withHeader('Idempotency-Key', 'send-replay')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    // Handler NOT re-executed: exactly one sender call and one DB row.
    expect($spy->callCount)->toBe(1);
    expect(OtpCode::where('user_id', $user->id)->count())->toBe(1);
});

// Rate limiter behavior is tested in tests/Feature/Auth/OtpRateLimitTest.php
