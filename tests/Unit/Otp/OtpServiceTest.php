<?php

declare(strict_types=1);

use App\Models\OtpCode;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Otp\OtpSenderContract;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpVerificationResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/**
 * A test double that records the last (phone, code) it was asked to send.
 * Lets us verify the service passed the plaintext code to the driver.
 */
function fakeSender(): OtpSenderContract
{
    return new class implements OtpSenderContract
    {
        public ?string $lastPhone = null;

        public ?string $lastCode = null;

        public int $callCount = 0;

        public function send(string $phone, string $code): void
        {
            $this->lastPhone = $phone;
            $this->lastCode = $code;
            $this->callCount++;
        }
    };
}

it('issue generates a 6-digit numeric code', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);

    expect($sender->lastCode)
        ->toBeString()
        ->toMatch('/^\d{6}$/');
});

it('issue stores a hashed code, not the plaintext', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);

    $row = OtpCode::where('user_id', $user->id)->firstOrFail();
    expect($row->code_hash)->not->toBe($sender->lastCode);
    expect(Hash::check($sender->lastCode, $row->code_hash))->toBeTrue();
});

it('issue invalidates prior unconsumed OTP rows for the same user', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);
    $service->issue($user);

    $activeRows = OtpCode::where('user_id', $user->id)->whereNull('consumed_at')->count();
    expect($activeRows)->toBe(1);
});

it('issue calls the sender exactly once with the user phone and plaintext code', function () {
    $user = User::factory()->phoneUnverified()->create(['phone' => '+963912345678']);
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);

    expect($sender->callCount)->toBe(1);
    expect($sender->lastPhone)->toBe('+963912345678');
});

it('verify with correct code returns Verified and marks the user phone-verified', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);
    $result = $service->verify($user, $sender->lastCode);

    expect($result)->toBe(OtpVerificationResult::Verified);
    expect($user->fresh()->phone_verified_at)->not->toBeNull();
    expect(OtpCode::where('user_id', $user->id)->whereNotNull('consumed_at')->count())->toBe(1);
});

it('verify with wrong code returns Invalid and increments attempts', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);
    $result = $service->verify($user, '000000');

    expect($result)->toBe(OtpVerificationResult::Invalid);
    expect($user->fresh()->phone_verified_at)->toBeNull();
    expect(OtpCode::where('user_id', $user->id)->first()->attempts)->toBe(1);
});

it('verify returns TooManyAttempts after max attempts are consumed', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);

    $max = (int) config('otp.max_attempts');

    // Burn through the allowed wrong attempts.
    for ($i = 0; $i < $max; $i++) {
        expect($service->verify($user, '000000'))->toBe(OtpVerificationResult::Invalid);
    }

    // The next attempt is blocked even with the CORRECT code.
    expect($service->verify($user, $sender->lastCode))->toBe(OtpVerificationResult::TooManyAttempts);
    expect($user->fresh()->phone_verified_at)->toBeNull();
});

it('verify returns Expired when the row is past its expires_at', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    $service->issue($user);

    // Force-expire the row.
    OtpCode::where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

    $result = $service->verify($user, $sender->lastCode);

    expect($result)->toBe(OtpVerificationResult::Expired);
    expect($user->fresh()->phone_verified_at)->toBeNull();
});

it('verify returns NotFound when no active OTP exists', function () {
    $user = User::factory()->phoneUnverified()->create();
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    // Never issued.
    $result = $service->verify($user, '123456');

    expect($result)->toBe(OtpVerificationResult::NotFound);
});

it('verify is idempotent for an already phone-verified user', function () {
    $user = User::factory()->create(); // factory marks phone_verified_at
    $sender = fakeSender();
    $service = new OtpService($sender, new AuditLogger);

    // No OTP ever issued. Should still return Verified (short-circuit).
    expect($service->verify($user, '999999'))->toBe(OtpVerificationResult::Verified);
});
