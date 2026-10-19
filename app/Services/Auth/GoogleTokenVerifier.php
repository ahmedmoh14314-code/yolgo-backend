<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Verifies a raw Google ID token server-side.
 *
 * Implementations MUST validate the token's signature, audience (our OAuth
 * client ID), issuer and expiry, and MUST NOT log or persist the token.
 * Returns the verified claims, or null when the token cannot be trusted for
 * ANY reason (bad signature, wrong audience/issuer, expired, malformed).
 *
 * Bound to the real implementation in AppServiceProvider; swapped for a fake
 * in tests so the suite never touches the Google network.
 */
interface GoogleTokenVerifier
{
    public function verify(string $idToken): ?VerifiedGoogleUser;
}
