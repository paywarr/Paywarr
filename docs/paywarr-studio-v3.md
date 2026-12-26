# Paywarr Studio V3 · S0 feasibility and implementation plan

**Feasible as an incremental extension of Theme Studio.** Keep Paymenter in control of commerce, identity and routes. The main work is defining which parts of each view can change, then validating one document against those rules in preview and production. Free placement across arbitrary Blade views would break the existing design contract. No runtime change or implementation approval follows from S0.

Audited paywarr/Paywarr develop at `1e1e6d11a98fc9cbbcf5be15ab6dac61b8728956`. See [progress](studio-v3/PROGRESS.md), [design brief](studio-v3/HANDOVER.md), [decisions](studio-v3/DECISIONS.md) and [platform roadmap](platform-roadmap.md). Paths below are repository-relative or relative to the named directory.

## Current implementation and gaps

### Authoring and storage

In `extensions/Others/PaywarrThemeStudio/` ([guide](theme-studio.md)):

- `PaywarrThemeStudio.php` integrates the optional editor with native settings. Keep the settings entry point and the classic admin when Console is absent. `Admin/Pages/ThemeStudio.php` is a Filament/Livewire page with search, groups, page selection, 60 in-session undo steps, field/group resets, change review, version recovery into the form and contrast checks. Changes use admin.settings.update. This grants no separate review/publish boundary.
- `Designs.php::fields/parts/clean` discovers installed themes, limits field types and names, accepts event fields with theme priority and removes fixed upload names. Parts map selectors to controls. These are useful adapters, but selectors and field names do not identify repeated component instances. `Sections.php` and resources/views/sections.blade.php support ordered visible parts and arrow controls. Home and dashboard have bounded rearrangement. Preserve membership, access, notices and extension slots. There is no general typed page tree.
- Paymenter Setting rows under theme_&lt;design&gt;_&lt;field&gt; feed theme(). Extension settings hold one shared draft per design and 20 numbered versions with author/time/note including a baseline on first change. Designs::publish writes differences, optional activation, history and draft deletion together. unchanged() touches the extension first for SQLite and retries the transaction. **Residual race** inferred from code: two editors load without a draft, A publishes and removes the draft, B still matches null and can overwrite A. A saved draft later published can also return to null. Test against a published revision as well as a draft revision. Direct settings writes and activation need equivalent protection.
- Format 1 JSON exports cleaned fields without pictures. Import intersects known non-file keys and does not enforce equal source design. Keep intentional field transfer distinct from installing a complete theme. Uploads precede publication, so account for abandoned files and references from old versions.
- `Preview.php` uses a one-day staff-keyed cache, GET marker, permission check, per-request settings and view override, private no-store response and null session writer. `resources/views/assets.blade.php` swaps same-origin frames, restores scroll, scales three widths and hit-tests the inert document. It shows the operator's own account. Frame reloads can repeat provider work. Inert controls and discarded session writes cannot guarantee side-effect-free GET handlers. The redirect prefix comparison also needs exact origin validation before forwarding preview markers. No exploit or load test was performed.

### Rendering and six designs

`tools/build-theme-packs.sh` assembles native themes. Resolution runs from pack to theme-packs/common/views to themes/paywarr to Paymenter default. `theme-packs/contract.php` v1 checks required view fragments including hooks, shell actions, form submissions and totals. Extend it with semantic regions and runtime invariants. Presence of markup alone cannot guarantee visibility, focus order or authorization. See [theme contract](theme-contract.md).

All six `theme-packs/paywarr-*/theme.php` declare contract 1 and share design-fields.php. Source Blade counts exclude inherited views and are a guide to override exposure, not page coverage.

| Pack | Local Blade files | Preserve when adapting shared controls |
|---|---:|---|
| Paywarr Default | 40 | Separate day and night palettes |
| Meridian | 36 | Eclipse rings, lighting and grain |
| Nova | 44 | Northern light warmth and movement |
| Ember | 41 | Independent light and movement switches |
| Jade | 46 | Metal finish and light settings |
| Crimson | 55 | Depth, lighting and movement |

Use `themes/paywarr/data/{look-fields,look,design-fields,scheme,readable,places,dashboard,storefront}.php` for field metadata, styles, readability and composition. Preserve the shared paywarr base and Security/ThemeCheck.php retirement path. Do not list retired V2 as a new parent. `navigation.php` consumes registered menus, handles nested active links and mobile duplicates. menu_hide matches displayed names, fragile across locales and duplicate labels. Introduce stable route/item IDs while retaining unresolved legacy choices. `movement.php` normalizes motion and legacy *_effects choices. Keep device reduced motion authoritative. Coordinate with `extensions/Others/PaywarrSeasons/{EventHooks.php,Events.php,seasons.js,ChristmasCalendar.php}`. Expose supported visual presets only. Calendar rewards and eligibility stay with Seasons. Open #245 proposes Calendar Studio, Northern Lights and gift limits. Do not depend on its unmerged API.

### Adjacent systems and Next Experience

- Under `extensions/Others/PaywarrConsole/`, Board.php filters staff parts by page access and Filament widgets by canView(), constrains widths on twelve columns and supports personal boards. Reuse sizing and reorder patterns from Dashboard Studio. Never register admin widgets or figures on customer pages. Admin/Pages/Catalog.php, Shelves.php, Guided/ and resources/views/catalog.blade.php provide ordering, preview and native product workflows. Reference authorized products, never copy catalog drafts or price logic.
- Map.php integrates admin pages. Directory.php and Admin/Pages/Integrations.php inventory Paymenter extensions and connections. Marketplace remains in classic Paymenter. Use installed extension events, not a package loader. Keep Console Danish coverage. #177 proposes CLAUDE.md guidance, so isolate the appended Studio rules and reconcile if its base changes.
- [Next Experience](next-experience.md) reports N0–N9 merged (#260, #262–265, #272–282). Its opening limitations describe the old baseline. Use replaceable customer views, not PHP-generated page copies. Under `extensions/Servers/Paywarr/` reuse Connections::working(), MediaServers.php, MediaFlow.php, MediaTools.php, PlaySources.php and Concerns/MediaExperience.php including user-scoped cached play data. Use `extensions/Others/PaywarrStats/MyStats.php` and its concerns for personal summaries. The December 26 paywarr_daily migration stores aggregate day/figure/source totals without individual histories. It is not a personal activity store. No independent Studio schema in the current editor.
- N10 records simulated suites, both database upgrades, WebKit widths and local home times of 109–122 ms on a small disconnected shop. These are historical results, not V3 benchmarks. Real integrations, device Safari, screen readers, large shops and payment evidence remain gaps. #270 is an open BTCPay regtest failure, not a prototype dependency. S1 can use merged views now. Gate S6 claims on provider capability and ownership evidence, S10 on applicable outstanding verification. Recheck open work before coding.

## Proposed architecture and contracts

Keep the optional Filament host and Livewire actions. Use one client document with reversible operations shared by Simple and Advanced. Server actions authorize, normalize and validate every operation and the full result on save/import/publish. A shared, read-only renderer below the editor boundary resolves the selected native pack and overlays validated regions. Ship that reader with the customer runtime so disabling the editor does not remove published layouts. If no compatible overlay exists, run today's native view unchanged. No second route stack, service ledger or independent plugin framework.

### Page and component contracts

Map each existing route and view to a page ID, allowed regions, ordered mandatory slots, supported node types, size limits and capability predicates. Start closed. Unmapped routes render natively. Keep mandatory content outside the editable tree, including on mobile and in imports.

| Page family | Candidate editable regions | Native invariants |
|---|---|---|
| Home, public landing, seasonal, FAQ | Hero, copy, grids, banners, reusable header/footer extras | Shop lock, hooks, campaign eligibility, shell |
| Dashboard, Watch, My Stats | Service cards, media rails, charts, activity | Membership/extension notices, grants, ownership, privacy |
| Subscriptions, service detail, shop, product | Surrounding content, related offers, card variants | Entitlements, price, availability, purchase actions |
| Cart, checkout, billing, invoices, payment | Audited surrounding tokens and help only | Options, coupons, totals, gateway, challenges, confirmation |
| Support, tickets, profile | Help and contextual links | Authorized thread, attachments, identity and forms |
| Login, registration, Request Access, Buy Access | Non-interactive branding and guidance | Guards, consent, authentication, payment and access flow |

Extend Designs' event approach with a server registry of trusted renderers and declarative descriptors. Require namespaced stable ID, schema and compatible contract versions, category, localized name, allowed pages/regions/children, limits, typed schema/defaults, variants, breakpoints, capabilities, provider IDs, server policy, accessibility constraints and loading/empty/unavailable/stale behavior. Reject duplicate IDs, unknown keys, invalid defaults and cycles. Extension metadata cannot widen core placement or policy. Enabled PHP extensions already run trusted code. Schema checks cannot sandbox that code.

Start with content (text, image, button, FAQ), layout (container, grid, columns, divider), commerce (products, services, renewals, credit, invoices), then statistics and optional media (watch, libraries, requests, upcoming, server status). Resolve only supported variants. Disabled providers leave recoverable configuration and a safe empty region. Block publishing incompatible required content. Never serialize executable views or class names.

Example partial overlay, with mandatory slots supplied by the page contract:

```json
{
  "schema": 1, "parent": "paywarr-default", "contract": 1,
  "tokens": {"radius": 8},
  "pages": {"dashboard": {"regions": {"afterMembership": [
    {"id": "s1", "type": "core.grid", "version": 1, "props": {"columns": 2},
     "at": {"mobile": {"columns": 1}}, "children": [
       {"id": "w1", "type": "core.text", "version": 1, "props": {"text": "Welcome"}}
     ]}
  ]}}},
  "navigation": {"preset": "sidebar", "items": []},
  "motion": "calm"
}
```

- Unique instance IDs survive moves. Duplicate generates new subtree IDs. Validate target, lock, bounded depth/count and reference graph before mutation. Templates copy, global sections reference versioned definitions within the snapshot. Show affected pages before editing shared content. Reset removes an override. Resolve parent defaults → theme → page → instance, applying viewport overrides within each level. Freeze effective published values and parent fingerprint. Diff and validate upgrades in a new draft before adopting changed defaults.
- Navigation stores registered IDs or approved links, translated label/icon overrides, groups, order, conditions and breakpoint presets. Build from authorized items per request, then apply presentation and inject required actions. Bound nesting, enforce focus/escape, deduplicate mobile actions. Parse and canonicalize URLs server-side. Allow registered internal routes and approved HTTPS hosts only. Reject credentials, control characters, protocol-relative and encoded scheme tricks. Prefix custom pages under a reserved namespace, enforce unique normalized slugs and route collision checks.
- Variable picker reads authorized metadata (description, type, formats, availability). Store provider ID, field ID, formatter and typed fallback. Resolve after policy checks against the current principal, owned service and connection. Batch per request, reuse upstream freshness windows and isolate caches by customer, grant, source and locale. Invalidate on access change. Never serve stale authorization. Distinguish unknown from zero. No raw queries, arbitrary URLs or per-person play persistence. Conditions are bounded predicates for audience, access, subscription state, product/category, capability and viewport. Never send forbidden data even for hidden nodes.
- Motion uses existing Full/Calm/Off and approved effects. Apply the most restrictive device, global, seasonal and component limit, with Off disabling transitions too. Keep one owner for each effect.

### Persistence, safety and recovery

1. Retain native Setting values, existing draft/history readers and Designs transaction entry point. For named children propose additive studio_designs (id, name, parent, contract, draft_revision, published_id, last_good_id), studio_drafts (unique design_id, base_published_id, payload, actor, updated_at) and immutable studio_versions (id, design_id, sequence unique per design, schema, parent fingerprint, source JSON, compiled JSON, actor, note, timestamp). Keep one active child pointer alongside the native theme setting. Use portable text JSON with application validation, indexed identifiers and no DB-specific JSON queries. Keep asset references versioned. No duplicate writes to two draft systems. Test extension lifecycle and storage limits before choosing tables over settings.
2. Start read-only behind an opt-in switch. Back up database and uploads, inventory field overrides, imports, draft revisions and versions. Dry-run an idempotent adapter preserving IDs, order, actor and unresolved settings. Compare native rendering on all six designs, including Console/Studio absent. Freeze legacy edits during cutover, recheck source hashes, switch a single writer per design. Keep foreign themes on legacy editing. No destructive down migration. Rehearse restore on SQLite and MariaDB.
3. Debounce dirty saves, skip unchanged payloads. Compare monotonically increasing draft revision, published ID and legacy field fingerprint including absent drafts. Serialize writes before reading on SQLite, lock consistently on MariaDB. On conflict preserve local edits and offer diff/reload or copy. Validate, compile, check referenced assets and render fixtures before activation. In one transaction recheck dependencies, store immutable version and compatible native fields, switch pointers, record actor/diff, clear draft and advance revision. Invalidate caches after commit. Cache compiled structure by version, pack and extension fingerprint, never resolved customer data. Preserve rollback targets during pruning.
4. On invalid configuration or renderer failure fall back once to a compatible last-good snapshot then native protected rendering. Never catch authorization failures as layout failures or retry business actions. Provide an authenticated classic admin bypass outside customer CSS to disable overlays. Rollback revalidates an old version into a new publication. Restore the pre-cutover backup for incompatible schema downgrades.
5. Define separate edit, preview, publish, import and rollback policies under the existing settings gate. Deny missing grants, require import + edit and rollback + publish. Enforce on each action and preview request with CSRF on mutations, actor logs and revocation tests. Default to labeled synthetic fixtures on read-only endpoints without live commands, webhooks or external calls. Use short-lived session-bound markers, no redirects outside exact origin, private no-store, no referrer. Real records require independent resource authorization and redaction. Restrict frame messaging by origin, source and message schema. Never expose admin DOM or credentials to custom content.
6. Escape text by context. Validate import bytes, nesting, version, references, MIME and normalized paths before staging a draft. No PHP, JS, Blade, raw HTML or remote fetch. Re-encode size-limited raster uploads, strip metadata, reject SVG and active formats, assign immutable local IDs and collect only unreferenced files. Bound package expansion if archives are ever enabled.
7. Start CSS disabled. Prefer typed tokens. If approved, parse into an AST and regenerate only supported declarations for registered global/page/instance targets inside editable wrappers. Permit bounded spacing, palette, font and radius values. Reject unknown syntax, at-rules/imports, URLs, functions, custom properties, escapes outside grammar, arbitrary selectors, attribute probes, generated content, overlays, hiding and interaction changes. Never style protected forms or admin. Enforce compatible nonce/hash CSP and local assets, test network silence and contrast. Use the same validator for highlighting diagnostics, preview, export/import, reset and publish. If isolation cannot be proven ship tokens only.
8. Profile cold/warm preview, save and customer rendering by pack on matched stores. Record p50/p95, query/provider counts, payload bytes, memory and writes for 1 vs 20 widgets. Patch validated regions for local edits, reload only on structural boundaries, lazy-load optional data. Require zero provider calls in fixture previews, no per-widget query growth for repeated sources and no writes on no-op saves. Agree latency budgets from measured baseline before rollout.

## Prioritized gates

S1–S2 design is delivered and approved (2026-12-26, Storyline with parts of A and B): [comparison](studio-v3/DESIGN.md), [specification](studio-v3/SPEC.md), and [implementation handover with added acceptance criteria and changes to this proposal](studio-v3/IMPLEMENTATION.md).

Each row ends only when its acceptance checks pass and evidence is recorded. Use failing tests first for runtime work. Move minimal conflict protection ahead of editable persistence and security checks into each phase because draft-only comparisons and unrestricted styles would otherwise reach users before S7/S10.

| Phase and dependency | Scope and acceptance | Required evidence | Rollback |
|---|---|---|---|
| S0 · develop | Audit, feasibility, owner questions and design brief linked in draft PR | Pack assembly, documentation checks and diff review | Revert docs |
| S1 · S0 decisions | Registry, route matrix, native adapters and revision protocol. Six packs round-trip with protected slots intact | Contract fixtures, malformed trees, simultaneous null-draft saves on both DBs | Disable adapter |
| S2 · S1 sample contract | Three interactive prototypes, owner selects one and approves interaction model | Keyboard, 320px preview, mode round-trip and task walkthrough | Retain current editor |
| S3 · S1–2 | Home/dashboard operations including move across regions, duplicate, lock, hide, reset and undo. Keyboard and drag produce identical trees | Reorder, focus, history, conflict and mandatory-slot browser tests | Disable tree editing |
| S4 · S3 | Nested navigation presets, custom links and responsive menus preserve authorized actions | Locale, proxy, unsafe URL, cycle and mobile keyboard tests | Registered menus |
| S5 · S3–4 | Inherited design tokens, breakpoint controls, motion and gated CSS. Recovery works with broken draft | Six-pack visual diffs, CSP/network, selector attacks, reduced motion | Disable CSS and restore tokens |
| S6 · S1, S3, Next providers | Typed variables, states and conditions work with commerce alone and optional media | Two customers, revoked grants, missing/stale sources, request counts | Static content |
| S7 · S3–6 | Named children, templates, shared sections, autosave, atomic versions, import, upgrade and rollback preserve overrides | Crash injection, races, corrupt package, restore and both DB upgrades | Last good or native plus backup |
| S8 · S1, S7 | Installed extensions register variants, providers, menus, settings, templates and effects without core edits | Collision, disable, uninstall and incompatible upgrade fixtures | Suppress contribution, keep data |
| S9 · S7–8 | Expand approved page matrix, landing routes and campaigns. Assess scheduling and separate opt-in personal order/visibility by user and version | Route conflicts, timezone/retry, locked widgets and user isolation | Disable routes/jobs/preferences |
| S10 · approved scope | Verify all supported pages and six designs, Paymenter 1.6.1, gateways, classic admin and Console. Document residual gaps and get sign-off | Both DBs, migration restore, security, accessibility, real Safari/Chromium, load and full required CI | Disable overlays and rehearse backup restore |

Extend tests/cases/theme-contract.php, theme-shared-parts.php, theme-dashboard.php, customer-pages.php and media-experience.php plus docker/theme-studio-test.cjs and tests/console/browser.cjs. Include 320px upward, keyboard-only, screen reader and supported gateway sandbox flows. No production payment tests. Prepare one combined Dev candidate only after approved phases. Merge, tag, deployment and release need explicit owner approval.
