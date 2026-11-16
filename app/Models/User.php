<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['first_name', 'last_name', 'email', 'phone', 'password'])]
// Internal suspension fields are hidden defensively so they can never leak via
// a raw User serialization. Admin resources read them explicitly (not via
// toArray()), so hiding here does not affect the admin panel. suspended_at /
// suspended_until are not hidden — they are harmless timestamps — but the
// mobile UserResource is an allowlist and exposes none of these anyway.
#[Hidden(['password', 'remember_token', 'suspension_reason', 'suspension_note', 'suspended_by_admin_id'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MustVerifyEmail, Notifiable;

    /**
     * Language for notifications and emails sent TO this user.
     *
     * Laravel's notification sender renders every notification (push, email
     * verification) inside this locale, so the copy follows the recipient —
     * never the language of whoever's request triggered the event. There is
     * stored `locale` is used when it is one of the supported locales;
     * otherwise (unset, or a language no longer offered) the default.
     */
    public function preferredLocale(): string
    {
        $supported = (array) config('app.supported_locales', []);

        return is_string($this->locale) && in_array($this->locale, $supported, true)
            ? $this->locale
            : (string) config('app.default_locale', 'en');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspended_at' => 'datetime',
            'suspended_until' => 'datetime',
        ];
    }

    public function isDriver(): bool
    {
        return $this->account_type === 'driver';
    }

    /**
     * Lazy suspension check (no cron): suspended when suspended_at is set AND
     * the suspension is either permanent (suspended_until = null) or still in
     * the future. A temporary suspension whose suspended_until has passed is
     * automatically no longer active — the columns remain as the last record.
     */
    public function isSuspended(): bool
    {
        if ($this->suspended_at === null) {
            return false;
        }

        return $this->suspended_until === null || $this->suspended_until->isFuture();
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null;
    }

    /**
     * Whether this account has an email/password credential the user can
     * actually know and use.
     *
     * Deliberately NOT derived from the `password` column: it is NOT NULL, and
     * GoogleAuthService::createRider fills it with Str::random(40) purely to
     * satisfy the constraint — a value nobody has ever seen. Checking
     * `password !== null` would wrongly report every Google account as having
     * a usable password, which is exactly the bug this flag exists to prevent.
     *
     * `auth_provider` is the honest signal:
     *   - 'google' → created via Google, password is the random filler.
     *   - 'email' / null → registered with a password the user chose.
     *
     * Note an email-registered user who later signs in with Google keeps
     * auth_provider 'email' (GoogleAuthService only attaches google_id), so
     * they correctly stay usable. And a Google-only user who sets a real
     * password through the email-code reset flow is flipped to 'email' there,
     * which makes this return true from then on.
     */
    public function hasUsablePassword(): bool
    {
        return $this->auth_provider !== 'google';
    }

    public function vehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class);
    }

    /** The admin who applied the current suspension (null if never suspended). */
    public function suspendedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'suspended_by_admin_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class, 'driver_id');
    }

    public function seatRequests(): HasMany
    {
        return $this->hasMany(SeatRequest::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function profilePhotoUrl(): ?string
    {
        if ($this->profile_photo_path === null || $this->profile_photo_path === '') {
            return null;
        }

        return Storage::disk('public')->url($this->profile_photo_path);
    }
}
