# Notifications

## Flow

Domain service commits the state change → `NotificationDispatchService`
picks the recipient (one audited place) → `$user->notify(...)` → the
notification is **queued** (`ShouldQueue`) → a worker runs the `database`
channel (in-app list) and the `fcm` channel (push) → the mobile app shows
it (foreground banner, background/closed system notification) and routes a
tap to the right screen.

| Event | Notification `type` | Recipient |
|---|---|---|
| New seat request | `seat_request_created` | driver |
| Request accepted / declined | `seat_request_accepted` / `seat_request_rejected` | rider |
| Booking withdrawn / cancelled | `booking_cancelled` | the other party |
| Trip cancelled | `trip_cancelled` | accepted riders |
| Trip started / completed | `trip_started` / `trip_completed` | accepted riders |
| Trip expired / auto-completed by the system | `trip_expired_by_system` / `trip_auto_completed_by_system` | driver |
| New chat message | `new_message` | the other participant |
| Admin message | `admin_broadcast` | targeted users |

Payload `data` carries only ids and the type (plus first names where the
UI needs them) — never phone numbers or emails (asserted by tests). All
FCM `data` values are sent as strings.

## Language

Rendered in the recipient's `users.locale` (see `docs/LOCALIZATION.md`);
province names in route texts follow that language.

## Reliability

- Notifications are dispatched **after** the database commit (tested under
  MySQL concurrency).
- `FcmChannel` never throws: Firebase errors are logged and the in-app copy
  is unaffected, so a failed push never retries the whole job (which would
  duplicate the in-app row).
- **Firebase not configured** (no service account): the channel logs one
  warning and skips only the push; in-app notifications still arrive
  exactly once.
- Invalid/unknown device tokens reported by Firebase are pruned.
- Device tokens: `POST /v1/me/devices` (upsert, bumps `last_seen_at`),
  `DELETE /v1/me/devices` on sign-out; the app retires a rotated token.

## Running locally

`QUEUE_CONNECTION=database` → run `php artisan queue:work`. Without a worker
nothing is delivered. Pushes additionally need Firebase (see
`docs/FINAL_MANUAL_SETUP.md` §1).

## Tests

`tests/Feature/FcmChannelTest.php`, `tests/Feature/Notification/*`,
`tests/Unit/Notification/*`, `tests/Feature/Trip/TripLifecycleNotificationTest.php`,
`tests/Feature/Localization/*` (recipient language), mobile
`src/hooks/__tests__/useFcm.test.tsx` and
`src/notifications/__tests__/notificationNavigation.test.ts`.

**Real device delivery has not been verified** — it requires the owner's
Firebase project.
