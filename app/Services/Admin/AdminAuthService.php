<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Exceptions\AdminAccountDisabledException;
use App\Models\AdminUser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;

/**
 * Owns admin credential verification + token issuance.
 *
 * Mirrors the mobile AuthService timing-safe pattern, but for the separate
 * `admin_users` table and with admin-specific policy: single active session
 * and an 8-hour token carrying the `admin` ability.
 */
final class AdminAuthService
{
    private const TOKEN_NAME = 'admin-panel';

    private const TOKEN_TTL_HOURS = 8;

    /** Short-lived, restricted-ability token issued between password + TOTP steps. */
    private const CHALLENGE_TOKEN_NAME = 'admin-2fa-challenge';

    private const CHALLENGE_TTL_MINUTES = 5;

    /**
     * Lazily-initialized dummy bcrypt hash used to equalize timing between the
     * "unknown email" and "wrong password" paths (blocks enumeration via a
     * timing oracle). Must be a valid bcrypt hash or Hash::check throws.
     */
    private static ?string $dummyHash = null;

    /**
     * Verify credentials and issue a fresh 8-hour admin token.
     *
     * Single-session: every existing token for this admin is revoked before
     * the new one is issued, so only one admin session is ever live (admin is a
     * privileged surface — one active session is the safer default for MVP).
     *
     * For a 2FA-enabled admin the password step does NOT complete the login: it
     * returns a `two_factor_required` result with a short-lived challenge token
     * (carrying only the `2fa-challenge` ability, so it's useless on real admin
     * routes) and leaves existing sessions + last_login_at untouched. The login
     * finishes via completeTwoFactorChallenge() once a valid code is supplied.
     *
     * @return array{status: 'authenticated', admin: AdminUser, token: string, expires_at: string|null}
     *                                                                                                  |array{status: 'two_factor_required', challenge_token: string}
     *
     * @throws AuthenticationException invalid credentials — identical generic
     *                                 failure for unknown-email and wrong-password
     * @throws AdminAccountDisabledException valid credentials but is_active=false
     */
    public function login(string $email, string $password): array
    {
        $admin = AdminUser::where('email', $email)->first();

        // Unknown email: run a hash check anyway so response timing can't
        // distinguish it from a wrong password.
        if ($admin === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('dummy'));

            throw new AuthenticationException;
        }

        if (! Hash::check($password, $admin->password)) {
            throw new AuthenticationException;
        }

        // Disabled check runs ONLY after credentials are valid — so it never
        // reveals which emails are admin accounts.
        if (! $admin->is_active) {
            throw new AdminAccountDisabledException;
        }

        if ($admin->hasTwoFactorEnabled()) {
            $challenge = $admin->createToken(
                self::CHALLENGE_TOKEN_NAME,
                ['2fa-challenge'],
                now()->addMinutes(self::CHALLENGE_TTL_MINUTES),
            );

            return [
                'status' => 'two_factor_required',
                'challenge_token' => $challenge->plainTextToken,
            ];
        }

        return $this->issueSession($admin);
    }

    /**
     * Issue the real 8-hour admin session: single-session (revoke every existing
     * token — including any spent 2FA challenge token), then stamp last_login_at.
     * Shared by the password-only path and the completed-2FA path.
     *
     * @return array{status: 'authenticated', admin: AdminUser, token: string, expires_at: string|null}
     */
    public function issueSession(AdminUser $admin): array
    {
        $admin->tokens()->delete();

        $token = $admin->createToken(
            self::TOKEN_NAME,
            ['admin'],
            now()->addHours(self::TOKEN_TTL_HOURS),
        );

        $admin->forceFill(['last_login_at' => now()])->save();

        return [
            'status' => 'authenticated',
            'admin' => $admin,
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ];
    }
}
