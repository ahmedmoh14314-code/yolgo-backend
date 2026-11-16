<?php

declare(strict_types=1);

namespace App\Services\Otp;

/**
 * Pluggable OTP delivery abstraction.
 *
 * Rules (see .claude/rules/laravel-api.md § 9 and docs/trust-sensitive-areas.md § 2):
 *
 *  - Callers depend on this interface ONLY. They never import a concrete
 *    driver. The binding lives in AppServiceProvider::register() and is
 *    switched via config('otp.driver').
 *  - Concrete drivers MUST NOT leak provider-specific details (WhatsApp
 *    template IDs, n8n payload shapes, SMS carrier codes) into return
 *    values or exception messages. A driver swap must be a single-line
 *    config change — no caller code changes.
 *  - Drivers MUST NOT log or persist the plaintext code beyond what is
 *    strictly required for delivery. LogOtpSender is the one exception
 *    and is explicitly local-dev-only.
 */
interface OtpSenderContract
{
    /**
     * Deliver an OTP code to the given phone number.
     *
     * @param  string  $phone  E.164 Turkish mobile format (+905XXXXXXXXX).
     * @param  string  $code  Plaintext 6-digit code.
     *
     * @throws \RuntimeException If delivery fails in a way the caller should surface.
     */
    public function send(string $phone, string $code): void;
}
