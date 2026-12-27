# Studio V3 production handover

**Claude builds production since 2026-12-26** on `feature/studio-v3`, draft PR #294 on #293 on #292. Nothing is merged, no image is built. State per phase and evidence: [PROGRESS](PROGRESS.md#claude-from-2026-12-26).

| Where | What |
|---|---|
| `themes/paywarr/data/studio/` | The document: rules (`Layout`), look and inheritance (`Look`), CSS (`Css`), menu, links, details, stages, drawing, what extensions add. Works without the editor |
| `extensions/Others/PaywarrThemeStudio/` | Drafts, versions and rights (`Designs`), the preview, the Livewire calls (`Admin/Pages/ThemeStudio.php`), the page (`storyline.blade.php`) |
| `public/paywarr/studio/` | The editor. `workspace` is the editing logic without a page; `frame` the preview; `fields`, `panels`, `dialogs` what is drawn; `editor` puts it together |
| `tests/studio/` | `editor.mjs` logic, `browser.cjs` a stand-in shop in three engines, PHP files for the shop on SQLite and MariaDB |

Open it at `/admin/theme-studio?design=paywarr-default&studio=storyline`, or with *Storyline* in the earlier editor.

**Left (S10):** real phones, a screen reader by ear, real media servers, two or three shop owners trying it, and the owner's word on removing the earlier editor.

The brief below is kept as the list of tasks the prototypes were checked against.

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

When rerunning views.php include the active Seasons card fixture. Each comparison represents a new request.
