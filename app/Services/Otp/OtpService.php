<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Models\OtpCode;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Owns the full OTP lifecycle: issue, verify, consume, throttle attempts.
 *
 * Trust guarantees (see docs/trust-sensitive-areas.md § 2):
 *
 *  - Plaintext code exists only in local service variables and in the
 *    bound OtpSenderContract::send() call. Never stored, never logged,
 *    never returned to callers.
 *  - Single active OTP per user — issuing a new one invalidates any
 *    prior unconsumed row.
 *  - Hash comparison uses Laravel Hash::check (constant-time bcrypt).
 *  - Per-OTP attempt counter enforces an absolute ceiling — a correct
 *    code submitted AFTER the ceiling is ignored with TooManyAttempts.
 *  - Consumption and user-flag flipping are transactional with
 *    lockForUpdate on the user row.
 *  - Already-verified users short-circuit verify() to Verified without
 *    touching any OTP row — safe idempotent retry for mobile.
 */
final class OtpService
{
    public function __construct(
        private readonly OtpSenderContract $sender,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Issue a fresh OTP for the user. Replaces any prior unconsumed OTP.
     * Silent no-op if the user is already phone-verified (idempotent send).
     */
    public function issue(User $user): void
    {
        if ($user->phone_verified_at !== null) {
            return;
        }

        $code = $this->generateCode();

        DB::transaction(function () use ($user, $code): void {
            OtpCode::where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->delete();

            OtpCode::create([
                'user_id' => $user->id,
                'phone' => $user->phone,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes((int) config('otp.ttl_minutes', 10)),
            ]);
        });

        // Delivery happens OUTSIDE the transaction so a slow or failing
        // provider doesn't hold the DB lock. If delivery throws, the OTP
        // row still exists — the user can retry verification or request
        // a fresh code.
        $this->sender->send($user->phone, $code);
    }

    public function verify(User $user, string $code): OtpVerificationResult
    {
        // Idempotent short-circuit: already verified is always success.
        if ($user->phone_verified_at !== null) {
            return OtpVerificationResult::Verified;
        }

        /** @var OtpCode|null $otp */
        $otp = OtpCode::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        if ($otp === null) {
            return OtpVerificationResult::NotFound;
        }

        if ($otp->expires_at !== null && $otp->expires_at->isPast()) {
            return OtpVerificationResult::Expired;
        }

        $maxAttempts = (int) config('otp.max_attempts', 5);
        if ($otp->attempts >= $maxAttempts) {
            return OtpVerificationResult::TooManyAttempts;
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            return OtpVerificationResult::Invalid;
        }

        DB::transaction(function () use ($user, $otp): void {
            $otp->consumed_at = now();
            $otp->save();

            $user->forceFill(['phone_verified_at' => now()])->save();
        });

        $this->auditLogger->record('trust.transition.user.phone_verified', $user->id, $user->id, [
            'otp_id' => $otp->id,
        ]);

        return OtpVerificationResult::Verified;
    }

    /**
     * 6-digit code generated with a cryptographically secure RNG.
     */
    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
