<?php

declare(strict_types=1);

namespace App\Services\Otp;

/**
 * No-op OTP sender. Used in tests (forced via phpunit.xml) and as a safe
 * default when OTP delivery must be disabled.
 *
 * Production MUST NOT use this driver.
 */
final class NullOtpSender implements OtpSenderContract
{
    public function send(string $phone, string $code): void
    {
        // Intentionally empty.
    }
}
