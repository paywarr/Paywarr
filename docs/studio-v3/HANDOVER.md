# Claude design handover · Studio V3

S3j: Check Firefox pointer assertion on #294. Exercise phone startup and touch movement. Performance figures are local only. Continue widget library and S3 parity.

S3i: tests/studio/browser.cjs exercises all three grips including Home and End. Next measure the real editor, check #294 and finish S3 parity.

S3h: Run tests/studio/isolation.php on disposable Paymenter data for spending. Continue S3 panel and timing verification. Check #294 for latest CI.

S3g: Local plans tests passed. Check current CI. Next verify invoice totals by owner, year and currency, then editor parity.

S3f: MediaFragments reads the existing dashboard response. Test live authorized fixtures before release. Continue with commerce widgets, editing parity and timing checks. See PR #294 for CI.

S3e: use Preview to inspect the synthetic, server-rendered layout. Verify latest CI via gh pr checks 294. Continue the widget set using only existing authorized provider results, then finish the S3 experience.

S3d: check latest PHPStan, Console and Firefox results. Verify real preview stage changes and account permissions. Recent studio tests are under tests/studio and wired into tests/run.sh, tests/overlay/run.sh and .github/workflows/tests.yml.

S3c: check pointer ordering on Firefox CI before closing the input issue. Content and layout widgets use schema-driven controls. Next focus on the live canvas and signed-in commerce providers.

S3b: verify Firefox workflow and latest checks. Next expand page widgets and grid layout, preview fidelity and real editor interaction tests. The centered canvas still draws local outlines and simulated controls. Wall hover renders server regions. Missing full native preview, incremental updates, per-stage editing, mobile sheets and several S3 tools. No S4–S10 completion claimed.

S3a opt-in via /admin/theme-studio?design=paywarr-default&studio=storyline for staff with settings, Studio edit and preview permissions. Use local disposable Paymenter only. Next verify native server publish and recovery, improve canvas preview and editing, finish S3 matrix before S4. Do not equate synthetic outlines with full theme previews.

Production supersedes the S0 stop. S1a checkpoint on feature/studio-v3. S1b added registry, validator and markers. S1c connects Designs to immutable published bodies. Local Paymenter tests on both databases passed (PROGRESS). Check #294 for PHPStan and Console results. Continue S3 operations and opt-in Studio on this stack. See PROGRESS.md.

> **Design approved, production handed to Codex** (2026-12-26). The owner chose C, Storyline, with the resizable panels and advanced tools of A and the guided setup and ready-made ideas of B.
>
> 1. Read [DECISIONS](DECISIONS.md), [IMPLEMENTATION.md](IMPLEMENTATION.md), then [SPEC.md](SPEC.md). Open the [prototypes](prototypes/README.md); C is the main reference.
> 2. Start with S1: failing tests for the two simultaneous first saves and for all six designs drawing unchanged, then region contracts for Home and Dashboard.
> 3. Keep three things in every phase: staff can always change between customer, all pages and one page without losing anything; the page overview uses outlines and at most one real preview; no row of [the requirements](IMPLEMENTATION.md#7-every-requirement-and-where-it-lands) is dropped without the owner.
> 4. Work on a new branch. No merge, Docker build or release without a new approval. Design questions go back to Claude.
>
> The brief below is kept as the list of tasks the prototypes were checked against.

S0 stops at documentation. After authorization, Claude can explore S2 using the [S1 example and page matrix](../paywarr-studio-v3.md#page-and-component-contracts) while Codex validates contracts. Do not repeat the audit. Review [progress](PROGRESS.md) and [approval gates](DECISIONS.md), confirm the current branch and coordinate files. Reserve docs/studio-v3/prototypes/ for three self-contained interactive demos, local assets, sample data, run instructions and a short comparison. No runtime edits or real requests.

**Design challenge.** Produce three materially different editing workflows. Possible directions are hierarchy-first, canvas-first and command-driven. Keep the same fixtures and tasks so the owner can compare selection, discoverability, error recovery and keyboard effort. Claude owns visual direction and recommends one. Approval precedes production UI.

- Start with a commerce shop. Show Paywarr Default, Meridian, Nova, Ember, Jade and Crimson as parent choices. Preserve their palettes and effects. Distinguish editor light/dark from customer appearance. Existing Studio already has field search, click selection, reorder arrows, preview comparison, history and undo. Retain those affordances.
- Provide a left hierarchy/library, interactive center and searchable right inspector with resizable, hideable panels and fullscreen. Toolbar includes theme, page, desktop/tablet/mobile, scenario, mode, undo/redo, save, preview, publish and history. Show dirty, saving, saved, invalid, conflict and published states. Use visible focus, labeled controls, AA contrast, keyboard move alternatives, announcements and reduced motion. Show 320px customer content and a narrow editor.
- Simple exposes branding, images, type, colors, navigation presets and widget order/visibility. Advanced reveals tree, responsive tokens, variants, conditions, data, reusable sections, motion and constrained CSS diagnostics. Switching preserves selection, advanced overrides and undo stack. Explain inherited values, resets and locked regions. Keep unavailable actions visibly explained.
- Label all fixtures simulated. Cover guest, new, active, expired, unpaid, multiple services, media, ordinary commerce, missing integrations, stale, empty, pending and denied. Include loading and unavailable. Unknown is never zero. No real identities, provider calls, payment forms that submit or live CSS execution.

## Demonstrate in each prototype

1. Duplicate a parent, select a dashboard card on canvas, change branding, switch modes and move a widget across sections by keyboard. Duplicate, hide, undo and reset. Show why membership and checkout totals cannot be removed.
2. Change a grid from two columns to one on mobile. Build a nested menu, reject an unsafe link and preserve required actions. Offer sidebar, top, bottom, dock, collapsible and supported hybrid presets.
3. Bind renewal date with fallback, compare missing and stale media, choose Calm and show reduced motion. Show a rejected CSS import and a recovery path.
4. Save, simulate a concurrent publication, preserve local work, compare a diff and restore a historical version to draft. Simulate publisher and editor-only permissions. Record interaction gaps and trade-offs for owner selection.

When rerunning views.php include the active Seasons card fixture. Each comparison represents a new request. Continue S3 behind the optional editor entry.
