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
