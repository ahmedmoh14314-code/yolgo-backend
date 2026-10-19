<?php

declare(strict_types=1);

namespace App\Services\Otp;

use Illuminate\Support\Facades\Log;

/**
 * Writes the OTP code to the Laravel log under a clearly marked prefix.
 *
 * LOCAL DEVELOPMENT ONLY. This driver writes the plaintext code to
 * laravel.log and must never be enabled in production — see the
 * release-readiness checklist.
 */
final class LogOtpSender implements OtpSenderContract
{
    public function send(string $phone, string $code): void
    {
        Log::info("[DEV OTP] phone={$phone} code={$code}");
    }
}
