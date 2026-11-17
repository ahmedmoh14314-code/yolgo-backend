# Yolgo — backend

Laravel API, admin API and public website for **Yolgo**, an intercity
carpooling app for Turkey: drivers publish planned trips between provinces,
riders request seats, the driver accepts or declines, and chat unlocks only
after acceptance. Not a taxi or ride-hailing service.

Mobile app: [`yolgo-mobile`](https://github.com/ahmedmoh14314-code/yolgo-mobile).

## Stack

PHP 8.4 · Laravel 13 · MySQL 8.4 (SQLite for most tests) · Sanctum tokens ·
Pest · database/Redis queues · Firebase Cloud Messaging (kreait) · Vite
(public website).

## Quick start (local)

```bash
composer install
cp .env.example .env        # local placeholders only — never production values
php artisan key:generate
touch database/database.sqlite   # DB_CONNECTION=sqlite in .env.example
php artisan migrate --seed       # Turkish demo data (see docs/TESTING_AND_DEMO.md)
npm ci && npm run build          # public website assets
php artisan serve --host=0.0.0.0 --port=8000
php artisan queue:work           # notifications are queued (QUEUE_CONNECTION=database)
```

Demo accounts (password `password123`): `mehmet.driver@demo.test`,
`ahmet.driver@demo.test`, `ayse.driver@demo.test`, riders
`emre|can|burak|murat|elif|zeynep.rider@demo.test`.

## What lives where

| Area | Location |
|---|---|
| API routes (`/v1`) | `routes/api.php`; admin API `routes/admin.php` (`/v1/admin`) |
| Error envelope (`error.code`, `error.reason`, `details`) | `bootstrap/app.php`, `app/Support/ApiResponse/ErrorEnvelope.php` |
| Trip / seat-request state machines | `app/Support/StateMachines` |
| Notifications (database + FCM) | `app/Notifications`, `app/Services/Notification/NotificationDispatchService.php` |
| Languages (en, tr) | `lang/en`, `lang/tr`, `app/Http/Middleware/SetLocale.php` |
| Turkey: provinces, phone, currency | `resources/data/turkey-provinces.json`, `app/Support/Geo`, `app/Support/Phone`, `config/yolgo.php` |
| Public website | `resources/views`, `resources/css`, `public/images` |

## Documentation

- [Architecture principles & error contract](docs/architecture-principles.md)
- [Localization (English/Turkish)](docs/LOCALIZATION.md)
- [Turkey configuration: provinces, TRY, +90](docs/TURKEY_CONFIGURATION.md)
- [Notifications](docs/NOTIFICATIONS.md)
- [Authentication](docs/AUTHENTICATION.md)
- [Testing and demo](docs/TESTING_AND_DEMO.md)
- [**Final manual setup (owner actions)**](docs/FINAL_MANUAL_SETUP.md)
- [**Final project status**](docs/FINAL_PROJECT_STATUS.md)
- [Trust-sensitive areas](docs/trust-sensitive-areas.md), [Definition of done](docs/definition-of-done.md), [GitHub workflow](docs/github-workflow.md)

## Quality gates (CI: `.github/workflows/backend-quality.yml`)

`composer validate --strict` · `composer install` · `npm ci && npm run build` ·
full Pest suite on MySQL 8.4 · `pint --test` · `composer audit --locked` ·
`php -l` · `git diff --check`.
