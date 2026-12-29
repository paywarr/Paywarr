# Studio V3 checkpoints

Branch `docs/studio-v3-s0` from develop `1e1e6d11a98fc9cbbcf5be15ab6dac61b8728956`. Current immutable tip and checks are on the draft PR. Verify with git rev-parse HEAD and gh pr checks before resuming.

- S0 inventory complete in docs/paywarr-studio-v3.md. Reviewed #177 and #245 targeting develop, #270 remains open. Static review found possible null revision overwrite. No runtime reproduction.
- From repository root, `sh tools/build-theme-packs.sh theme-packs themes/paywarr ../scratch/packs` succeeded for six designs in a fresh staging directory. Use a new empty directory on rerun.
- Inventory commit 17fdfc08c9bf1de6f195bb02977fbb7ea5c06856 passed [draft CI](https://github.com/paywarr/Paywarr/actions/runs/51958438241). [Draft PR #292](https://github.com/paywarr/Paywarr/pull/292) records the current tip and subsequent checks separately.
- S0 documentation complete. docs/paywarr-studio-v3.md contains the audit, proposal and S0–S10 gates. HANDOVER.md defines Claude tasks. DECISIONS.md tracks approvals. docs/platform-roadmap.md links the gates. AGENTS.md and CLAUDE.md share checkpoint rules.
- Verification: git diff --cached --check and Python local link, JSON example, phase and pack assertions passed. No runtime, device, payment or load testing in S0. No implementation or release.
- Stop here. No S0 blocker. After owner scope approval, check #177 for instructions and #245 for Seasons overlap, fetch develop and branch from its updated tip. Codex first adds failing six-pack region and stale publication tests, then validates the adapter. Claude can use the mock contract for three prototypes. Verify S1 schema before final S2 selection.

## S1–S2 design (Claude)

Branch `design/studio-v3-prototypes`, stacked on S0 commit b9f257a (draft PR #292, [CI 51958843635](https://github.com/paywarr/Paywarr/actions/runs/51958843635) success on that revision). Owner authorised S1–S2 design on 2026-12-26 and a stop before production code. Nothing outside `docs/` is changed.

| Milestone | State | Evidence |
|---|---|---|
| Shared core and prototype A, Professional Canvas | Done | `node docs/studio-v3/prototypes/check.cjs a-canvas`: all passed. Pictures in `screenshots/a-canvas` |
| Prototype B, Guided Creator | Done | `check.cjs b-guide`: all passed. Pictures in `screenshots/b-guide` |
| Prototype C, Creative Studio: Storyline | Done | `check.cjs c-storyline`: all passed. Pictures in `screenshots/c-storyline` |
| Comparison and recommendation (C) | Done | [DESIGN.md](DESIGN.md) |
| Specification | Done | [SPEC.md](SPEC.md) |
| Architecture changes, contracts, acceptance | Done | [IMPLEMENTATION.md](IMPLEMENTATION.md) |

**Approved by the owner on 2026-12-26:** C, Storyline, with panels and advanced tools from A and guided setup and ideas from B ([decisions](DECISIONS.md#owner-decisions-made)). Prototype C then got the view switch Customer, Pages, Edit and light page outlines with one real preview at a time; `check.cjs` covers both.

**Design is finished. Codex takes over production** at S1 in [IMPLEMENTATION.md](IMPLEMENTATION.md#5-phases-with-acceptance), after reading the gates still open in [DECISIONS](DECISIONS.md#owner-decisions-still-open). No merge, Docker build or release is approved.

Not tested: real people, real phones, Safari, Firefox, a screen reader. No production code, migration, image or release. Known runtime issue for S1: the null-revision overwrite in `Designs`.

## Production · feature/studio-v3

Owner authorized production. Base #293 9998602d includes #292 b9f257a and develop 1e1e6d11. Both draft gates passed on those heads. Keep the stack unmerged. Current tip and CI on the implementation PR.

S1a: Designs.php and ThemeStudio.php load and check a snapshot even without a draft. Updated docker/smoke-test.sh stale publish/save coverage. php tests/studio/revisions.php failed before revision() existed, now passes with PHP 8.4.28. PHP lint and bash -n docker/smoke-test.sh pass. Smoke and concurrent database tests still required. Local CLI in /workspace/scratch/php outside Git.

S1b after 143dddd · PR #294. Shared themes/paywarr/data/studio/Layout.php, region.php and common grid styles, Home and Dashboard in six packs. php tests/studio/contracts.php initially failed without Layout, now passes 30 marker checks and 15 invalid cases. Initial PHP lacked curl, staged the matching extension outside Git. PATH=/workspace/scratch:$PATH bash tests/run.sh theme passed 27/27 and crypto checks. Real Blade equivalence and writer integration pending.

S1c after 0362ebf. Designs, Documents, region reader and additive paywarr_layouts migration now share draft and immutable published references. PHP lint, shell syntax and tests/run.sh theme passed locally. Dev image pull failed during extraction (Docker VFS out of space), no image built. Added tests/studio/race.sh and lifecycle.php to disposable Console overlays for both DBs. Await exact-head CI before claiming these. Run 51966236586 cancelled on push. Pending full-render comparison, recovery for unreadable drafts, old body cleanup, S3–S10.

S1 verification after 46abf63. Recovered from Docker space failure using checksum-verified Paymenter 1.6.1 release, PHP 8.4.28, SQLite and MariaDB 11.8.9 in /workspace/scratch. Both passed migrations, tests/studio/race.sh (one saved, one conflict), lifecycle.php and views.php via artisan tinker. All 12 Blade fragments matched native bytes and retained content with 30 added regions. Stripping markers matches 9998602d sources. This covers Home and dashboard.content, not a complete HTTP browser flow. Reproduce in disposable tests/overlay/run.sh console on each DB. Run 51967004120 PHPStan caught missing layout PHPDoc and unhandled renderer match, corrected here, rerun pending. No merges.

S1 fixture correction after d328c11: PHPStan passed. Both Console jobs in 51967449999 passed the lifecycle marker then failed the Crimson byte comparison. Reproduced locally by enabling a Seasons card. Its stylesheet emits only once per request. tests/studio/views.php now resets the two request flags before each independent rendering, retaining exact byte assertions. SQLite with Seasons card and MariaDB passed. S3 state and role tests in development.

S1 draft gate passed at e3bd6a1, run 51967876445 including both Console databases, PHPStan and all theme jobs. Earlier pushes superseded runs 51966491840, 51967004120 and 51967449999.

S3a partial: public/paywarr/studio workspace, editor and CSS plus ThemeStudio Livewire actions and Storyline opt-in view. Role grants registered in PaywarrThemeStudio. Preview::regions serves validated synthetic regions only. Initial missing-module, locked descendant, missing permission and browser selection failures corrected. node --test tests/studio/editor.mjs 4/4, Chromium tests/studio/browser.cjs with mocked transport and Paymenter access.php passed. Local real Chromium sign-in, add Text, autosave and reload passed against SQLite (missing Console static files on first smoke run, now copied). Pending live preview fidelity, stage policy, actual UI drag/keyboard parity, additional widget schemas, conflicts, advanced controls, cross-browser and remaining matrix. No production rollout.

S3b after e621205 (draft gate passed, run 51968660365). Local SQLite Paymenter Chromium published a test text node and found it on /dashboard. Browser reported a certificate failure for an external resource, local Console assets copied. S3b added theme palette, customer samples, alternate dashboard markers, canvas keyboard movement and legacy draft permission check. Local tests/run.sh theme 27/27, editor.mjs 4/4. Chromium and Playwright WebKit passed the isolated browser test including mouse vs keyboard order, one lazy frame, undo and 320px editor width. Firefox failed to launch locally (read-only uid_map), added CI coverage. No physical devices or assistive technology tested. PHP 8.4.28 tests/studio/measure.php (500 warm validations and renders) p50/p95 milliseconds 1 node 0.009/0.009, 20 nodes 0.066/0.082, 60 nodes 0.188/0.257. Excludes HTTP, SQL and browser. Remaining S3 scope in HANDOVER.md.

S3c after 56d8187. Extended Layout, common.css and workspace fields to ten content/layout types. Tests catch missing renderers, unsafe button targets, nested sections and missing image descriptions. Firefox in run 51969302806 found drag order unchanged. Replaced HTML drag events with pointer capture and release coordinate lookup. Chromium and Playwright WebKit passed the same test. PHP theme suite, four editor tests and real MariaDB lifecycle/views passed locally. Firefox rerun pending. Images reference native theme assets only. Data widgets and touch handles remain pending.

S3d after 8cc149e. Run 51969686631 browser step passed including Firefox. PHPStan did not know Paymenter's theme() helper, added its source to scanFiles. Audience.php resolves current user relationships, stage precedence and synthetic fixtures. Four account widgets plus stage visibility on the Storyline strip and inspector. S3 needs these stage predicates for the approved interaction, other S6 predicates still pending. Local tests/studio/isolation.php on Paymenter SQLite and MariaDB passed with two accounts, no extra queries for 20 repeated reads and samples. Theme, audience and contract tests passed. 5/5 editor tests including stroke undo, Chromium and WebKit isolated tests passed. No claim for live providers or complete S3.

S3e after 7f84467: synthetic server-rendered Preview on the canvas and optional wall frame, sandbox without scripts, exact-origin redirect handling and no-referrer. tests/studio/preview.php passed (no SQL during render), isolated Chromium/WebKit tests passed including stage undo. Real Chromium against local Paymenter showed Family in Active, omitted it for Guest, retained public text and saved the draft. Local external certificate error persists. Run 51970140096 PHPStan surfaced an unrelated hook type conflict when scanning all Paymenter helpers. Replaced that scan with design-specific image lookup through config(), preserving analysis settings. Full native page fidelity and incremental frame patching remain pending.

S3f. Draft gate green at 41c81ea (51970612900). Added six dashboard media widgets across six packs. Theme suite, five Node tests and Paymenter SQLite views, preview and isolation passed locally. No live provider or device testing. Verify latest CI, then continue S3 commerce widgets and editor parity.

S3g. Home plans reuse filtered storefront cards. Nested count, escaping and empty shelves tested. Local theme suite and Paymenter SQLite views, preview and isolation passed. PHP-only validate/render p95 0.035/0.164/0.329 ms for 1/20/60 nodes (500 runs, no HTTP or DB). Check #294 CI. Next add paid totals, verify browser behavior and remaining S3 parity.

S3h. Paid this year scoped to active identity and grouped by currency. SQLite and MariaDB isolation tests passed with separate owners, failed payments, refunds, previous year and repeated reads. Local theme suite passed. Earlier CI superseded by pushes. Next verify panel behavior, editor budgets and current CI.

S3i. All three grips tested by mouse and keyboard including limits and persisted preferences on Chromium and WebKit, mocked transport, 320–1440px workspace. Firefox awaits CI. No device or screen reader verification. Next measure live Paymenter timings and address editor parity.

S3j. Mobile drawers and initial phone preview. Chromium/WebKit passed 320px modal and workspace tests. Firefox CI ca75cf9 missed the footer grip near the rounded edge (150 vs 170), rerun using center. Local Chromium + Paymenter SQLite, eight trials on a small draft: edit 16–34 ms and Pages 23–49 ms through two animation frames, no POST before focus in 330 ms, focus to iframe srcdoc 670–1208 ms. One confirmed manual save 288 ms. Unrelated certificate error in browser log. No physical device or screen reader. Next verify CI and touch handles.

S3k. Added touch handles to canvas parts. Chromium emulated touch moved the second component before the first. Chromium/WebKit passed 320px cold mount, phone default, collapsed strip, view changes and existing controls. Firefox CI rerun pending. Next verify CI, widget previews and remaining S3 interaction parity.

S3l. Placement feedback uses the same workspace operation in validation-only mode, including entire nested subtrees. Matched server errors for placement, depth and capacity. Six Node tests, local theme suite, Chromium and WebKit and MariaDB views, isolation, preview and lifecycle passed. SQLite views, preview, isolation and policy also passed. CI browser step including Firefox passed at 6afa5fd (job 160806391040). Verify new head separately. Next improve the themed library and remaining S3 parity.

S3m. Search by category or name, grouped miniature previews, placement guidance and pack-specific variants with fallback. Initial shared-theme test refused hard-coded design names. Moved declarations to pack data. Theme suite, installer including interrupted installs, Chromium, WebKit and SQLite six-pack views passed. Firefox browser step passed at d1be8c7. Check CI at new head. Next verify preview parity and remaining S3 requirements.

S3n. Abort superseded preview actions with Livewire cancellation scoped to studioPreview. Chromium + Paymenter SQLite focus change: one aborted POST, one iframe, subsequent draft save confirmed. External certificate warning remains in local browser. Six Node tests plus Chromium and WebKit mocked transport passed. Next check CI, preview isolation and incremental rendering.

S3o. Preview requests now send only changed regions for one synthetic page. Seven Node tests and SQLite/MariaDB preview tests passed. Real local Chromium + Paymenter SQLite saw main and end, then main alone, confirmed edited text, undo and save. Cancellation retest passed. Client still replaces the inert frame. Next verify CI and improve canvas fidelity, selection and protected slot rendering.

S3p. Select parts in inert Preview and replace changed regions in place. Chromium/WebKit tests checked selection, updated text, frame identity and removal of script and image markup without resource requests. Local Chromium + Paymenter SQLite preview delta and save retest passed. Verify current CI, including Firefox. Next address protected slots, real theme fidelity and remaining S3 parity.

S3q. Six pack Chromium smoke (6aabde7, local Paymenter SQLite) found two outlines and one frame per pack. Single focus-to-srcdoc observations in ms: default 707, Crimson 675, Ember 757, Jade 708, Meridian 638, Nova 681. MariaDB lifecycle, isolation, preview, access, views and two-writer race passed. Added visible counts, filtered strip rows, parent selection, Ctrl K and staged Escape. Eight Node tests and Chromium/WebKit harness passed. Verify latest CI, then continue S3 parity.

S3r. Eight lightweight outlines. Six are read-only pending S9, no preview on focus. Fixed slots explain protected placement on click and drop. Server refuses slot overrides with matching messages. Local theme suite, Chromium and WebKit (including keyboard duplicate/hide/delete/undo), SQLite preview and views passed. Check exact-head CI before advancing. Outstanding S3 includes full native preview fidelity and theme switching with retained overrides.

S3s. At 2bf202b, eight outlines and one frame per pack on local Chromium, focus to srcdoc 620–838 ms across six designs. Two Nova tabs on SQLite showed conflict, kept local losing edits and reloaded the winner. SQLite Crimson lifecycle and race passed. Local reduced-motion check found inherited border transitions. Scoped override passed Chromium/WebKit and real local Chromium across three modes at 320/390/768/901/1024/1280/1440. Firefox CI step passed before motion fix. Next implement owner-approved S3 parent switch and copy prerequisites. Verify head CI.

S3t. Named copies use the same write-first transaction, extension settings and immutable body store as native drafts. SQLite (Crimson) and MariaDB (Default) lifecycle tests cover creation collision, stale update, parent change and source isolation. Theme suite and MariaDB race passed. Next connect copy selection, undo, parent controls and override retention. Activation and history remain S7 per owner.

S3u. Theme options creates independent draft copies and allows parent switches with undo. Named saves use locked per-copy revisions. Only palettes reach the browser. Nine Node tests, Chromium/WebKit harness passed. Real Chromium + SQLite created Harbor winter, changed to Meridian, saved, reloaded and previewed successfully. Copies are drafts until S7. Next add explicit radius/weight prerequisites, check CI and verify retention.

S3v. Strict radius and heading weight schemas with native rendering and Simple/Advanced controls. Theme suite, ten Node tests, Chromium/WebKit harness passed. Real Paymenter SQLite Chromium copy switched to Meridian and retained 14px on reload. PHPStan on 419d9ad flagged nullable arrays used as booleans. Changed both guards to explicit null tests. Recheck CI. Next verify remaining step 1 parity, then S4.

## Claude, from 2026-12-26

Took over at `b7488a38`. Codex' storage, regions, stages and preview isolation are kept; the editor's page was written again from the approved prototype on top of them.

| Phase | State | Evidence |
|---|---|---|
| S1–S2 | Done | Codex' entries above |
| S3 editing | Done, with the parts of S5 and S7 it needs | `editor.mjs`, `browser.cjs` |
| S4 menu | Done: every kind of menu on every screen in six designs, one level of groups | `design.php`, live pages in six designs at three widths |
| S5 design, CSS, movement | Done: theme, page and part, each with its own tablet and phone values and its source shown | `design.php` |
| S6 details and stages | Done, with products and categories | `audience.php`, `isolation.php`, `media.php` |
| S7 safety and reuse | Done: copies, versions, files, conflicts, shared parts, templates, ideas, guided setup | `lifecycle.php`, `workspace.php`, `race.sh` |
| S8 extensions | Done: event `paywarr.studio` | `design.php` |
| S9 more pages | Done: areas on every page of the table; checkout takes text and questions only | `contracts.php`, `views.php` |
| S10 finish | Open | See below |

**Simulated:** the browser tests use a stand-in shop in Chromium, Firefox and WebKit. **Real, but local:** the editor and the customer pages in a Paymenter with SQLite, in Chromium. **Not run:** real phones, Safari on a device, a screen reader by ear, real media servers, other people.

In Firefox the browser test does one page at a time; several at once share a pointer and hang on a small machine.

Faults found on the way: the check before publishing crashed because the page had not loaded the document reader; list boxes had no room at the sides; shortcuts did nothing until something had focus; squares for guests could be painted on pages guests never see.

2026-12-27: the first Dev image (3e559d81) could not open Storyline. Its nginx does not know `.mjs` and sent the modules as `application/octet-stream`; the local shop runs PHP's own server, and no image gate opened Storyline. The shop now sends the modules itself, in a folder named after their content, and `docker/theme-studio-test.cjs` opens Storyline in every image at two widths. Reproduced and checked with the image's nginx, Chromium and WebKit.

2026-12-27 maintenance, based on develop `6855361`. Storyline now switches between Demo and a read-only shop projection in the existing sandbox. Exit Editor stays on the draft lifecycle and preserves the last completed save. The affected editor and preview files were checked against open develop PRs. Local PHP scenarios and Node unit tests passed. Integration and exact-revision CI remain the verification gates.

### Draft conflicts reported on Crimson

On develop `3146b64d2dbd`, the reported toast comes from the earlier Theme Studio editor. The Storyline editor has a separate conflict flow. Existing Studio PRs and branches were checked before isolating this fix to shared revision storage and the lifecycle fixture. No layout or toolbar changes.

The revision is now derived from stored theme settings, draft generation and active theme. A request-dependent field default can change the editor's effective values while leaving the stored revision unchanged. The lifecycle regression covers that case, stale writes and updates to published settings. The original conflict on WaffleHub still needs a real-device check. A tab opened before this revision change must be reopened before it can save.

WaffleHub still reports the conflict on the first save from a fresh tab on Dev `a85300c7e1b9`. On this baseline, no open Studio implementation PR overlaps this small classic-save follow-up. The classic form now uses its staff-scoped opening values to reconcile edits to different fields once, under a fresh revision guard. An overlapping edit still conflicts. The Crimson workspace integration fixture checks both paths, an unchanged stale form, the saved layout and the published settings. Storyline, Publish and Discard retain their existing handlers. The original variation on WaffleHub remains unverified.
