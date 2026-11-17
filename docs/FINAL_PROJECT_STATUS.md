# Final project status

Status of the Yolgo migration (Turkish adaptation of the original
carpooling codebase). Kept identical in both repositories. Date: 2026-11-17.

## Phases

| Phase | Backend | Mobile |
|---|---|---|
| 1 Clean export / baseline | done | done |
| 2 Yolgo identity (`com.yolgo.app`), security fixes | PR #1, #2, #3 | PR #1 |
| 3 Backend English localization | PR #4 | — |
| 4 Mobile English/LTR + stable error reasons | PR #5 | PR #2 |
| 5 Turkey configuration (TRY, +90) | PR #6 | PR #3 (+ #4 dependency security, mobile CI) |
| 6 Turkish geography (81 provinces) | PR #7 | PR #5 |
| 7 Turkey route map | — | PR #5 |
| 8 Turkish localization + per-user language | PR #8 | PR #6 |
| 9 Branding cleanup, Turkey trip timing | PR #9 | PR #7 |
| Audit: auth & notifications, journey test | PR #10, #11 | PR #8 |
| 10 Documentation | this PR | this PR |

All merged PRs passed CI (backend: full Pest suite on MySQL 8.4, Pint,
Composer audit, PHP lint, whitespace; mobile: tsc, ESLint, Jest, production
dependency audit).

## Completed and verified

Verified by automated tests (and CI) in this environment:

- **Identity:** Yolgo name, `com.yolgo.app`, no Rahal branding in
  user-facing text; Syria content removed from app, website and demo data.
- **Languages:** English (default/fallback) and Turkish across API,
  validation, notifications, emails, website and the whole mobile UI;
  in-app language switch with persistence; recipient-language pushes and
  emails (`users.locale`); no locale leakage between requests or jobs;
  EN/TR key and placeholder parity tested on both sides.
- **Layout:** RTL removed (JS and native; persisted RTL flag cleared).
- **Turkey:** TRY whole-lira prices, Turkish mobile numbers (normalized
  E.164), 81 provinces with stable ids shared by backend and app,
  Turkish-aware searchable pickers, Turkey route map (geometry tested for
  all 6,480 province pairs; rendered and inspected at 320/360 px in a
  headless browser), 36 h in-progress window for long routes.
- **API compatibility:** status codes, `error.code`s, JSON shapes unchanged;
  additive fields only (`error.reason`, `*_city_name`, `user.locale`);
  the app no longer depends on message text.
- **Core journey:** register → publish → search → multi-seat request →
  accept → seat accounting → chat → start → complete → rating, plus
  overbooking, duplicate requests, idempotency, authorization,
  cancellation and expiry (API-level journey test, Turkish and English).
- **Auth:** registration, login, logout, session restore (offline-safe),
  global 401 sign-out, password reset/change, email verification, account
  switching, suspension, rate limits.
- **Notifications:** every event routed to the right recipient after
  commit; payloads without personal data; in-app list; mobile token
  registration/refresh/removal, foreground banner, tap routing for every
  type, cold-start once, no duplicate listeners; graceful operation without
  Firebase.
- **Security:** Composer audit clean; npm production audit gate (one
  documented build-time exception, `image-size`, until 2027-03-31).
- **Builds:** Android **debug** build (`assembleDebug`) succeeded after the
  RTL native change.

## Implemented but externally unverified

Working code with automated tests using fakes/mocks — **not** verified
against the real service or device:

- Firebase Cloud Messaging delivery to real Android/iOS devices.
- Google sign-in with real OAuth clients.
- Email delivery through a real provider.
- Phone OTP through WhatsApp/n8n (feature disabled by default).
- Rendering on a physical Android phone (the emulator smoke test was not
  run at the owner's request; layout was verified by tests and headless
  renders of the route/website maps).
- iOS build (no macOS/Xcode in this environment).

## Blocked or incomplete

| Item | Reason |
|---|---|
| Installable demo/release APK | The release build (`assembleRelease`, JS bundled) was stopped by the system for low memory and was not restarted without the owner's go-ahead. Recipe: `docs/MOBILE_GUIDE.md` → "Building APKs" (yolgo-mobile). |
| Release signing, Play Store | Needs the owner's upload keystore and Play Console account. |
| Final logo/artwork | Wordless inherited artwork kept as a temporary asset; owner to supply the Yolgo logo. |
| Terms, Privacy, About, contact details, support hours | Shown as "Pending owner approval"; requires owner-approved (and legally reviewed) texts. |
| Production deployment | Requires hosting, HTTPS domain, production database, queue worker, scheduler, credentials — no deployment was performed. |

See `FINAL_MANUAL_SETUP.md` for each owner action, how to configure and
verify it.

## Readiness

- **University demo:** ready on a local setup (backend on a PC, app on the
  Android emulator or a phone on the same Wi-Fi), with the caveat that push
  notifications appear only after Firebase is configured.
- **Production:** not ready until the owner items above (deployment,
  credentials, signing, legal texts, final branding) are completed and the
  externally unverified features are verified on real devices.
