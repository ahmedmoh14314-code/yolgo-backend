# Sentry — backend crash reporting

**Status:** wired, **disabled by default**. **Date:** 2026-06-20.

Crash reporting only — no performance tracing for v1.

## How it's enabled

One env var. Empty/unset = **disabled** (the app runs normally and sends
nothing). Set the DSN to enable:

```dotenv
SENTRY_LARAVEL_DSN=https://<key>@o<org>.ingest.sentry.io/<project>
# SENTRY_ENVIRONMENT defaults to APP_ENV when unset
# SENTRY_TRACES_SAMPLE_RATE — leave unset (crash-only); 0.0–1.0 to enable tracing later
```

A backend DSN is a **write-only ingest key** (it can send events, not read
data). It is not a read credential — but keep it in the server env and never
commit a real value. If it leaks, rotate it in the Sentry dashboard.

## What's wired

- `config/sentry.php` — published config. DSN from `SENTRY_LARAVEL_DSN`,
  `traces_sample_rate` null (no performance), `send_default_pii` false,
  `before_send` scrubber, `ignore_exceptions` for business 4xx exceptions.
- `bootstrap/app.php` — `Sentry\Laravel\Integration::handles($exceptions)` inside
  the existing `withExceptions`. Reporting side effect only; the JSON error
  envelope rendering is unchanged.
- `app/Support/Sentry/BeforeSend.php` — PII scrubber.

## Local testing

1. Put the DSN in your local `.env` as `SENTRY_LARAVEL_DSN=…`.
2. Run:
   ```bash
   php artisan sentry:test
   ```
   A test event appears in the dashboard within seconds. Or trigger a real 500
   (e.g. `throw new \RuntimeException('test')` in a throwaway route).
3. Remove the DSN from `.env` to go back to disabled.

## What gets reported

- Unhandled 500-class exceptions (genuine bugs/crashes)
- Queue job failures, console command failures
- Breadcrumbs: logs, queries (without bound values), cache, notifications

## What does NOT get reported

- Anything when `SENTRY_LARAVEL_DSN` is empty (disabled)
- Performance traces (`traces_sample_rate` null) — intentional
- Expected 4xx control-flow exceptions (validation / auth / 404 / throttle are
  ignored by Laravel; `StateConflict`, `DriverNotEligible`,
  `IdempotencyConflict`, `CannotBookWithActiveTrip`, `InvalidGoogleToken` are
  ignored via `ignore_exceptions`)

## Privacy / PII protections

- `send_default_pii` = false → no request body, cookies, user identity, or IP
- `breadcrumbs.sql_bindings` = false → bound query values (phones, emails) are
  never captured
- `before_send` (defence in depth) clears `request` + `user` and redacts
  email / phone / Sanctum token / Bearer / 6-digit OTP from the event message
  and every exception value (covers, e.g., a DB error message)

## Dashboard setup you still need to do

1. Paste the project DSN into the **production** env (`SENTRY_LARAVEL_DSN`).
2. Run `php artisan sentry:test` against prod/staging to confirm ingestion.
3. Set alert rules (email/Slack on new issues).
4. (Optional later) set `SENTRY_RELEASE` per deploy for release tracking, and
   enable tracing by setting `SENTRY_TRACES_SAMPLE_RATE` if you want performance.
