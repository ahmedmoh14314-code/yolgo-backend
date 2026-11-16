# WhatsApp / n8n OTP — disabled for v1

**Status:** DISABLED for the v1 launch. **Date:** 2026-06-20.

## Why

n8n and the Meta WhatsApp Business API are not configured yet, and we do not
want MVP registration to depend on WhatsApp OTP. No MVP flow requires phone
OTP:

- **Registration / login** — create/authenticate a user; never touch OTP.
- **Password reset** — sends a 6-digit code by **email** (`PasswordResetCodeMail`), not WhatsApp.
- **Driver publish eligibility** — requires verified **email** + profile photo + vehicle
  (with photo). Phone verification is intentionally **not** a publish blocker
  (see `DriverEligibilityService::check()` — the `phone_not_verified` block is
  commented out with the same rationale).
- **Trip browse, booking/seat requests, chat** — unaffected by phone OTP.

The phone OTP feature (send/verify endpoints, `OtpService`, the mobile
`VerifyPhone` screen) still exists and works; it is just not wired to a real
delivery provider and not required by any gate. The mobile `VerifyPhone` screen
is currently unreachable (nothing navigates to it) and is labelled "(تجريبي)".

## How it is disabled — the flag

There is **one** switch, the existing `OTP_DRIVER` config (`config/otp.php`),
bound in `AppServiceProvider::register()`:

| `OTP_DRIVER`   | Behaviour                                                        |
|----------------|-----------------------------------------------------------------|
| `null` (unset) | `NullOtpSender` — codes are never delivered, **no n8n call**. ← v1 |
| `log`          | Writes the code to `laravel.log`. **Local dev only** — refused at boot in production. |
| `whatsapp_n8n` | Posts to the n8n webhook. Requires `OTP_WHATSAPP_N8N_WEBHOOK_URL` (https outside local/testing). |

No new flag was added — `null` already means "delivery intentionally disabled".

The production boot assertion (`AppServiceProvider::assertSafeOtpDriverInProduction()`)
only refuses `log`. `null` boots cleanly, so production runs fine with WhatsApp
OTP disabled.

## Production `.env` values to use right now

```dotenv
OTP_DRIVER=null
OTP_WHATSAPP_N8N_WEBHOOK_URL=
# OTP_TTL_MINUTES / OTP_MAX_ATTEMPTS can stay at their defaults (10 / 5).
```

That is the whole change for prod: ensure `OTP_DRIVER=null` (or simply unset).
Do **not** set it to `log` (boot will refuse) or `whatsapp_n8n` (no webhook yet).

## Tests that lock this in

- `tests/Feature/Auth/RegisterTest.php` — registration makes **no** outbound HTTP (`Http::assertNothingSent()`).
- `tests/Feature/Auth/OtpDriverDisabledTest.php` — `null` resolves to `NullOtpSender`; `send-otp` fires no n8n call; flipping back to `whatsapp_n8n` resolves the real sender (reversible).
- `tests/Feature/Driver/MeCanPublishTest.php` — a **phone-unverified** driver still has `can_publish=true`.

## To re-enable later (when n8n + Meta are ready)

1. Stand up the n8n workflow + Meta WhatsApp Business number.
2. Set `OTP_DRIVER=whatsapp_n8n` and `OTP_WHATSAPP_N8N_WEBHOOK_URL=https://…` in prod.
3. (Optional) Re-enable the `phone_not_verified` publish blocker in
   `DriverEligibilityService::check()` if phone verification should gate publishing.
4. Make the mobile `VerifyPhone` screen reachable again (add the navigation
   entry point) and update its "(تجريبي)" copy.
5. Run the full auth suite; smoke send-otp → verify-otp against the live webhook.

<!-- TODO(yolgo): re-enable WhatsApp OTP once n8n + Meta WhatsApp Business API are configured. -->
