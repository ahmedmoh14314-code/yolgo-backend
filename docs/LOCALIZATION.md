# Localization (English and Turkish)

English is the default and fallback language; Turkish is complete. Both are
left-to-right.

## How the language is chosen

| Content | Language used |
|---|---|
| API responses (validation, errors, success messages) | The request's `Accept-Language`, negotiated by `App\Http\Middleware\SetLocale` against `app.supported_locales` (`APP_SUPPORTED_LOCALES=en,tr`). Unsupported or missing → `app.default_locale` (`APP_LOCALE`, English). Response carries `Content-Language`. |
| Public website | Same middleware (browser `Accept-Language`). |
| Push notifications and emails to a user | The **recipient's** `users.locale` (set by the mobile app via `PATCH /v1/auth/me {"locale":"tr"}`), through `User::preferredLocale()`. Never the language of whoever triggered the event. Unset/unsupported → default. |
| Mail to the Yolgo team (support/contact forms) | Always the default locale. |
| Queued jobs | Each worker job starts from the default locale (`AppServiceProvider::resetLocaleBeforeQueuedJobs`); `sync` jobs keep the request locale. |

`app.default_locale` is deliberately separate from `app.locale` (which
`App::setLocale()` mutates) so no request or job can inherit a previous
locale.

## What is never translated

Error `code`s and `reason`s, status/enum values, JSON field names, province
ids (`istanbul`), currency codes. Province **display names** are added as
`*_city_name` fields, localized per request.

## Files

`lang/en/*.php` and `lang/tr/*.php` (errors, auth, trips, seat_requests,
drivers, ratings, reports, chat, support, admin, common, notifications,
mail, site) plus Turkish framework files (`validation`, `passwords`,
`pagination`). Placeholders use Laravel's `:name`. In Turkish, never attach
a case suffix to a placeholder (`Sürücü :driver …`, not `:driver'in`).

## Adding a string

1. Add the key to `lang/en/<group>.php` and `lang/tr/<group>.php`.
2. Use `__('group.key', ['name' => $value])`.
3. Keep keys and placeholders identical in both files —
   `tests/Feature/Localization/TurkishLocalizationTest.php` checks every
   group has a Turkish file.

## Adding a language

Create `lang/<code>/` with every group, add the code to
`APP_SUPPORTED_LOCALES`, and add the language to the mobile app
(`src/i18n`). Only left-to-right languages are supported by the app.

## Tests

`tests/Feature/Localization/LocalizationTest.php` (negotiation, fallback,
leakage, contract neutrality) and `TurkishLocalizationTest.php` (Turkish
API copy, preference storage, mixed-language participants, emails).
