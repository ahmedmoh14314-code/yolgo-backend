# Final manual setup — owner actions

Everything that can be built and tested without the owner's accounts,
credentials or decisions is done. This document lists what remains. Nothing
here has been faked: integrations marked "unverified" have working code and
automated tests with fakes, but have **not** been tested against the real
provider.

The same file is kept in both repositories (`yolgo-backend/docs` and
`yolgo-mobile/docs`).

Legend — **Works without it?** means the app still runs end-to-end locally.

---

## 1. Firebase (push notifications)

| | |
|---|---|
| **What** | A Yolgo Firebase project with an Android app `com.yolgo.app` (and an iOS app with bundle id `com.yolgo.app`, the id configured in the Xcode project), Cloud Messaging enabled, a backend service account. |
| **Why** | Push notifications for seat requests, acceptance, cancellations, trip start/completion, expiry and chat. |
| **Where to get it** | console.firebase.google.com → Add project → Add app (Android/iOS) → download `google-services.json` / `GoogleService-Info.plist`; Project settings → Service accounts → Generate new private key (JSON). |
| **Where to configure** | Backend: put the service-account JSON at `storage/app/firebase/service-account.json` (or set `FIREBASE_CREDENTIALS=/absolute/path.json`), never commit it. Mobile: `android/app/google-services.json` (git-ignored; the current file is a placeholder with project id `yolgo-local-placeholder`), `ios/Yolgo/GoogleService-Info.plist`. CI APK workflow: repository secret `GOOGLE_SERVICES_JSON`. |
| **How to verify** | Sign in on a real Android phone, accept notification permission; check `device_tokens` has a row; trigger a seat request from another account; the driver's phone must show the push and a tap must open the trip's requests. Repeat with the app in foreground (in-app banner), background and closed. |
| **Works without it?** | **Yes.** In-app notifications are stored and listed; the push channel logs one warning ("Firebase is not configured") and skips. |
| **Unverified until done** | Real FCM delivery, token refresh on device, notification taps from background/closed state on real devices, iOS APNs. |

## 2. Google sign-in

| | |
|---|---|
| **What** | OAuth clients in a Google Cloud project: a **Web** client (its id is the token audience) and an **Android** client for `com.yolgo.app` with the SHA-1 of every signing key (debug, release, Play App Signing); an iOS client for iOS builds. |
| **Why** | "Continue with Google" on the login screen. |
| **Where to get it** | console.cloud.google.com → APIs & Services → Credentials (configure the OAuth consent screen first). SHA-1: `cd android && ./gradlew signingReport`. |
| **Where to configure** | Backend `.env`: `GOOGLE_CLIENT_ID=<web client id>`. Mobile `src/config/env.ts`: `GOOGLE_WEB_CLIENT_ID` (same web client id, not a secret). iOS: reversed client id URL scheme in Xcode. |
| **How to verify** | On a real device signed into a Google account: tap Google sign-in → account created/signed in → `GET /v1/auth/me` works; repeat with an existing email account to confirm linking. |
| **Works without it?** | **Yes** — email/password registration and login are complete. |
| **Unverified until done** | Real Google token verification and the native sign-in sheet. |

## 3. Email delivery

| | |
|---|---|
| **What** | An SMTP/API mail provider and a verified sender domain (SPF, DKIM, DMARC). |
| **Why** | Email verification links, password-reset codes, support/contact form messages. |
| **Where to configure** | Backend `.env`: `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME=Yolgo`, `YOLGO_SUPPORT_EMAIL`. |
| **How to verify** | Register → receive the verification email (English or Turkish per the user's language) → link opens the confirmation page; "Forgot password" → code arrives → reset works; submit the website support form → arrives at `YOLGO_SUPPORT_EMAIL`. |
| **Works without it?** | **Partly.** Locally `MAIL_MAILER=log` writes emails to `storage/logs`; users cannot receive codes. |
| **Unverified until done** | Real delivery, spam placement, sender reputation. |

## 4. Phone verification (OTP)

| | |
|---|---|
| **What** | Decide whether phone verification is required. The implemented channel is WhatsApp via an n8n webhook (`OTP_DRIVER=whatsapp_n8n`, `OTP_WHATSAPP_N8N_WEBHOOK_URL`). An SMS provider for Turkey would need a new sender class implementing `OtpSenderContract`. |
| **Why** | Verified phone numbers; currently optional (drivers can publish without it). |
| **Where to configure** | Backend `.env`: `OTP_DRIVER`, `OTP_TTL_MINUTES`, `OTP_MAX_ATTEMPTS`, webhook URL. Default `null` = disabled. `log` is for development only and is refused in production. |
| **How to verify** | Request a code on a real Turkish number, receive it, verify; check attempt limits and expiry. |
| **Works without it?** | **Yes** (feature disabled in the UI). |
| **Unverified until done** | Any real OTP delivery. |

## 5. Branding and content

| Item | Status / action |
|---|---|
| Logo, app icon, splash, notification icon, website mark | The current artwork is wordless (orange road + location pin) inherited from the original codebase and kept as a **temporary development asset**. Replace with the approved Yolgo logo: Android `android/app/src/main/res/mipmap-*` and `drawable-*/ic_notification.png`, iOS `ios/Yolgo/Images.xcassets`, mobile `assets/brand-mark.png`, `assets/splash-logo.png`, `assets/logo_app_icon.png`, backend `public/images/brand/mark.png`, `public/favicon.svg`. |
| Official support email and website | Set `YOLGO_SUPPORT_EMAIL`, `YOLGO_WEBSITE_URL`; the in-app Contact screen shows "Pending owner approval" until real contact details are provided. |
| Terms of Use, Privacy Policy, About | Website and app show structure with "Pending owner approval" — **no legal text was written or reused**. Provide owner-approved texts (English and Turkish) and have them reviewed for Turkish law (e.g. KVKK for personal data). |
| Support hours / response time | Marked pending on the website contact and support pages. |

## 6. Deployment (backend)

| Item | Notes |
|---|---|
| Hosting + HTTPS | Any PHP 8.4 host; TLS required (release app blocks cleartext). |
| Database | MySQL 8.4 (production). Run `php artisan migrate --force`; never run seeders against production. |
| Queue worker | `php artisan queue:work --tries=3` under a supervisor (notifications are queued). Redis recommended (`QUEUE_CONNECTION=redis`). |
| Scheduler | Cron `* * * * * php artisan schedule:run` (trip expiry runs every 15 min). |
| Environment | `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, `ADMIN_PANEL_ORIGINS`, `SANCTUM_EXPIRATION`, mail, Firebase, Google, Sentry (`SENTRY_LARAVEL_DSN`, optional). Check with `php artisan app:production-check`. |
| Backups and monitoring | Daily database backups with restore drills; uptime and queue monitoring; Sentry for errors. |
| Admin | `php artisan admin:create --role=super_admin` for the first admin. |

**Works without it?** Locally yes; the public app needs a deployed API.

## 7. Mobile release

| Item | Notes |
|---|---|
| API address | `src/config/env.ts` `API_BASE_URL`: currently `http://10.0.2.2:8000/v1` (Android emulator → host PC). Set your HTTPS production URL for release builds. For a LAN demo on a phone: use `http://<PC LAN IP>:8000/v1`, allow cleartext for that build (`android/app/build.gradle`, release `usesCleartextTraffic`) and run `php artisan serve --host=0.0.0.0`. |
| Release signing | Create an upload keystore (`keytool -genkeypair …`), put its values in `android/keystore.properties` (git-ignored: `storeFile`, `storePassword`, `keyAlias`, `keyPassword`), enable Play App Signing, add its SHA-1 to Google sign-in (§2). |
| Build | `cd android && ./gradlew bundleRelease` (Play Store AAB) / `assembleRelease` (APK). |
| Store listing | Play Console account, privacy policy URL (§5), data-safety form, content rating, screenshots in English and Turkish. |
| Sentry (optional) | `SENTRY_DSN` in `src/config/env.ts`. |

## 8. iOS

The project was converted at source level (RTL disabled in `AppDelegate`,
English/Turkish strings), but **no iOS build has been run** — this
environment is Windows. On a Mac: set the final bundle identifier and team
in Xcode (currently `com.yolgo.app`), `cd ios && pod install`, build, add `GoogleService-Info.plist`,
enable Push Notifications + APNs key in Firebase, and run the app on a
device to verify RTL is off, Turkish characters render, and pushes arrive.

## 9. Device verification still owed

These were verified with automated tests and a headless render of the route
map, but not on a physical device in this phase:
- English and Turkish screens left-to-right on a real Android phone (and
  that an upgraded install no longer appears mirrored).
- Province picker search with the Turkish keyboard (İ/ı, ş, ğ).
- Turkey route preview on small and tall screens.
- End-to-end demo flow with two phones.

## 10. Housekeeping

- Composer/npm advisories appear over time: CI fails on them; fix with a
  targeted update. The mobile audit gate allowlists `image-size` (build-time
  only) until 2027-03-31 — re-review then.
- Remove legacy free-text cities/SYP trips from any data imported from the
  previous app before launch (none exist in a fresh Yolgo database).
