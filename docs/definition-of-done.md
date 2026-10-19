# Definition of Done

> What "done" means before you say a task is finished.

## Universal (every change)

- [ ] The change does what was asked, and **only** what was asked
- [ ] Existing patterns followed; no drive-by refactors
- [ ] No `console.log`, `dump()`, `dd()`, `print()`, debugger statements in committed code
- [ ] No commented-out code
- [ ] No new dependencies added without justification
- [ ] If a doc became stale, the doc is updated
- [ ] You can describe in 2 sentences: what changed, why, what to verify

## Bug fix

Universal +
- [ ] Root cause identified, not just symptom
- [ ] A regression test exists OR a manual reproduction recipe is in the PR description
- [ ] You verified the fix actually fixes the reported case (not just compiles)
- [ ] You checked for the same bug pattern in nearby code

## New endpoint (backend)

Universal +
- [ ] Auth + role + rate-limit middleware applied as appropriate
- [ ] Validation at the boundary (no `$request->all()` / unchecked body parsing)
- [ ] Authorization check in the service/policy layer (not just middleware)
- [ ] Response is shaped through a serializer / resource (no raw model)
- [ ] State changes wrapped in a transaction if multi-step
- [ ] Error responses use the standard error shape with proper status codes
- [ ] Endpoint added to the API contract doc / OpenAPI if one exists
- [ ] At least one happy-path and one auth-failure test

## New screen (mobile)

Universal +
- [ ] Renders correctly at 360px width
- [ ] Renders correctly in RTL with Arabic text
- [ ] Loading state, empty state, error state all handled (not just success)
- [ ] No hard-coded strings — uses the i18n/strings file
- [ ] No hard-coded colors — uses the theme tokens
- [ ] No tight coupling to a specific server response shape — goes through the API client + a hook
- [ ] Touch targets ≥ 44px
- [ ] No infinite spinner if the API call fails
- [ ] Manually walked through: empty state, populated state, error state, slow network

## Trust-sensitive change

Universal + endpoint/screen checklist as relevant +
- [ ] A written plan was approved before coding
- [ ] Each failure path in `docs/trust-sensitive-areas.md` for this area was walked through manually or covered by a test
- [ ] The `security-review` agent reviewed the diff
- [ ] No new way to bypass verification, authorization, or rate limiting was introduced
- [ ] Logs do not contain secrets, OTPs, tokens, or full phone numbers
- [ ] You can articulate, in writing, what an attacker could try and why it would fail

## State machine change

Universal +
- [ ] All transitions still go through the central transition function
- [ ] No "raw" status writes anywhere in the diff
- [ ] Each new transition has a test for the success case AND for at least one rejection case
- [ ] Audit log entry is written on every transition

## Database change

Universal +
- [ ] Migration is reversible OR explicitly documented as one-way with a backup plan
- [ ] No `NOT NULL` column added without a default
- [ ] Indexes added for any new columns used in WHERE / ORDER BY
- [ ] Foreign keys declared explicitly
- [ ] Rollback path confirmed in your head (and in the PR description)

## Cross-repo change (backend + mobile)

Universal +
- [ ] API contract was defined in writing **before** code in either repo
- [ ] Backend change shipped first (or behind a flag) so mobile can't call an endpoint that doesn't exist
- [ ] Mobile change is backward-compatible with the previous API version where possible
- [ ] Both repos' commit messages reference the contract change

---

## Anti-checklist (these are NOT "done")

- "It compiles" → not done
- "Tests pass locally on the happy path" → not done if failure paths weren't walked
- "I think it should work" → not done
- "I'll add tests later" → not done
- "It works in my dev env" without verifying the production-relevant config → not done
- "The user said it's fine" → if it violates a trust-sensitive rule, still not done — escalate
