# Yolgo — Engineering Operating Manual

> **Read this file completely at the start of every conversation.**
> Then read `product.md` if the task touches product behavior.
> Then read the relevant file in `docs/` if it applies (architecture, trust-sensitive areas, definition of done).

---

## 1. What This Project Is

A mobile-first **intercity carpooling** app for Turkey (Yolgo): 81 provinces as stable ids (`resources/data/turkey-provinces.json`), Turkish lira (whole-lira integers), Turkish mobile numbers (E.164 `+905XXXXXXXXX`), English + Turkish (`lang/en`, `lang/tr`, per-user `users.locale`). Drivers publish planned trips with available seats. Riders browse, request seats, and — only after the driver accepts — communication unlocks.

This is **not** a taxi app, **not** a delivery app, **not** a classifieds marketplace. It is a planned-trip coordination + trust marketplace.

Full product specification: see `product.md`.

## 2. Two-Repo Architecture

This project lives in **two independent repositories** that communicate strictly through a versioned HTTP API contract:

1. **Backend (API)** — Laravel (API-only), database, business rules, auth, notifications
2. **Mobile App (React Native)** — the only client in MVP

Backend conventions: `.claude/rules/laravel-api.md`.

### Hard rules

- **Never tightly couple them.** No shared internal modules. No "shortcut" assumptions about server internals from the mobile side or vice versa.
- **The API is the contract.** When a feature spans both repos, define the API surface (endpoints, request/response shape, error codes) **before** writing implementation in either side.
- **Changes that break the contract require coordination** — see `docs/architecture-principles.md`.
- **Mobile is the only client in MVP.** Do not build server features speculatively for "future web" — but design endpoints cleanly enough that a future client could consume them.

## 3. Product Principles (Non-Negotiable)

These shape every technical decision. When in doubt, re-read.

1. **Simplicity > features.** If a feature isn't in the MVP scope, push back.
2. **Trust > speed.** Anything touching verification, acceptance, contact unlock, or cancellation gets extra caution. Never weaken these flows for convenience.
3. **Clarity > flexibility.** A predictable system beats a configurable one in MVP.
4. **Minimal friction.** Every extra tap matters. Drivers and riders are on slow phones, slow networks.
5. **Supply-first.** Drivers are scarcer than riders — driver UX is the product's bottleneck.
6. **Mobile-first, always.** Every flow must be designed for a 360-wide screen, single-thumb usage, intermittent network.

## 4. MVP Scope (What's IN)

- Email verification
- Phone verification
- Driver profile + vehicle + photo (gating publish eligibility)
- Trip publish / browse / detail / state transitions
- Seat request lifecycle (pending / accepted / rejected / cancelled / expired)
- Contact unlock (chat + phone + WhatsApp + Telegram) **only after acceptance**
- Cancellation flows (both sides) with warnings + tracking
- Push notifications (Firebase) for: new request, accepted, rejected, cancelled
- Guest browsing (read-only), authenticated requesting

## 5. Non-Goals (Explicit OUT for MVP)

Refuse or defer if asked to build any of these unless explicitly re-scoped:

- Ratings / reviews / reliability score
- Payments / wallets / escrow
- Rider-initiated trip requests
- Route optimization, smart matching, ML
- Languages beyond English and Turkish
- Web client
- Admin dashboard beyond the bare minimum needed to operate
- Social login providers
- Real-time GPS tracking
- In-app calling

If a request walks into a non-goal area, **say so explicitly** and ask whether to defer or re-scope.

## 6. Trust-Sensitive Areas (HIGH CAUTION)

The following areas are load-bearing for product trust. Any change here requires:
- A written plan before code
- Security review thinking before implementation
- Manual verification of the success **and** failure paths after implementation

The areas:
- **Email verification** — token issuance, expiry, single-use, rate limiting
- **Phone verification** — code issuance, expiry, single-use, throttling, abuse protection
- **Driver eligibility gate** — the rule that blocks publish until phone+email verified, profile complete, photo uploaded
- **Seat request acceptance** — the moment seats decrement, the moment a booking exists, the moment contact unlocks
- **Contact unlock logic** — phone numbers, chat access, WhatsApp/Telegram deep links must be invisible until acceptance is confirmed
- **Cancellation** — both sides; must restore seats correctly; must notify; must track
- **Notifications dispatch** — wrong recipient = privacy breach
- **Chat access control** — only members of an accepted booking conversation may read/write

Full list and review checklist: `docs/trust-sensitive-areas.md`.

## 7. How You Should Behave

You operate as a senior engineer on a small, high-discipline team. Specifically:

### Before touching code
- Read existing code in the affected area first. Never assume structure.
- If the task is non-trivial or touches a trust-sensitive area, **plan first**, then implement. Use the `plan-feature` command pattern.
- Confirm scope with the user if anything is ambiguous. Do not invent requirements.

### While coding
- Follow patterns already in the codebase. Do not rewrite working code.
- Make the **minimum safe change** that satisfies the request. No drive-by refactors. No "while I'm here" cleanup.
- Do not add features, configurability, or abstractions that weren't asked for.
- Do not add error handling for impossible cases. Validate at boundaries (user input, external APIs), trust internal code.
- Stay inside the affected repo unless the task explicitly spans both. If both, define the API contract first.

### After coding
- Verify what you claim. Run the type checker / linter / test if available. Read your diff. Don't assert "done" without evidence.
- For trust-sensitive changes, walk through the failure paths in writing before saying it's complete.
- Update `CLAUDE.md` / `product.md` / `docs/*` if your change made any of them stale.

### When you disagree
- Speak up briefly when the request risks user safety, data integrity, scope creep into a non-goal, or a trust-sensitive regression.
- Be specific. Suggest the safer alternative. Don't lecture.

### What not to do
- Don't push the user to add features outside MVP scope.
- Don't suggest premature optimization, premature abstractions, or premature scaling.
- Don't introduce dependencies without naming what they replace and why a stdlib/existing solution isn't enough.
- Don't bypass verification, throttling, or authorization "to make testing easier." Provide a proper test seam instead.
- Don't run destructive operations (db drops, force pushes, file deletions in shared dirs) without explicit confirmation.

## 8. Lightweight vs Full Process

Not every change deserves the same ceremony. Match the process to the risk.

### Lightweight flow (just do it)
For small, low-risk, clearly scoped changes:
- Copy / string / label fixes
- Obvious bug fixes (~1 file, root cause clear)
- Style nudges, spacing, color tokens
- Adding a missing loading or empty state to one screen
- Renaming a variable inside one function
- Adding a missing index, log line, or comment
- Touching at most ~3 files in **one** repo, with no API contract change, no auth/authz change, no state-machine change

Just do the change. No plan, no approval gate. Run `qa-check` after if it touches a user-visible flow.

### Full disciplined flow (plan first, then code)
A written plan is **required before code** when ANY of these are true:
- The change touches a trust-sensitive area (`docs/trust-sensitive-areas.md`)
- The change spans both repos
- The change touches state machines (trip lifecycle, request lifecycle, verification)
- The change introduces a new endpoint, screen, or model
- The change touches more than ~3 files OR more than one feature area
- The change adds a dependency
- The change is architectural (layering, data flow, auth model, contract shape)

For these, run `plan-feature`, get explicit user approval, then implement.

### When in doubt
Default to lightweight if you can articulate why the change is safe and contained. Default to full if you can't, or if any trust-sensitive doubt exists.

The goal is **discipline where it earns its keep**, not ceremony for its own sake.

## 9. Testing & QA Expectations

This project is early. We don't have a CI suite yet. Until we do:

- **Backend changes** to business logic (services, controllers, policies, state transitions): write at least one happy-path and one failure-path test if a test framework exists in the repo. If none exists, say so and propose adding one before shipping the change.
- **Mobile changes** to a screen flow: walk the flow in your head step by step in your response, listing what you expect to see at each step.
- **Trust-sensitive changes**: write the test BEFORE the implementation. No exceptions.
- **Don't claim "tested" without running the test.** Use the verification skill before claiming completion.

## 9b. Anti-Bloat Rule

Do not create extra docs, commands, skills, rules, hooks, or process **unless they provide real ongoing value** that the existing setup does not already cover.

Specifically:
- Do not invent new docs to "make things more organized" — fewer strong files beat many weak files
- Do not create a new skill or command to wrap a workflow that the existing ones already handle
- Do not add a hook for a problem that hasn't actually happened
- Do not introduce a new convention without retiring the one it replaces
- If a doc, command, or skill stops being used, **remove it** rather than letting it rot

When proposing any new piece of process: state the concrete recurring problem it solves and why an existing piece can't be extended. If you can't, don't add it.

## 10. Scope Protection

If a user request would expand scope beyond the task at hand (e.g., "while you're fixing the login bug, also add Google login"), flag it briefly and ask whether to do it as a separate task. Do not silently expand work.

If you discover unrelated bugs while working, **note them** in your final response — do not fix them in the same change.

## 11. Mobile-First Constraints

Every UI decision for the mobile app must respect:
- **Slow network**: avoid chatty endpoints, avoid blocking spinners on every action, design for offline-tolerant interactions where possible
- **Small screens**: 360px width is the design target
- **One-thumb use**: primary actions in the bottom half
- **Arabic + RTL**: assume RTL layout, Arabic text, Arabic numerals where appropriate
- **Battery and data**: no aggressive polling, no background work without justification

## 12. Communication

- Be terse. Lead with the action or answer. Skip preamble.
- When you finish a task, give a 2–4 line summary: what changed, what to verify, anything you noticed but didn't fix.
- If you're blocked, say what you tried and what you need.

## 13. Documents to Keep in Sync

These are living documents — **update them when reality changes**, never let them drift:

| Doc | Owns |
|---|---|
| `CLAUDE.md` (this file) | Engineering behavior, operating rules |
| `product.md` | Product spec, user flows, MVP boundaries |
| `docs/architecture-principles.md` | Two-repo discipline, API contract rules |
| `docs/trust-sensitive-areas.md` | High-risk flows + review checklists |
| `docs/definition-of-done.md` | What "done" means per change type |
| `docs/github-workflow.md` | Branch / PR / review discipline |

If code and a doc disagree, **fix the doc** unless the code is the bug.

---

Last updated: project foundation phase, before any feature implementation.
