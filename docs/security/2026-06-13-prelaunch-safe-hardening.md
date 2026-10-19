# Pre-launch safe hardening — 2026-06-13

Branch: `security/prelaunch-safe-hardening` (present in **both** the backend and
the mobile repos). Scope was deliberately limited to low-risk, high-value fixes
from the pre-launch security pass. Dependency upgrades, the Sanctum token
expiry, and the `available_seats` concurrency fix are **explicitly out of scope**
and tracked separately.

## What changed & why

### Backend (`carpooling-syria-backend`)

1. **OTP production safety**
   - `config/otp.php`: default `OTP_DRIVER` changed from `log` → `null`. A
     missing env var now disables delivery instead of silently writing
     plaintext codes to `laravel.log`.
   - `app/Providers/AppServiceProvider.php`: `boot()` now refuses to start when
     `APP_ENV=production` **and** `OTP_DRIVER=log` — fail fast rather than leak
     codes. `null` is still allowed (delivery intentionally disabled ≠ leak).
   - *Why:* `LogOtpSender` writes the code in cleartext; with `log` as the
     fallback, a prod env missing the var leaked every OTP to the log →
     phone-verification bypass at scale.

2. **WhatsApp n8n webhook TLS enforcement**
   - `app/Services/Otp/WhatsAppN8nSender.php`: new `requireHttps` constructor
     flag (default `true`) — rejects an `http://` webhook at construction.
   - `AppServiceProvider`: passes `requireHttps: ! environment(['local','testing'])`.
   - *Why:* the OTP code is sent in the POST body; a misconfigured `http://`
     webhook would expose it on the wire. Local/testing may still use `http`.

3. **Email-verification HTML hardening** (`EmailVerificationController`)
   - Interpolated text (`title`, `headline`, `body`) is now `htmlspecialchars`-escaped.
   - Response carries `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'`,
     `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`.
   - *Why:* defense-in-depth. Values come from a fixed `match()` today (no user
     input), but this removes the latent XSS trap if a future string becomes
     dynamic. Behavior (pages, statuses) unchanged.

4. **Password-reset enumeration oracle** (`PasswordResetController::reset`)
   - "No active/expired code" and "wrong code" now return an **identical**
     response (`422 otp_invalid`, same message). Previously the no-code path
     returned `404 otp_not_found`, letting an unauthenticated attacker probe —
     with a single guess — whether any email had a live reset code.
   - `otp_too_many_attempts` is unchanged (reachable only with an existing code
     after 5 attempts + rate-limited by the `auth` limiter — not a cheap probe).

### Mobile (`carpooling-syria-mobile`)

5. **PII / sensitive-body logging removed**
   - `src/auth/AuthContext.tsx`: removed the `[DBG auth.register]` instrumentation
     that logged the user's **email and phone** (and other breadcrumbs). Behavior
     unchanged — `register` still registers, saves the token, accepts the session.
   - `src/api/client.ts`: the error log no longer dumps the full response body;
     it logs only `responseErrorCode` (the machine code).
   - `src/api/errors.ts`: the non-envelope warning logs the status only, not the body.
   - *Why:* `__DEV__` logs reach logcat on USB-debug / rooted devices; email,
     phone, and full bodies should never be written there.

## Tests run

- Backend: `php artisan test` — full suite (target: all green).
  - New/updated: `tests/Feature/Auth/ResetPasswordTest.php` (oracle unification +
    an explicit "no-code and wrong-code responses are identical" test);
    `tests/Unit/Otp/WhatsAppN8nSenderTest.php` (http rejected when https required;
    http allowed when not; https accepted).
- Mobile: `tsc --noEmit` + `eslint` on changed files (target: no new errors).

## Remaining risks (NOT addressed on this branch — by design)

- **Dependency CVEs** — axios (mobile) and 12 backend advisories incl. the
  Laravel CRLF email rule. Deferred to a dedicated dependency-bump branch with
  full regression testing.
- **Sanctum tokens never expire** (`config/sanctum.php` `expiration => null`).
  A stolen token = permanent access. Deferred per instruction.
- **`available_seats` read-modify-write race** under concurrent edit+accept.
  Deferred.
- **Phone verification not required to publish** — a documented product
  decision still awaiting written sign-off.
- **No TLS certificate pinning** on the mobile client — hardening follow-up.
- **`otp_too_many_attempts`** still distinguishes an existing code after 5
  attempts; not a cheap single-probe oracle and rate-limited, kept for UX.
