<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Auth\GoogleTokenVerifier;
use App\Services\Auth\VerifiedGoogleUser;

/**
 * Test double for GoogleTokenVerifier: returns a pre-set result regardless of
 * the token string, so the suite never touches the Google network. Pass null
 * to simulate a token that fails verification (bad signature / wrong audience
 * / wrong issuer / expired).
 */
final class FakeGoogleTokenVerifier implements GoogleTokenVerifier
{
    public function __construct(
        private readonly ?VerifiedGoogleUser $result,
    ) {}

    public function verify(string $idToken): ?VerifiedGoogleUser
    {
        return $this->result;
    }
}
