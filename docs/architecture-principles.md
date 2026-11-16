# Architecture Principles

> The non-negotiable rules for how this system is built. Read before any structural decision.

## 1. Two Independent Repositories

The project lives in two repos that ship and version independently:

- **Backend (API)** — server, database, authoritative business rules
- **Mobile App (React Native)** — the only client in MVP

### Hard rules

1. **No shared internal modules.** Each repo is self-contained. No symlinks, no sibling imports, no monorepo shortcuts.
2. **The HTTP API is the only interface.** If the mobile app needs server logic, it goes through an endpoint — never through assumptions about server internals.
3. **Each repo can be cloned, built, and reasoned about alone.** A new engineer touching only the backend should not need to read mobile code, and vice versa.
4. **No leaked implementation detail.** The API never exposes internal column names, ORM artifacts, or database errors. Responses are intentional.

## 2. The API Contract Comes First

When a feature spans both repos, the workflow is:

```
1. Define the API surface  →  2. Implement backend  →  3. Implement mobile
                                       ↓                        ↓
                              (writes endpoint)         (consumes endpoint)
```

Never start at step 3. Never start mobile UI code against an imaginary endpoint.

### What "defining the API surface" means

For each new or modified endpoint, write down:

- **Method + path** (e.g., `POST /v1/trips/{id}/requests`)
- **Auth requirement** (public / authenticated / role-restricted)
- **Request body shape** with field types and required/optional markers
- **Success response shape and status code**
- **All meaningful error responses** with status codes and error codes (not just 400/500)
- **Side effects** (state changes, notifications fired, seats decremented, etc.)
- **Idempotency stance** (is retrying safe?)
- **Rate limit category** if any

This goes in the feature plan (see `.claude/commands/plan-feature.md`) **before** code is written.

## 3. API Versioning

- All endpoints under a version prefix from day one: `/v1/...`
- Adding optional fields, new endpoints, new query params → no version bump
- Removing/renaming fields, changing types, changing semantics → new version + deprecation plan
- Mobile app pins a minimum supported API version

## 4. Backend Layering (whatever the stack)

Whatever framework is chosen, enforce this conceptual flow:

```
Route → Middleware (auth, rate limit) → Controller → Service → Model → DB
                                            ↓
                                       Validator
                                            ↓
                                       Serializer (response shape)
```

- **Controllers are thin.** They validate, call a service, return a serialized response. No business logic.
- **Services own business logic.** State transitions, multi-step workflows, side-effects (notifications, seat decrement) live here.
- **Models are dumb.** Fields, relations, scopes. No "do the booking" methods.
- **Validation at the boundary.** Never trust raw request bodies past the controller.
- **Serializers shape responses.** Never return raw model instances.

## 5. State Machines Are First-Class

The trip lifecycle and request lifecycle are explicit state machines. Treat them as such:

- Define the allowed states and the allowed transitions in one place
- Reject invalid transitions at the service layer with a clear error code
- Never let HTTP-level code "set status to X" — always go through a transition function
- Every transition is logged (audit trail) — even before we have a UI for it

See `docs/trust-sensitive-areas.md` for the specific lifecycles.

## 6. Authorization Is Multi-Layer

Every protected resource gets checked at **two** layers minimum:

1. **Middleware**: is this user authenticated, verified, allowed at this endpoint at all?
2. **Policy / service guard**: does this specific user own/participate in this specific resource?

Examples:
- "Only the driver can accept a request on their trip" → policy check inside the service, not just middleware
- "Only members of an accepted booking can read its messages" → policy check on every message fetch

## 7. Mobile App Architecture (React Native)

- **Screens** are thin. They render and dispatch.
- **Hooks** wrap server state (one per resource family — `useTrips`, `useRequests`, `useMe`, etc.)
- **API client** is one module. All HTTP goes through it. It owns: base URL, auth header, error normalization, network-error handling.
- **Auth state** is one source of truth. Token in secure storage (Keychain / EncryptedSharedPreferences). Never `AsyncStorage` for tokens.
- **No business logic on the client.** The client renders state and posts intents. It does not decide whether a booking is valid.
- **State libraries**: prefer one server-state library (TanStack Query is the default unless overridden) and React Context for cross-cutting client state (auth, theme). No Redux unless justified.

## 8. Error Contract

The API returns a consistent error shape:

```json
{
  "error": {
    "code": "machine_readable_string",
    "message": "Human-readable message in the request language (Accept-Language)",
    "reason": "trip_edit_window_closed",
    "details": [
      { "field": "phone", "code": "invalid_format", "message": "..." }
    ]
  }
}
```

The mobile client reads `error.code` (and, for 409s, `error.reason`) for branching, never `error.message` — messages are translated.

`reason` is optional and only present on `state_conflict` responses. It is a stable, language-neutral sub-code; status and `code` are unchanged:

| reason | when |
|---|---|
| `trip_edit_window_closed` | editing a trip with accepted riders < 4h before departure |
| `trip_seats_exceed_capacity` | available seats above vehicle capacity |
| `trip_seats_below_accepted` | available seats below already-accepted seats |
| `trip_ended` | editing a completed/cancelled trip |
| `trip_already_cancelled`, `trip_already_completed`, `trip_expired`, `trip_in_progress` | cancelling a trip in those states |
| `trip_cannot_start`, `trip_not_in_progress`, `trip_invalid_transition` | illegal start/complete/other transitions |
| `trip_unavailable`, `trip_departed`, `not_enough_seats`, `duplicate_request` | creating/accepting a seat request |
| `request_not_pending`, `request_not_cancellable`, `booking_cancel_window_closed`, `seat_request_invalid_transition` | seat request actions |
| `vehicle_required`, `vehicle_photo_limit_reached` | driver vehicle photos |
| `email_already_verified`, `email_unchanged`, `email_taken` | changing email |
| `user_not_suspended`, `case_not_about_user`, `case_not_about_trip`, `case_not_open`, `case_already_closed` | admin API |

Common codes (define more as needed, never invent ad hoc):
- `unauthenticated` (401)
- `forbidden` (403)
- `not_found` (404)
- `validation_error` (422)
- `rate_limited` (429)
- `state_conflict` (409) — e.g., trying to accept an already-full trip
- `verification_required` (403 with this code) — e.g., trying to publish without phone verified
- `idempotency_conflict` (409) — same `Idempotency-Key` replayed with a different request body
- `otp_not_found` (404) — no active OTP for the authenticated user
- `otp_invalid` (422) — OTP code does not match; attempt counter incremented
- `otp_expired` (422) — OTP code past its TTL
- `otp_too_many_attempts` (422) — per-OTP attempt ceiling reached; new code must be requested
- `driver_not_eligible` (403) — user has not completed all publish prerequisites (verification, photo, vehicle)

## 9. Idempotency

State-changing endpoints that the mobile app might retry on flaky networks must be idempotent:
- Accept a client-supplied `Idempotency-Key` header
- Same key + same body within a window returns the original result, not a duplicate

Critical for: send-request, accept-request, cancel.

## 10. No Premature Optimization

- No microservices. One API service.
- No GraphQL. REST.
- No event bus / queue / Redis until there's a measured need. (Notifications dispatch is the one likely exception — design it queue-friendly from day one even if it runs synchronously initially.)
- No CDN, no edge functions, no SSR, no caching layer until there's a measured need.

## 11. Observability From Day One (Lightweight)

Even before traffic exists:
- Structured logging (JSON, with request ID)
- An audit log table for state transitions on trip + request + verification
- A way to read logs in production (even if it's just SSH + tail)

This is cheap to add now and impossible to retrofit later when something goes wrong in prod.

## 12. Secrets

- Never read or write `.env` files via Claude tool calls (a hook enforces this)
- Secrets live in environment variables, not code, not commits
- Never log secrets, tokens, OTP codes, or password hashes
