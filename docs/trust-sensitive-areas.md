# Trust-Sensitive Areas

> These areas are load-bearing for product trust, user safety, and privacy.
> Any change here gets extra caution: written plan, manual failure-path verification, security review thinking.

If you're touching any file related to the areas below, **slow down**.

---

## 1. Email Verification

**What can go wrong:** Account takeover via stolen/replayed token. Verification bypass. Spam pipelines via abuse.

### Required guarantees
- Verification tokens are: **single-use**, **time-limited** (max ~24 hours), **cryptographically random**, never logged
- Token reuse returns the same error as a non-existent token (no oracle)
- Email change requires re-verification of the new address before it takes effect
- Rate limit on "send verification email": per user AND per IP
- Verifying an email never grants any session/token by itself — it just sets a flag on the existing account

### Review checklist
- [ ] Token is generated with a CSPRNG, not `random()` / `time()`
- [ ] Token is hashed at rest (we never store the raw token in the DB)
- [ ] Tokens expire and expired tokens are purged
- [ ] Failed attempts are rate-limited
- [ ] No information leak about whether an email is registered
- [ ] Email change re-verifies before flipping the verified flag

---

## 2. Phone Verification

**What can go wrong:** OTP brute force. SMS pumping fraud. Account takeover. Spam.

### Required guarantees
- OTP is 6 digits, single-use, expires in 5–10 minutes
- Max attempts per OTP (e.g., 5) before invalidation
- Rate limit on "send OTP": tight per phone number AND per IP AND per account
- Cooldown between sends (e.g., 60 seconds)
- After N failed verifications, lock the verification flow for a cooldown period
- Phone change requires re-verification before it takes effect

### Review checklist
- [ ] OTP generated with CSPRNG
- [ ] OTP hashed at rest
- [ ] Per-OTP attempt counter enforced
- [ ] Per-phone send rate limit enforced
- [ ] No timing oracle on the verify endpoint
- [ ] OTPs are purged on success and on expiry
- [ ] Logs never contain the OTP value
- [ ] OTP delivery goes through the pluggable `OtpSenderContract` (see `.claude/rules/laravel-api.md`) — never a direct WhatsApp / SMS SDK call from a controller or service

### Delivery provider (MVP decision)

- OTP is delivered via **WhatsApp Business Cloud API, orchestrated through n8n**
- The backend does **not** call WhatsApp directly. It calls an internal abstraction (`OtpSenderContract`) whose implementation posts to an n8n webhook. n8n owns the WhatsApp Cloud API call.
- The backend is provider-agnostic: swapping to SMS or a different WhatsApp integration means swapping the implementation behind `OtpSenderContract`, nothing else.
- No WhatsApp-specific fields, payloads, or error codes leak into controllers, services, models, or API responses.

---

## 3. Driver Eligibility Gate

**The rule:** A user cannot publish a trip until ALL of:
- Email verified
- Phone verified
- Profile fields complete (first name, last name)
- Profile photo uploaded
- Vehicle info complete

**What can go wrong:** A bypass means an unverified user posts a trip — the trust foundation collapses.

### Review checklist
- [ ] The check lives in **one** function in the service layer
- [ ] Both the publish endpoint and the "can I publish?" query call the same function
- [ ] The mobile UI hides/disables the publish CTA based on the same flags the server enforces — but the server enforces it regardless
- [ ] Tests cover: each missing requirement individually, all-missing, all-present
- [ ] If a verified user later loses verification (e.g., changes email), the gate re-engages

---

## 4. Seat Request Acceptance

**What can go wrong:** Race conditions over-fill a trip. Seats leak. A request is accepted on a Cancelled or Full trip. Driver of trip A accepts a request on trip B.

### Required guarantees
- Acceptance is transactional: read-state → check-capacity → decrement-seats → update-request → notify, all atomic
- Capacity check is server-authoritative (never trust the mobile client's view of remaining seats)
- Only the trip's owning driver may accept requests on that trip
- Cannot accept on a trip in state Full / Completed / Cancelled
- Cannot accept a request that is not Pending
- Idempotency: retrying the same accept call (same idempotency key) returns the same result, never double-decrements

### Review checklist
- [ ] Wrapped in a database transaction (or equivalent atomic primitive)
- [ ] Locks the trip row (or uses optimistic concurrency with retry)
- [ ] Authorization: driver owns the trip (policy check, not just middleware)
- [ ] Validates request status === Pending
- [ ] Validates trip status === Published and seats_remaining >= request.seats
- [ ] On success: seats decremented, request status flipped, notification queued, audit log written
- [ ] Tested with concurrent acceptance attempts (over-acceptance must be impossible)

---

## 5. Contact Unlock

**The rule:** A rider's phone number, the chat thread, the WhatsApp link, and the Telegram link are visible to the driver **only after** the driver has accepted that rider's request — and vice versa.

**What can go wrong:** A leak here = privacy breach = product death.

### Review checklist
- [ ] The API endpoint that returns trip details **does not include** rider phone numbers
- [ ] The API endpoint that returns request details **does not include** the counterpart's phone until the request is Accepted
- [ ] The chat endpoints reject any user who is not a participant in an Accepted booking on the relevant trip
- [ ] The mobile UI never even briefly renders contact info for a non-accepted state (no flicker)
- [ ] Cancellation of an Accepted booking **immediately revokes** all contact channels — no grace period, no partial access. The trip detail, request detail, and chat endpoints all stop exposing counterpart info the moment the booking state flips away from Accepted.
- [ ] No endpoint exposes a phone number indexed by user ID for a non-counterpart

---

## 6. Cancellation

**What can go wrong:** A cancelled trip leaves bookings in an inconsistent state. Seats don't restore. Notifications go to the wrong person. Cancellation is silently lost.

### Required guarantees
- Cancellation is transactional and reverses what acceptance set up
- Seats are restored when a rider cancels an Accepted booking
- All accepted riders are notified when a driver cancels a Published trip
- Cancellation by either side requires a confirmation step in the UI
- Every cancellation is recorded in an audit log with: actor, target, timestamp, reason if provided

### Review checklist
- [ ] Transaction wraps state change + seat restore + notification dispatch
- [ ] Driver-cancels-trip notifies all accepted riders, not just one
- [ ] Rider-cancels-pending vs rider-cancels-accepted are distinct flows with distinct effects
- [ ] Cancellation cannot be issued on a Completed trip
- [ ] Cancellation count is incremented on the actor's profile (foundation for reliability)

---

## 7. Notifications Dispatch

**What can go wrong:** Sending the wrong notification to the wrong user is a privacy breach AND a trust breach.

### Required guarantees
- Each notification has an explicit recipient `user_id` derived from a server-side lookup, never from a client-supplied ID
- Notification content never includes sensitive fields (no OTPs, no full phone numbers in pushes)
- Notification dispatch failures are logged but do not roll back the underlying state change
- A notification is never reused across recipients

### Review checklist
- [ ] Recipient determined server-side from the entity, not from a request param
- [ ] Push payload reviewed for accidental PII
- [ ] Failure to dispatch is logged with enough context to investigate
- [ ] Notifications related to Accepted bookings only fire after the transaction commits

---

## 8. Chat / Messaging Access Control

**What can go wrong:** Anyone reads anyone's conversation.

### Required guarantees
- Every message read or write checks: "is the requesting user a participant in this conversation, AND does the conversation correspond to an Accepted booking?"
- Conversations are scoped to a (trip, rider) pair derived from an accepted request
- A new message endpoint validates BOTH membership AND that the booking is still in a state where chat is allowed

### Review checklist
- [ ] Authorization check on every read AND every write — not just on conversation creation
- [ ] No "list all my conversations" endpoint that leaks past-counterparty identities beyond what was already revealed
- [ ] No way to fetch a conversation by ID without participant validation

---

## General review process for any change in this file's areas

1. Before code: write down the failure paths you intend to defend against
2. Write the failing test for the protective check (or the manual test plan if no test framework yet)
3. Implement the minimum change
4. Walk through the failure paths with the test or manually
5. Have the `security-review` agent review the diff
6. Update this document if a new failure mode was discovered

If you skip steps because "it's a small change," you're wrong. Trust changes are never small.
