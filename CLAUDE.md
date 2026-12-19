# Notes for working on this repository

- Texts are English. New texts get no Danish line in `lang/da.json` (the
  owner chose to stop adding them); the Danish already there stays.
- Admin pages show everything open: no `->collapsed()` or `->collapsible()`
  sections or lists (the owner doesn't want folded menus). A test checks it.

- Before preparing a stable, beta or release candidate promotion, complete the
  [release readiness checklist](docs/release-readiness.md#checklist-for-every-release).
  Review README, changelog, documentation, versions and deployment artifacts
  against the actual candidate, not unpublished plans. Do not tag or publish
  until the existing release gates and explicit owner approval are satisfied.

## Development workflow

- Read the current private planning snapshot at https://github.com/paywarr/paywarr-dev/blob/main/CURRENT.md when accessible; historical handoffs are not current status. If unavailable, use current issues and source, and report the gap.
- Reuse native Paymenter settings, routes, checkout, hooks and permissions. Avoid duplicate engines and hardcoded configurable values or user-facing strings; use existing translation/settings conventions. Preserve the existing seasonal exceptions.
- Keep themes and optional features modular. Preserve access guards and provider identity across all themes and integrations.
- Inspect existing implementation before coding. Use scoped test-first changes, feature branches targeting develop, and exact-head green required CI before merge. Never weaken assertions to pass CI.
- Keep work concise: avoid repeating completed audits, coordinate shared files, record PR/SHA/test evidence and unresolved blockers in the planning snapshot after each phase.
- Continue the approved 2.x release numbering. Do not infer publication from a closed issue or changelog. No production customer mutations or live payment tests; no stable/beta promotion without explicit approval.
