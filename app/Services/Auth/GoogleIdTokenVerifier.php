<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Google\Auth\AccessToken;

/**
 * Production GoogleTokenVerifier backed by google/auth's AccessToken::verify,
 * which checks the token signature against Google's federated certs, the
 * audience (our OAuth client ID), and expiry, returning false on any failure
 * (it never throws by default). We additionally pin the issuer to Google's
 * two valid forms.
 *
 * This class is only instantiated at runtime (resolved from the container on
 * the /auth/google route); tests bind a fake verifier instead, so the suite
 * never reaches google/auth or the network.
 */
final class GoogleIdTokenVerifier implements GoogleTokenVerifier
{
    /** @var list<string> */
    private const VALID_ISSUERS = [
        'https://accounts.google.com',
        'accounts.google.com',
    ];

    public function __construct(
        private readonly string $clientId,
        private readonly ?AccessToken $accessToken = null,
    ) {}

    public function verify(string $idToken): ?VerifiedGoogleUser
    {
        // Never verify against an empty audience — a misconfigured client id
        // must fail closed, not accept tokens for any audience.
        if ($this->clientId === '') {
            return null;
        }

        $verifier = $this->accessToken ?? new AccessToken;

        /** @var array<string, mixed>|false $payload */
        $payload = $verifier->verify($idToken, ['audience' => $this->clientId]);

        if (! is_array($payload)) {
            return null;
        }

        $issuer = (string) ($payload['iss'] ?? '');
        if (! in_array($issuer, self::VALID_ISSUERS, true)) {
            return null;
        }

        $sub = (string) ($payload['sub'] ?? '');
        if ($sub === '') {
            return null;
        }

        // Google sends email_verified as a real boolean, but be defensive
        // about the historical string "true".
        $emailVerified = ($payload['email_verified'] ?? false) === true
            || ($payload['email_verified'] ?? null) === 'true';

        return new VerifiedGoogleUser(
            sub: $sub,
            email: isset($payload['email']) ? (string) $payload['email'] : null,
            emailVerified: $emailVerified,
            name: isset($payload['name']) ? (string) $payload['name'] : null,
            givenName: isset($payload['given_name']) ? (string) $payload['given_name'] : null,
            familyName: isset($payload['family_name']) ? (string) $payload['family_name'] : null,
            picture: isset($payload['picture']) ? (string) $payload['picture'] : null,
        );
    }
}
