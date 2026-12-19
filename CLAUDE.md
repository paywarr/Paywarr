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

## Token-efficient working mode

Act as a senior Laravel, Paymenter, Docker and payment security engineer.
Maximize useful implementation progress while minimizing token consumption.

- Work as one engineer; do not spawn subagents unless explicitly requested.
- Keep planning concise; avoid unnecessary exploration and repeated analysis.
- Read relevant files only and avoid rereading unchanged files.
- Reuse existing architecture, services, components and tests. Do not reinvent Paymenter or Paywarr functionality.
- Batch related changes and fix root causes rather than symptoms.
- Use targeted tests during development and run the full relevant test suite before completion.
- Make routine technical decisions independently; ask when decisions materially affect security, compatibility or functionality.
- Avoid lengthy explanations, progress reports and repeated summaries.
- Never sacrifice payment security, correctness or required verification to save tokens.
- Maintain concise roadmap checkpoints with completed work, remaining tasks and blockers so another engineer can resume without repeating work.
- Commit completed milestones. Do not merge or release without explicit owner approval.

Priority: security > correctness > compatibility > functionality > design.

Final report: changed files, completed phases, test results, blockers, remaining tasks and PR reference.
