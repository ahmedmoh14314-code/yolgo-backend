# Authentication

## Flows

| Flow | Endpoint(s) | Notes |
|---|---|---|
| Register | `POST /v1/auth/register` | rider or driver; Turkish mobile normalized; returns Sanctum token |
| Email + password login | `POST /v1/auth/login` | same 401 shape for unknown email and wrong password |
| Logout | `POST /v1/auth/logout` | revokes the current token; app unregisters its FCM token first |
| Current user / profile | `GET/PATCH /v1/auth/me` | name, phone (resets phone verification), email (unverified only), `locale` |
| Driver ↔ rider switch | `PATCH /v1/auth/me/account-type` | |
| Email verification | `POST /v1/auth/send-email-verification`, signed link → HTML result page | |
| Change unverified email | `PATCH /v1/auth/me/email` | |
| Password reset | `POST /v1/auth/forgot-password` (neutral response), `POST /v1/auth/reset-password` (6-digit code, 15 min, attempt limit; revokes tokens) | |
| Change password | `POST /v1/auth/change-password` | Google-only accounts get `password_unavailable` and use the reset code |
| Google sign-in | `POST /v1/auth/google` with an ID token | verified against `GOOGLE_CLIENT_ID`; failure → generic `invalid_google_token` |
| Phone OTP | `POST /v1/auth/send-otp`, `POST /v1/auth/verify-otp` | `OTP_DRIVER`: `null` (disabled, default), `log` (dev only, refused in production), `whatsapp_n8n` (WhatsApp via an n8n webhook, `OTP_WHATSAPP_N8N_WEBHOOK_URL`) |

Admin authentication is separate (`/v1/admin/auth/*`, `admin` token
ability, optional TOTP 2FA).

## Session and security

- Bearer tokens (Sanctum); `SANCTUM_EXPIRATION` sets lifetime.
- Unauthorized → `401 unauthenticated`; the app signs out on any 401 with a
  session (never in guest mode, never on the logout call itself).
- Suspended accounts → `403 account_suspended` on action routes.
- Rate limits on auth, OTP and reports.
- Mobile stores the token in the platform keychain/keystore
  (`react-native-keychain`).

## External providers (owner configuration)

Google sign-in and WhatsApp OTP are implemented and tested with fakes;
**neither has been verified against the real provider**. See
`docs/FINAL_MANUAL_SETUP.md` §2–3.

## Tests

`tests/Feature/Auth/*` (register, login, logout, me, Google, OTP, password
reset/change, email verification/change, account type, rate limits, token
security, suspension), mobile `src/auth/__tests__/AuthContext.test.tsx`.
