<?php

declare(strict_types=1);

namespace App\Services\Otp;

/**
 * Every verify() outcome. The controller maps these to HTTP responses —
 * keeping the service pure (no HTTP leakage) and the controller explicit
 * (no hidden error paths).
 */
enum OtpVerificationResult: string
{
    case Verified = 'verified';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case TooManyAttempts = 'too_many_attempts';
    case NotFound = 'not_found';
}
