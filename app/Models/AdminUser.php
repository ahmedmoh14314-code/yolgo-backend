<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AdminUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An admin-panel account. Authenticates via the dedicated `admin` Sanctum
 * guard (config/auth.php) — its tokens are resolved against the `admins`
 * provider only, so a mobile User token can never satisfy `auth:admin` and an
 * AdminUser token can never satisfy the mobile `auth:sanctum` guard.
 *
 * Not a MustVerifyEmail (admins are created by an existing super_admin / the
 * `admin:create` command, never self-registered).
 */
#[Fillable(['first_name', 'last_name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class AdminUser extends Authenticatable
{
    /** @use HasFactory<AdminUserFactory> */
    use HasApiTokens, HasFactory;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_MODERATOR = 'moderator';

    /** @var list<string> */
    public const ROLES = [self::ROLE_SUPER_ADMIN, self::ROLE_MODERATOR];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            // TOTP secret encrypted at rest; only ever read inside the 2FA service.
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** True once the admin has enrolled AND confirmed a TOTP code. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** @return HasMany<AdminAuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'admin_id');
    }
}
