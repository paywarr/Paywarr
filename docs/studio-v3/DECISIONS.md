# Studio V3 decision log

S0 constraints from the brief and develop: Paymenter owns business actions. Retain all six packs and their shared layer, optional Studio and Console, installed extension events, SQLite and MariaDB. Simple and Advanced share one document. Presentation never grants access. No implementation authorized.

## Owner decisions made

| Date | Decision | Consequence |
|---|---|---|
| 2026-12-26 | **C, Storyline, is the primary design** (gate S2), with the resizable panels and advanced editing tools of A and the guided setup and ready-made ideas of B | [SPEC.md](SPEC.md) is the approved design. This also settles resizable, collapsible panels as a Studio-only exception to the open-sections rule. Filament forms stay open |
| 2026-12-26 | All functional requirements of the brief stay | Traced in [IMPLEMENTATION.md](IMPLEMENTATION.md#7-every-requirement-and-where-it-lands) |
| 2026-12-26 | Staff change freely between customer, all pages and focused editing of one page | One draft and one state behind three views |
| 2026-12-26 | All pages are shown as light outlines with lazy loading, never eight full previews at once | At most one real preview at a time |
| 2026-12-26 | Codex takes over production implementation; Claude does not start it. No merge, Docker build or release | Each of those needs its own approval |
| 2026-12-26 | Claude takes over production from Codex and carries out all remaining phases. The parts of S5 and S7 that S3 needs (theme copy, changing parent with own values kept) are built in S3 | Replaces the row above on who builds. Merge, image and release still need approval |

Evidence: the owner's message in the design session of 2026-12-26; prototypes and CI on draft PR #293.

## Settled while building, on the recommendations below (Claude, 2026-12-26)

The owner asked for all remaining phases without a stop at each gate. Anything here can be changed before release.

- **S5:** constrained CSS: parsed, checked against a list of properties and written again by the server; no at-rules, `url()`, `var()` or `!important`. Pictures are the design's own files. Links go to pages of the shop or to an `https` address.
- **S6:** previews use made-up customers only. The stage order in the table stands; a stage never gives access.
- **S7:** rights `edit`, `preview`, `publish`, `import` and `restore`; bodies in a table of their own, bound to their draft.
- **S9–S10:** scheduling and customer preferences are not built. The earlier editor stays until the owner approves its removal.
- A preview can show how a service answers (nothing, loading, behind, away). It is not part of the document.

## Owner decisions still open

| Gate | Recommendation and trade-off |
|---|---|
| Before S1 | Approve additive region contracts, Home and Dashboard first, protected native slots elsewhere. This limits free placement in exchange for preserving native flows. Approve prototyping a shared draft with revision conflicts and an always-available published reader. |
| Before S5 | Choose tokens only or constrained CSS after security review. Default to local raster assets, no external CSS resources. Agree approved external navigation hosts. |
| Before S6 | Keep previews synthetic unless separately approved real-data access, audit retention and privacy controls are specified. |

2026-12-27: the approved Storyline maintenance request adds Live Preview for the visible shop catalogue, the signed-in staff member's own account and cached public showcase titles. The data source stays outside the draft schema. Live Preview uses read-only projections inside the sandbox and does not dispatch customer routes, call provider refreshes or execute third-party widget callbacks.
| Before S6 | Approve the six customer stages and which one wins when several fit ([table](IMPLEMENTATION.md#3-customer-stages)). They decide what is shown, never what is allowed. |
| Before S7 | Approve role mapping, retention (start with 20, pin recovery versions), table versus settings evidence, explicit update adoption and uninstall behavior. Retained versions increase storage. |
| Before S9–10 | Decide whether scheduling and customer preferences are in scope. Default both off. Agree performance budgets, device/service evidence and release gates before promotion. |

## Design decisions made in S1–S2 (Claude, 2026-12-26)

Part of the approved design. Reasons in [IMPLEMENTATION.md](IMPLEMENTATION.md#1-changes-to-the-s0-proposal).

- Edits run in the browser; the server validates the whole document on save, import and publish.
- Changes made in phone view are for all screens unless "Only phone" is chosen.
- Conflicts are combined per theme value, page and menu; the same page is a choice.
- Restoring a version goes to the draft, never straight live.
- Broken CSS can be saved, is not shown and stops publishing.
- Seasons and effects are chosen in one place and stay owned by Paywarr Seasons.

Record owner, date, evidence and consequences here when resolved. No unmerged PR is a dependency.

### Production authorization

The owner's subsequent production request approves the architecture and all phases, including S1 regions and constrained CSS subject to security review. It supersedes earlier phase stops. No merge or release. S1a retains the write-first Designs transaction and changes the edit guard to include the active design, published values and a persistent random generation when no draft exists. Null tokens fail closed. Legacy draft rows remain readable.

S1b keeps the reader and typed component registry in the shared base outside optional Studio. Slots are never part of the stored tree. Unknown content is rejected before rendering. Add schemas before enabling additional widgets.

S1c: Paymenter v1.6.1 settings.value is TEXT and SettingsProvider caches all global values. Use indexed design-bound LONGTEXT bodies in the existing server migration path for 400 kB documents. Native settings hold current and previous IDs. Draft and history references stay in Designs. Never load a draft through a URL parameter.

S1 acceptance evidence uses real Blade on empty commerce fixtures with a synthetic customer and temporary DB transactions. Check independent SQLite and MariaDB writers. Never run these fixtures against a live shop.

Keep exact native output assertions, including the Seasons stylesheet. Reset request-scoped test state, never filter output.

S3a uses plain modules, one reversible browser document and the existing Livewire page at an opt-in query. No preview route executes customer actions. The initial isolated preview only renders configured regions with protected slot labels. Additional layout features must keep server validation and individual action grants.

Existing single, rail and board dashboards bypass pack content, so they also need additive markers. Keep their mandatory membership hook intact. Server roles gate editing a layout-bearing draft even via the older editor.

S3c exposes existing local theme raster assets by allowlisted field ID only. Free-form URLs remain unavailable until the S4 link policy. Missing alt text may be drafted but is rejected on publish.

S3 needs stage selection and visibility editing. Use the S6 server predicate early, with pending-only service histories classified as new and only due pending invoices counted. Suspensions without a reliable cause do not prove nonpayment. Revisit this against evidence before S6 acceptance. Request-local data is keyed by principal. Simulated customers have no live reader.

The preview uses the same server renderer without dispatching customer routes, executing scripts or resolving a real principal. Exact scheme, host and port are required before forwarding even a staff-scoped legacy marker.

S3 media. Project only titles, own requests and watched minutes from the existing private dashboard response. Recheck active ownership before returning placements. Never invoke external services for Studio previews.

S3 plans. The storefront supplies already filtered shelves in request attributes. Missing live shelves fail closed. Only synthetic previews use sample products. Cache immutable widget schemas in PHP, never customer data.

S3 spending. Sum successful transactions on paid invoices from the start of the calendar year through now, net of recorded refunds. Show every currency separately. Use the authenticated owner relationship and request-local memoization.

S3 separators. Use axis-specific arrows, Home and End to move to limits, and retain per-user sizes across workspace modes.

S3 compact workspace. Use native modal dialogs to move existing controls into drawers up to 72% of viewport height. Restore controls on dismissal and breakpoint change to retain shared state.

Touch input. Start a touch reorder only from a 40px handle, leaving the rest of each canvas part scrollable. Keep keyboard and Move to commands available.

S3 placement. Run a dry run on a cloned document for hover and Move to. Show the denial reason before a user makes the change. PHP independently enforces the same placement limits.

S3 variants. Only installed pack declarations may enable existing restricted variants. Ignore unsupported values. Use the first registered variant on other packs without deleting the original selection. Native packs and synthetic preview share the repository-owned component stylesheet.

S3 cancellation. Use AbortController per preview. Cancel only the matching Livewire action so any write in the same request remains intact. Ignore late responses via the workspace ticket and omit Livewire page rerenders for preview actions.

S3 preview deltas. Cache one set of synthetic fragments per mounted workspace. Reset on page, customer stage or contract changes. Include empty lists on removal, validate the partial request and independently validate the full document at every write. No browser storage for fragments.

S3 inspection. Reuse classic inert rectangle hit testing. Only the interactive srcdoc permits same-origin parent reads. No scripts, form submissions, messaging or remote resources. Copy only allowlisted passive tags and attributes from a detached template. The parent owns outlines and region replacement. Wall thumbnails keep an opaque origin. Reassess isolation before enabling any new markup or CSS.

Wall counts. Walk the same visibility predicate as the page outline, skipping hidden subtrees. Count editable components only. No provider or preview calls to compute totals.

S3 fixed areas. Expose read-only page outlines before adding editing regions. Exclude these pages from preview requests. Keep fixed areas outside configuration and use the same contract for drop refusals and server errors.

Owner decision during S3. Implement the necessary parent switching and theme copying functionality in S3 to cover the prototype step 1 acceptance tests. Remaining token and named child management scope stays in S5 and S7. Studio respects reduced motion even when the host supplies transitions.

S3 copy ownership. Use independent draft keys under a validated copy namespace, with immutable bodies bound to that key. The server validates the installed parent and distinguishes create-only saves from revision-guarded updates. No second database or publishing system.

S3 named draft editing. Keep child metadata outside the native layout schema. Copying produces an independent ID, never a native write. Retain the source field differences on the server and send only preview colours. One undo restores parent and variants. Only native designs have Publish until child activation in S7.

S3 prerequisites. Only the two step 1 style values are exposed here. Accept integer ranges aligned to the approved step. Use fixed CSS selectors with numeric data attributes, never free-form style strings. Preserve explicit values across parent and mode changes. Full token inheritance remains S5.
