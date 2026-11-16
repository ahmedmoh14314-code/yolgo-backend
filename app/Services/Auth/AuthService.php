<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\StateConflictException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Owns registration and credential verification.
 *
 * Deliberately thin in PR A: no email verification, no OTP, no audit logging.
 * Those land in PR B and PR C.
 */
final class AuthService
{
    /**
     * Lazily-initialized dummy bcrypt hash used to equalize timing between
     * the "unknown email" and "wrong password" login paths. Must be a valid
     * bcrypt hash — an invalid format makes Hash::check throw.
     */
    private static ?string $dummyHash = null;

    /**
     * @param  array{first_name: string, last_name: string, email: string, phone: string, password: string, account_type: string}  $data
     */
    public function register(array $data): User
    {
        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
        ]);

        // account_type is sensitive — set explicitly, never via mass assignment.
        $user->account_type = $data['account_type'];
        $user->save();

        return $user;
    }

    /**
     * Returns the authenticated user on valid credentials, null otherwise.
     *
     * Uses Hash::check even when the email is unknown so that response timing
     * is indistinguishable between "no such email" and "wrong password" —
     * this blocks user enumeration via a timing oracle.
     */
    public function verifyCredentials(string $email, string $password): ?User
    {
        $user = User::where('email', $email)->first();

        if ($user === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('dummy'));

            return null;
        }

        if (! Hash::check($password, $user->password)) {
            return null;
        }

        return $user;
    }

    /**
     * Update profile fields (name, phone, email) for the authenticated user.
     *
     * Email changes route through the same authoritative path as
     * changeUnverifiedEmail: an unverified address is replaced and a fresh
     * verification link sent, while a verified user is rejected with 409
     * state_conflict. The email change runs FIRST so a rejection aborts the
     * whole update atomically (name/phone are not persisted). A phone change
     * resets phone_verified_at.
     *
     * @param  array{first_name?: string, last_name?: string, email?: string, phone?: string}  $data
     * @return array{user: User, email_changed: bool}
     */
    public function updateProfile(User $user, array $data): array
    {
        $emailChanged = false;

        // Compared case-insensitively (matching normalization) so re-sending
        // the current address is a no-op. Runs before name/phone so a 409
        // (verified user) aborts the whole update atomically.
        if (array_key_exists('email', $data)
            && strtolower(trim((string) $data['email'])) !== strtolower($user->email)) {
            $user = $this->changeUnverifiedEmail($user, $data['email']);
            $emailChanged = true;
        }

        if (array_key_exists('first_name', $data)) {
            $user->first_name = $data['first_name'];
        }
        if (array_key_exists('last_name', $data)) {
            $user->last_name = $data['last_name'];
        }
        if (array_key_exists('locale', $data)) {
            $user->locale = $data['locale'];
        }
        if (array_key_exists('phone', $data) && $data['phone'] !== $user->phone) {
            $user->phone = $data['phone'];
            // Sensitive field — set explicitly here, never mass-assigned.
            $user->phone_verified_at = null;
        }

        $user->save();

        return ['user' => $user->fresh(), 'email_changed' => $emailChanged];
    }

    /**
     * Pre-verification email change: overwrites the address directly
     * because the old one was never confirmed. Sends a fresh verification
     * link to the new address.
     *
     * Refuses if the user has already verified — post-verification
     * change requires the pending-email flow (not implemented in MVP).
     */
    public function changeUnverifiedEmail(User $user, string $newEmail): User
    {
        if ($user->hasVerifiedEmail()) {
            throw StateConflictException::because('email_already_verified', __('auth.change_email.already_verified'));
        }

        $normalized = strtolower(trim($newEmail));
        if ($normalized === strtolower($user->email)) {
            throw StateConflictException::because('email_unchanged', __('auth.change_email.same_email'));
        }

        // Race guard — the Form Request already validated uniqueness,
        // but two concurrent requests could both pass validation before
        // either saves.
        $taken = User::where('email', $normalized)
            ->where('id', '!=', $user->id)
            ->exists();
        if ($taken) {
            throw StateConflictException::because('email_taken', __('auth.change_email.taken'));
        }

        $user->email = $normalized;
        // Keep email_verified_at as null — it already is, defensively reset.
        $user->forceFill(['email_verified_at' => null])->save();

        $user->sendEmailVerificationNotification();

        return $user->fresh();
    }
}
