# GitHub Workflow

> Branch, PR, and review discipline for both repos (backend + mobile).

## Repos

This project = two GitHub repositories. Both follow the same workflow. Cross-repo changes get extra coordination (see bottom of this doc).

## Branch model

- `main` is always shippable. No direct commits.
- Feature branches: `feature/<short-slug>` (e.g., `feature/phone-verification-otp`)
- Bug branches: `fix/<short-slug>`
- Chore / refactor: `chore/<short-slug>`
- Trust-sensitive work: `trust/<short-slug>` — signals to reviewers that the trust checklist applies

## Commits

- Imperative mood, present tense ("add phone OTP throttling", not "added")
- Subject ≤ 72 chars
- Body explains the **why**, not just the what
- Reference issue / task IDs in the body, not the subject
- Signed-off / co-authored line included for AI-assisted commits:
  ```
  Co-Authored-By: Claude Opus 4.6 (1M context) <noreply@anthropic.com>
  ```

### What NOT to commit
- `.env`, `.env.*` (a hook blocks reading/writing these via Claude)
- secrets, tokens, API keys
- `node_modules`, `vendor`, build artifacts
- IDE/editor settings unless project-wide
- generated files unless explicitly required

### Staging
- Stage files by name. Avoid `git add .` and `git add -A` — they pull in noise and risk leaking secrets.
- Run `git status` and `git diff --staged` before committing. Actually look at it.

## Pull requests

### When to open a PR
- Always. No direct push to `main` even for tiny fixes.

### PR description (required structure)
```
## Why
[1–3 sentences on the problem this solves]

## What changed
[Bullet list of the actual changes]

## Trust-sensitive areas touched
[List from docs/trust-sensitive-areas.md, or "None"]

## How to verify
[Step-by-step manual test plan, or links to automated tests]

## Out of scope / not in this PR
[Things you noticed but deliberately did not fix]
```

### PR size
- Target: < 400 lines diff
- Hard ceiling: 800 lines. If bigger, split it. Reviewers will not catch issues in 1500-line PRs.

## Review gates

Different change types require different review attention.

| Change type | Required reviews |
|---|---|
| Doc / comment / README | Self-merge OK |
| Style / lint fix | Self-merge OK |
| Mobile UI tweak (no flow change) | 1 reviewer |
| New mobile screen | 1 reviewer + manual walkthrough |
| New backend endpoint | 1 reviewer + API contract review |
| Backend service change | 1 reviewer + tests verified |
| Trust-sensitive change | 1 reviewer **AND** explicit security-review pass |
| State machine change | 1 reviewer + audit log verified |
| DB migration | 1 reviewer + rollback plan in PR |
| Cross-repo coordinated change | Both repos' PRs reviewed before either merges |

## Required automated checks

These should block merge once CI exists:
- Lint pass
- Type check pass (TypeScript / static analysis)
- Tests pass
- Build succeeds (mobile bundles, backend boots)

Until CI is set up: the PR author runs all of the above locally and confirms in the PR description.

## What gets blocked at review

Reviewers should NACK any PR that:
- Touches a trust-sensitive area without the trust checklist
- Adds business logic to a controller / route handler instead of a service
- Returns raw model data instead of a serializer/resource
- Skips authorization at the policy/service layer (middleware-only is not enough)
- Hard-codes a string that should be in i18n
- Hard-codes a color that should be a theme token
- Adds a dependency without justification
- Mixes unrelated changes
- Bypasses the API contract (mobile calling an undocumented endpoint, backend exposing data the contract doesn't promise)

## Cross-repo changes

When a feature requires both backend and mobile changes:

1. Open the API contract PR first (in the docs / OpenAPI spec). Get it reviewed and approved.
2. Open the backend PR. Land it (behind a feature flag if the mobile side isn't ready, or release-gated).
3. Open the mobile PR. It can be merged once the backend is reachable in the target environment.
4. Each PR description references the other.

Never:
- Merge a mobile PR that depends on an unmerged backend endpoint
- Merge a backend breaking change before the mobile change that depends on it is ready
- Create a circular dependency where neither side can land first

## Hot fixes to production

- Branch from `main`: `hotfix/<slug>`
- Smallest possible diff
- Same review gates apply, with "trust-sensitive = always" if the bug was in a trust area
- After merge, write a 3-line postmortem in the PR description: what happened, root cause, what prevents recurrence

## Force pushes and history rewriting

- Never force-push to `main`
- Never use `--no-verify` to skip pre-commit hooks
- Force-pushing to your own feature branch before review = OK
- Force-pushing after review started = NOT OK without telling the reviewer
