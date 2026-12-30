# Paywarr repository instructions

Read [CLAUDE.md](CLAUDE.md) for shared engineering, design, localization and CI rules. Apply the same rules to Codex. For Studio V3, follow the checkpoint procedure below.

## Studio V3 checkpoints

Read [the audit](docs/paywarr-studio-v3.md) and docs/studio-v3/{PROGRESS,HANDOVER,DECISIONS}.md. Check git status, branch, remote heads, open PRs and exact revision checks. Resume verified work without repeating it. Coordinate file ownership first. Claude owns production, tests and design since 2026-12-26 (the owner's decision); Codex coordinates before changing the same files. Work from current develop on a dedicated branch. Never edit main, stable, latest or beta.

At each meaningful milestone and before expensive work, save changes and refresh progress, decisions and handover. Record phase, branch, last verified SHA, files and purpose, evidence, bugs, blockers, approvals, next steps and PR/issue/run links. Commit scoped changes descriptively, push and update the draft PR with the resulting SHA and checks. Use the PR for the current tip to avoid a self-referencing commit. Never commit secrets or customer data. Store prototypes, assets and specifications in the repository.

Use test-first implementation and targeted checks. No Docker builds between phases. Require full applicable CI on the exact merge revision. No merge, deployment, release or image publication without explicit owner approval. Prepare one combined Dev release after all approved phases. Respect the current phase stop.
