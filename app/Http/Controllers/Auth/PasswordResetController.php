<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetCodeMail;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Support\ApiResponse\ErrorEnvelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

final class PasswordResetController extends Controller
{
    private const CODE_TTL_MINUTES = 15;

    private const MAX_ATTEMPTS = 5;

    /**
     * Single response shared by the "no active code" and "wrong code" paths so
     * the two are byte-identical and can't be used to enumerate which emails
     * have a live reset code. The message covers both ("incorrect or expired").
     */
    private function invalidResetCodeResponse(): JsonResponse
    {
        return ErrorEnvelope::make(
            code: 'otp_invalid',
            message: __('auth.password_reset.invalid_code'),
            status: 422,
        );
    }

    /**
     * POST /v1/auth/forgot-password
     *
     * Body: { email }
     *
     * Behaviour:
     *   - Validates email shape.
     *   - Always returns 200 regardless of whether the email exists —
     *     prevents email-enumeration attacks. Only a real account
     *     actually receives the email.
     *   - Invalidates any previous unused codes for this email.
     *   - Generates a fresh 6-digit code, stores it hashed, emails it.
     */
    public function forgot(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => __('auth.validation.email_required'),
            'email.email' => __('auth.validation.email_invalid'),
        ]);

        $email = strtolower(trim((string) $request->input('email')));
        $user = User::where('email', $email)->first();

        if ($user !== null) {
            // Invalidate any outstanding codes for this email.
            PasswordResetCode::where('email', $email)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            // Generate fresh code (100000..999999 to guarantee 6 digits).
            $code = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

            PasswordResetCode::create([
                'email' => $email,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                'attempts' => 0,
            ]);

            Mail::to($email)->send(new PasswordResetCodeMail($code));
        }

        return new JsonResponse([
            'data' => [
                'message' => __('auth.password_reset.code_sent'),
            ],
        ]);
    }

    /**
     * POST /v1/auth/reset-password
     *
     * Body: { email, code, password, password_confirmation }
     *
     * Validates the code + resets the user's password in a single
     * transaction. Each wrong code attempt increments `attempts`;
     * after MAX_ATTEMPTS the code is burned.
     */
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6', 'regex:/^[0-9]{6}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => __('auth.validation.email_required'),
            'email.email' => __('auth.validation.email_invalid'),
            'code.required' => __('auth.validation.reset_code_required'),
            'code.size' => __('auth.validation.reset_code_format'),
            'code.regex' => __('auth.validation.reset_code_format'),
            'password.required' => __('auth.validation.new_password_required'),
            'password.min' => __('auth.validation.password_min'),
            'password.confirmed' => __('auth.validation.password_confirmed'),
        ]);

        $email = strtolower(trim((string) $request->input('email')));
        $code = (string) $request->input('code');
        $newPassword = (string) $request->input('password');

        $failure = DB::transaction(function () use ($email, $code, $newPassword): ?JsonResponse {
            $reset = PasswordResetCode::where('email', $email)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            // Anti-enumeration: "no active/expired code for this email" and
            // "code exists but is wrong" return the SAME response.
            if ($reset === null) {
                return $this->invalidResetCodeResponse();
            }

            if ($reset->attempts >= self::MAX_ATTEMPTS) {
                $reset->update(['used_at' => now()]);

                // 422 (not 429): mirrors the OTP verify flow's
                // otp_too_many_attempts. 429 stays reserved for throttling.
                return ErrorEnvelope::make(
                    code: 'otp_too_many_attempts',
                    message: __('auth.password_reset.too_many_attempts'),
                    status: 422,
                );
            }

            if (! Hash::check($code, $reset->code_hash)) {
                $reset->increment('attempts');

                return $this->invalidResetCodeResponse();
            }

            // Lock after the reset row to keep a stable global order for
            // concurrent reset requests targeting the same account.
            $user = User::where('email', $email)->lockForUpdate()->first();
            if ($user === null) {
                $reset->update(['used_at' => now()]);

                return ErrorEnvelope::make(
                    code: 'not_found',
                    message: __('auth.password_reset.account_not_found'),
                    status: 404,
                );
            }

            // A Google-created account now has a password its owner chose, so
            // it is no longer "social-only" — flip auth_provider so
            // hasUsablePassword() tells the truth from here on. google_id is
            // deliberately preserved: setting a password links a second way
            // in, it does not unlink Google.
            $user->forceFill([
                'password' => Hash::make($newPassword),
                'auth_provider' => 'email',
            ])->save();
            $reset->update(['used_at' => now()]);
            $user->tokens()->delete();

            return null;
        }, 3);

        if ($failure !== null) {
            return $failure;
        }

        return new JsonResponse([
            'data' => [
                'message' => __('auth.password_reset.reset_success'),
            ],
        ]);
    }

    /**
     * POST /v1/auth/change-password
     *
     * Authenticated. Body: { current_password, password, password_confirmation }
     *
     * Verifies the user's current password before updating to the new
     * one. On success, revokes every OTHER access token (other devices
     * forced to re-login) but keeps the caller's current token alive
     * so the user stays signed in on this device.
     *
     * Errors:
     *   - 422 validation_error  → missing/short fields, mismatched confirm
     *   - 422 validation_error  → wrong current_password (field-scoped)
     */
    public function change(Request $request): JsonResponse
    {
        // Guard FIRST, before validation. A Google-only account has no current
        // password to supply, so validation would reject it for a missing
        // field and the user would be told their password is wrong — for a
        // password they never had. Point them at the email-code flow instead.
        if (! $request->user()->hasUsablePassword()) {
            return ErrorEnvelope::make(
                code: 'password_unavailable',
                message: __('auth.password_change.no_current_password'),
                status: 422,
            );
        }

        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => __('auth.validation.current_password_required'),
            'password.required' => __('auth.validation.new_password_required'),
            'password.min' => __('auth.validation.password_min'),
            'password.confirmed' => __('auth.validation.password_confirmed'),
            'password.different' => __('auth.validation.password_different'),
        ]);

        $user = $request->user();
        $currentPassword = (string) $request->input('current_password');
        $newPassword = (string) $request->input('password');

        if (! Hash::check($currentPassword, (string) $user->password)) {
            // Field-scoped validation error via the central handler — same
            // envelope shape as every other validation failure in the app.
            throw ValidationException::withMessages([
                'current_password' => __('auth.password_change.current_password_incorrect'),
            ]);
        }

        $currentTokenId = $user->currentAccessToken()?->id;

        DB::transaction(function () use ($user, $newPassword, $currentTokenId): void {
            $user->forceFill(['password' => Hash::make($newPassword)])->save();
            // Revoke every OTHER token; keep this device signed in.
            if ($currentTokenId !== null) {
                $user->tokens()->where('id', '!=', $currentTokenId)->delete();
            }
        });

        return new JsonResponse([
            'data' => [
                'message' => __('auth.password_change.success'),
            ],
        ]);
    }
}
