<?php

declare(strict_types=1);

use App\Models\OtpCode;
use App\Models\User;
use App\Services\Otp\OtpSenderContract;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;

// These tests exercise OTP verification logic, NOT the rate limiter. The
// per-OTP attempt counter in OtpService is a distinct defense layer and is
// tested here; the 5/5min Laravel limiter is tested in OtpRateLimitTest.
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * Bind a spy sender and issue an OTP through the HTTP send endpoint so the
 * verify tests exercise the full cycle. Returns [$user, $plainCode].
 *
 * @return array{0: User, 1: string}
 */
function issueOtpForTest(): array
{
    $spy = new class implements OtpSenderContract
    {
        public ?string $lastCode = null;

        public function send(string $phone, string $code): void
        {
            $this->lastCode = $code;
        }
    };
    app()->instance(OtpSenderContract::class, $spy);

    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    test()
        ->withHeader('Idempotency-Key', 'issue-'.uniqid())
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    return [$user, $spy->lastCode];
}

it('verifies a correct code and marks the user phone-verified', function () {
    [$user, $code] = issueOtpForTest();

    $this->postJson('/v1/auth/verify-otp', ['code' => $code])
        ->assertNoContent();

    expect($user->fresh()->phone_verified_at)->not->toBeNull();
});

it('consumes the OTP row on a successful verify', function () {
    [$user, $code] = issueOtpForTest();

    $this->postJson('/v1/auth/verify-otp', ['code' => $code])
        ->assertNoContent();

    $row = OtpCode::where('user_id', $user->id)->firstOrFail();
    expect($row->consumed_at)->not->toBeNull();
});

it('is idempotent for an already phone-verified user (returns 204 regardless of code)', function () {
    $user = User::factory()->create(); // already phone-verified
    Sanctum::actingAs($user);

    $this->postJson('/v1/auth/verify-otp', ['code' => '000000'])
        ->assertNoContent();
});

it('returns 422 otp_invalid on a wrong code and increments attempts', function () {
    [$user, $code] = issueOtpForTest();

    $response = $this->postJson('/v1/auth/verify-otp', ['code' => '000000']);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'otp_invalid');
    expect($user->fresh()->phone_verified_at)->toBeNull();
    expect(OtpCode::where('user_id', $user->id)->first()->attempts)->toBe(1);
});

it('returns 422 otp_too_many_attempts after the attempt ceiling — even with the correct code', function () {
    [$user, $code] = issueOtpForTest();
    $max = (int) config('otp.max_attempts');

    // Burn through the wrong attempts.
    for ($i = 0; $i < $max; $i++) {
        $this->postJson('/v1/auth/verify-otp', ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'otp_invalid');
    }

    // The correct code is now locked out.
    $response = $this->postJson('/v1/auth/verify-otp', ['code' => $code]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'otp_too_many_attempts');
    expect($user->fresh()->phone_verified_at)->toBeNull();
});

it('returns 422 otp_expired when the OTP has expired', function () {
    [$user, $code] = issueOtpForTest();

    OtpCode::where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

    $response = $this->postJson('/v1/auth/verify-otp', ['code' => $code]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'otp_expired');
});

it('returns 404 otp_not_found when the user has no active OTP', function () {
    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/verify-otp', ['code' => '123456']);

    $response->assertStatus(404);
    $response->assertJsonPath('error.code', 'otp_not_found');
});

it('rejects a missing code with 422 validation_error', function () {
    [$user, $code] = issueOtpForTest();

    $response = $this->postJson('/v1/auth/verify-otp', []);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('rejects a non-numeric code with 422 validation_error', function () {
    [$user, $code] = issueOtpForTest();

    $response = $this->postJson('/v1/auth/verify-otp', ['code' => 'abcdef']);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('rejects a code of the wrong length with 422 validation_error', function () {
    [$user, $code] = issueOtpForTest();

    $response = $this->postJson('/v1/auth/verify-otp', ['code' => '12345']);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('does not let user B use user A\'s OTP', function () {
    // Alice gets an OTP.
    [$alice, $aliceCode] = issueOtpForTest();

    // Bob logs in separately.
    $bob = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($bob);

    // Bob tries Alice's code.
    $response = $this->postJson('/v1/auth/verify-otp', ['code' => $aliceCode]);

    // Bob has no active OTP of his own, so he gets not_found.
    $response->assertStatus(404);
    $response->assertJsonPath('error.code', 'otp_not_found');

    // Alice's OTP is unchanged: not consumed, attempts not incremented.
    $alicesRow = OtpCode::where('user_id', $alice->id)->firstOrFail();
    expect($alicesRow->consumed_at)->toBeNull();
    expect($alicesRow->attempts)->toBe(0);
});

it('returns 401 when unauthenticated', function () {
    $this->postJson('/v1/auth/verify-otp', ['code' => '123456'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
