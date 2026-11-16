<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\InvalidGoogleTokenException;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Authenticates a user from a verified Google ID token: find by google_id,
 * else link by verified email, else create a new RIDER. The backend is the
 * source of truth — it never trusts client-supplied identity, only the
 * verifier's output.
 *
 * Locked rules:
 *  - New Google users are ALWAYS riders; driver requires the explicit
 *    role-switch feature. No driver onboarding is started.
 *  - Existing users' account_type / phone / password / profile / vehicle /
 *    trip data are NEVER mutated here (we only attach google_id if absent).
 *  - Email must be present AND Google-verified, or the login is rejected.
 */
final class GoogleAuthService
{
    public function __construct(
        private readonly GoogleTokenVerifier $verifier,
    ) {}

    public function authenticate(string $idToken): User
    {
        $google = $this->verifier->verify($idToken);

        if ($google === null) {
            throw new InvalidGoogleTokenException('Google token could not be verified.');
        }

        if ($google->email === null || $google->email === '' || ! $google->emailVerified) {
            throw new InvalidGoogleTokenException('Google account has no verified email.');
        }

        // 1) Known Google identity → log that user in. account_type untouched.
        $byGoogleId = User::where('google_id', $google->sub)->first();
        if ($byGoogleId !== null) {
            return $byGoogleId;
        }

        // 2) Verified email matches an existing account → link Google to it.
        //    Preserve EVERYTHING (account_type, phone, password, profile,
        //    vehicle/trip/onboarding data); only attach google_id if unset.
        $byEmail = User::where('email', $google->email)->first();
        if ($byEmail !== null) {
            if ($byEmail->google_id === null) {
                $byEmail->google_id = $google->sub;
                $byEmail->save();
            }

            return $byEmail;
        }

        // 3) Brand-new user → always a rider.
        return $this->createRider($google);
    }

    private function createRider(VerifiedGoogleUser $google): User
    {
        [$first, $last] = $this->deriveName($google);

        $user = new User;
        $user->first_name = $first;
        $user->last_name = $last;
        $user->email = $google->email;
        $user->phone = null;
        // Random, unusable password: satisfies the NOT NULL column and makes
        // password login impossible for this account. Pass the RAW value —
        // the model's 'hashed' cast hashes it on assignment (pre-hashing here
        // would double-hash).
        $user->password = Str::random(40);
        $user->email_verified_at = now(); // email already asserted verified above

        // Sensitive fields set explicitly, never mass-assigned (mirrors
        // AuthService::register's handling of account_type).
        $user->account_type = 'rider';
        $user->google_id = $google->sub;
        $user->auth_provider = 'google';

        $user->save();

        return $user;
    }

    /**
     * Derive non-empty first/last names (both NOT NULL, VARCHAR(100)) from the
     * Google claims, falling back to the email local-part, then a safe literal.
     *
     * @return array{0: string, 1: string}
     */
    private function deriveName(VerifiedGoogleUser $google): array
    {
        $first = trim((string) ($google->givenName ?? ''));
        $last = trim((string) ($google->familyName ?? ''));

        if ($first === '' && $google->name !== null && trim($google->name) !== '') {
            $parts = preg_split('/\s+/', trim($google->name), 2) ?: [];
            $first = $parts[0] ?? '';
            if ($last === '') {
                $last = $parts[1] ?? '';
            }
        }

        if ($first === '') {
            $local = Str::before((string) $google->email, '@');
            $first = $local !== '' ? $local : __('common.fallback_user_name');
        }

        return [Str::limit($first, 100, ''), Str::limit($last, 100, '')];
    }
}
