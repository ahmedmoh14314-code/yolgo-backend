# Testing and demo

## Backend tests

```bash
php -d memory_limit=512M vendor/bin/pest      # full suite
vendor/bin/pint --test                         # formatting
composer validate --strict --no-check-publish
composer audit --locked                        # security advisories
```

Most tests use in-memory SQLite (`phpunit.xml`). The **MySQL concurrency
tests** (`tests/Feature/Concurrency`, `PasswordResetConcurrencyTest`,
`AtomicIdempotencyConcurrencyTest`) need a MySQL 8.4 server on
`127.0.0.1:3306` (user `root`, empty password); they fail locally without
one and run in CI, which provides a MySQL service.

Highlights:
- `tests/Feature/Journey/TurkeyCarpoolJourneyTest.php` — the full journey
  through the API (register → publish → search → multi-seat request →
  accept → chat → start → complete → rate) in Turkish and English, plus
  overbooking, duplicate, idempotency, authorization, cancellation and
  expiry.
- `tests/Feature/Localization/*`, `tests/Feature/Geo/*`,
  `tests/Feature/Turkey/*`, `tests/Feature/Api/StateConflictReasonTest.php`.

## Fresh database

```bash
php artisan migrate:fresh --seed                          # demo users + trips
php artisan db:seed --class=TurkeyRoutesTripsSeeder       # optional: 132 routes across Turkey
```

Never point these commands at a production database.

## Demo script (local)

1. Backend: `php artisan serve --host=0.0.0.0 --port=8000` and
   `php artisan queue:work` (fresh seeded database).
2. App: emulator build uses `http://10.0.2.2:8000/v1`; a phone on the same
   Wi-Fi needs the PC's LAN address (see `docs/FINAL_MANUAL_SETUP.md` §7).
3. Sign in as **Emre** (`emre.rider@demo.test` / `password123`), search
   İstanbul → Ankara, open a trip (Turkey route map), request 2 seats.
4. Sign in as **Mehmet** (`mehmet.driver@demo.test`) on another device or
   after signing out, open the request, accept it — seats drop, chat opens.
5. Exchange messages; start and complete the trip; rate the driver as the
   rider.
6. Settings → Language → **Türkçe**: the whole app, prices (`1.250 ₺`),
   dates and province names switch; Mehmet's account can stay English to
   show recipient-language notifications.
7. Website: `http://localhost:8000` (EN), with a Turkish browser → Turkish.

Push notifications are visible only after Firebase is configured; without
it, the in-app notification list still updates.

## Admin

The admin API (`/v1/admin`) is unchanged. Create an admin account with
`php artisan admin:create --first=… --last=… --email=… --role=super_admin`
(it asks for any missing value, including the password). `php artisan app:production-check` validates launch-critical
configuration without printing secrets.
