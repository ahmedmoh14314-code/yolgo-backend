<?php

declare(strict_types=1);
use phpseclib3\Crypt\RSA;

/**
 * Guards the runtime dependency that Google ID-token verification needs.
 *
 * google/auth verifies RS256-signed Google ID tokens (used by
 * GoogleIdTokenVerifier) via phpseclib v3, but only *suggests* it — it is not
 * a hard composer dependency. Without it, AccessToken::verify() throws
 * "Please require phpseclib/phpseclib v3 to use this utility" and
 * POST /v1/auth/google 500s in production (it slips past tests because they
 * fake the verifier). This is a pure class-presence check — no Google
 * network, no database.
 */
it('has phpseclib v3 available for Google RS256 id-token verification', function () {
    expect(class_exists(RSA::class))->toBeTrue();
});
