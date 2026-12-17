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
