<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * The normalized, already-verified claims extracted from a trusted Google
 * ID token. Produced ONLY by a GoogleTokenVerifier after signature /
 * audience / issuer / expiry checks pass — never built from data the mobile
 * client sent directly.
 */
final class VerifiedGoogleUser
{
    public function __construct(
        public readonly string $sub,
        public readonly ?string $email,
        public readonly bool $emailVerified,
        public readonly ?string $name = null,
        public readonly ?string $givenName = null,
        public readonly ?string $familyName = null,
        public readonly ?string $picture = null,
    ) {}
}
