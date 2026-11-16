<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminUser;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

/**
 * Owns the admin TOTP two-factor lifecycle: enrol -> confirm -> verify (login
 * challenge) -> self-disable, plus a super_admin recovery reset. The secret is
 * stored encrypted (AdminUser cast) and only ever read in this class. Every
 * state change writes one audit row.
 */
final class AdminTwoFactorService
{
    private const ISSUER = 'Yolgo Admin';

    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly AdminAuditLogger $audit,
    ) {}

    /**
     * Begin enrolment: generate a fresh secret, store it as PENDING (not yet
     * confirmed), and return the provisioning data for the authenticator app.
     * Re-running setup before confirming simply rotates the pending secret.
     *
     * @return array{secret: string, otpauth_url: string, qr_data_uri: string}
     */
    public function beginSetup(AdminUser $admin): array
    {
        $secret = $this->google2fa->generateSecretKey();

        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
        ])->save();

        $otpauthUrl = $this->google2fa->getQRCodeUrl(self::ISSUER, $admin->email, $secret);

        return [
            'secret' => $secret,
            'otpauth_url' => $otpauthUrl,
            'qr_data_uri' => $this->qrDataUri($otpauthUrl),
        ];
    }

    /**
     * Confirm enrolment with a TOTP code. Requires a pending (unconfirmed)
     * secret; a valid code flips 2FA on. No pending secret / already enabled /
     * wrong code -> 422.
     */
    public function confirm(AdminUser $admin, string $code, ?string $ip = null): void
    {
        if ($admin->two_factor_secret === null || $admin->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['code' => __('admin.two_factor.no_pending_setup')]);
        }

        if (! $this->google2fa->verifyKey($admin->two_factor_secret, $code)) {
            throw ValidationException::withMessages(['code' => __('admin.two_factor.invalid_code')]);
        }

        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->audit->record($admin, 'admin.2fa_enabled', 'admin', (int) $admin->getKey(), [], $ip);
    }

    /** Verify a TOTP code against a CONFIRMED secret (used by the login challenge). */
    public function verify(AdminUser $admin, string $code): bool
    {
        if (! $admin->hasTwoFactorEnabled() || $admin->two_factor_secret === null) {
            return false;
        }

        return (bool) $this->google2fa->verifyKey($admin->two_factor_secret, $code);
    }

    /**
     * Self-disable: requires a valid current code (proves possession) before
     * clearing 2FA. A wrong code -> 422 and 2FA stays on.
     */
    public function disable(AdminUser $admin, string $code, ?string $ip = null): void
    {
        if (! $this->verify($admin, $code)) {
            throw ValidationException::withMessages(['code' => __('admin.two_factor.invalid_code')]);
        }

        $this->clear($admin);
        $this->audit->record($admin, 'admin.2fa_disabled', 'admin', (int) $admin->getKey(), [], $ip);
    }

    /**
     * Super_admin recovery: reset ANOTHER admin's 2FA (e.g. lost device). Clears
     * it so the target can log in with a password again and re-enrol. Audited
     * against the acting super_admin.
     */
    public function reset(AdminUser $actor, AdminUser $target, ?string $ip = null): void
    {
        $this->clear($target);
        $this->audit->record($actor, 'admin.2fa_reset', 'admin', (int) $target->getKey(), [], $ip);
    }

    private function clear(AdminUser $admin): void
    {
        $admin->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /** Render the otpauth URL as an inline SVG data URI (CSP-safe `data:` image). */
    private function qrDataUri(string $otpauthUrl): string
    {
        $renderer = new ImageRenderer(new RendererStyle(192), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($otpauthUrl);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
