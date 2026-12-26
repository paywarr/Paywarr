# Studio V3 production handover

S3u: Theme options now connects to the locked Livewire workspace. S3v verifies radius retention and heading weight. Check PHPStan and Firefox on the latest push, then S4. Never route a copy through native publication. See lifecycle.php for storage tests.

**Owner clarification:** implement the parent switch and theme copy prerequisites now in S3. Keep remaining design inheritance and management work in S5/S7. Retain all six native parents and isolate copies from their source drafts.

**S3 in progress** on feature/studio-v3, draft PR #294 on #293 on #292. No merges or builds. S1 introduced guarded drafts, immutable published bodies, schemas and Home/Dashboard contracts. S2 design approved. Detailed evidence and prior CI failures are in PROGRESS.md.

Open /admin/theme-studio?design=paywarr-default&studio=storyline on disposable Paymenter with settings, Studio edit and preview permissions. Customer, Pages and Edit share one workspace. Canvas is approximate. Preview renders server regions with synthetic data. Live media uses the existing private dashboard response. Exercise authorized media fixtures before release.

1. Check gh pr checks 294, including Firefox (grip regression passed at 6afa5fd). Run bash tests/run.sh theme, node --test tests/studio/editor.mjs and node tests/studio/browser.cjs with each Playwright engine. Database tests are wired into the Console overlay for SQLite and MariaDB.
2. S3r added eight page outlines. Six read-only contracts await S9. S3q added stage counts and navigation. S3p added in-frame selection. S3o verified incremental region requests and Livewire cancellation. S3l added placement feedback. S3m added grouped library previews and variant fallback. Finish S3 widget availability, advanced tools, preview fidelity and theme switching, touch and keyboard parity. Compare all S3 criteria in IMPLEMENTATION.md and prototype checks. Emulation does not cover real devices or assistive technology.
3. Continue S4–S10 in dependency order. Keep the matrix, decisions, progress, handover and draft PR current.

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
