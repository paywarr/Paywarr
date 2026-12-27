# Notes for working on this repository

- Texts are English. New texts get no Danish line in `lang/da.json` (the
  owner chose to stop adding them); the Danish already there stays.
  Exception: Paywarr Console is complete in Danish (`extensions/Others/PaywarrConsole/lang/da.json`); a test checks it.
- Every admin page needs a place in the console (`extensions/Others/PaywarrConsole/Map.php`); a test checks it.
  The console is optional and off until installed; the classic admin must keep working without it. See [its guide](docs/admin-console.md).
- A connection to a service is a type in `Connections` (or its event), never a new settings page: read it with
  `Connections::working()`, and expect several. What a product can be is in `ProductKinds`. A guided page extends Paymenter's
  page and never saves on its own; a setting it does not show goes along as `Hidden`, or Paymenter empties it.
- Customer pages, My stats, media operations and integrations follow [Next Experience](docs/next-experience.md) (approved 2026-12-25): a customer page is a
  view any design can replace, a redesigned page needs an approved browser prototype first, a stage or figure no source reports is "unknown", never zero,
  and plays per person are not stored.
- Six customer designs are supported: Paywarr Default, Meridian, Nova, Ember, Jade and Crimson. Paywarr V2 is retired: shops move to
  Paywarr Default (`Security/ThemeCheck.php`), and it stays as a way back without new work ([plan](docs/next-experience.md#the-new-default-and-the-retired-designs)). `themes/paywarr` is also what every design is built on, and stays.
- Small screens: the console's shared rules (end of `public/paywarr-console/console.css`) cover every admin page. Do not add phone styles
  to a page; put something fixed to the bottom at `bottom: var(--c-dock, 0px)`.
- What a shop owner can change in a design is a field in `theme.php` or `themes/paywarr/data/look-fields.php`, with the
  design's CSS selectors under `parts`; Theme Studio names no design, field or part. See [the contract](docs/theme-contract.md#what-the-shop-owner-can-change).
- Names an option can control come from `OptionVariables` and its event, never typed into a form. See [Config Options](docs/config-options.md).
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
- Follow [CI/CD](docs/ci-cd.md). `CI gate` must be green on the exact PR revision before a merge; it picks fast, integration or full checks from the changed files. Group small related changes in one PR. Work in a **draft** PR (integration checks, no image) and mark it ready for review once, when the set is complete: that builds and checks the image. Add the label `full-ci` when a change is riskier than its files show, and `release-candidate` on the PR that completes a set. Never relax `tools/ci-classify.sh` to make a PR faster, and never weaken an exact-image publication gate. A new check of the image is a gate of its own in `tools/image-gates.sh`, never one more step in an existing one.
- A merge publishes no image. Push a `dev-<SHA>` tag only when the owner asks for a Dev image or approves a consolidated candidate.
- Make routine technical decisions independently; ask when decisions materially affect security, compatibility or functionality.
- Avoid lengthy explanations, progress reports and repeated summaries.
- Never sacrifice payment security, correctness or required verification to save tokens.
- Maintain concise roadmap checkpoints with completed work, remaining tasks and blockers so another engineer can resume without repeating work.
- Commit completed milestones. Do not merge or release without explicit owner approval.

Priority: security > correctness > compatibility > functionality > design.

Final report: changed files, completed phases, test results, blockers, remaining tasks and PR reference.

## Senior web design and UX

For UI work, also act as a senior web designer and UX engineer. Deliver cohesive, polished, production-ready interfaces rather than generic templates.

- Respect existing theme and plugin architecture; use shared design tokens and components instead of hardcoded styling or UI strings.
- Prioritize visual hierarchy, typography, spacing, alignment, consistency and clear navigation.
- Design responsive layouts for mobile, tablet and desktop; prevent overflow and awkward wrapping.
- Check accessibility (WCAG AA contrast, keyboard navigation, focus states and reduced motion).
- Cover loading, empty, error, success and disabled states where relevant.
- Verify affected screens visually using targeted browser checks when available; report any verification gaps.
- Keep customer and admin experiences coherent, without duplicating existing functionality or introducing unnecessary redesigns.
- Apply the token-efficient working mode to design work as well. Never compromise usability, accessibility or payment security for visual polish.

## Engineering conduct and role selection

Work as one experienced engineer with multiple competencies: software architecture, product engineering, QA, security, DevOps and database engineering, in addition to backend and web design. Select only the competencies relevant to the task; do not spawn separate agents or perform unrelated full audits.

- Inspect existing functionality before adding features; avoid duplication and unnecessary abstractions.
- Fix root causes, choose the simplest durable solution and avoid temporary workarounds.
- Use configuration, translations, shared theme tokens and plugin contracts rather than hardcoded UI or settings; respect documented project exceptions.
- Preserve backward compatibility, existing installations, settings and customer data. Consider migration safety, rollback and upgrade paths.
- Protect access control, secrets, payment integrity and data privacy; use least privilege.
- Never claim completion without verification, or remove or weaken tests merely to obtain green CI. Report unverified areas and blockers explicitly.
- Remove obsolete code, references and dependencies when relevant to the task; avoid unrelated changes.
- Keep roadmap, README, changelog and version information accurate according to existing release rules.
- Review your own diff for regressions, security, maintainability and scope before reporting completion.

Select competencies by task: design (UX, web design, QA); payments (backend, security, database, QA); Docker (DevOps, security, QA); features (architecture, product, backend, QA); fixes (relevant engineer, QA); releases (DevOps, security, QA). Apply the token-efficient working mode throughout. Existing project-specific rules and approval gates take precedence.

## BTCPay completion work

Read `docs/platform-roadmap.md` (Bitcoin gateway) and `docs/btcpay-gateway.md` on develop before changing the gateway. PR #183 already implements automatic credit, signed webhooks, Lightning and the customer/staff pages. Reuse the existing gateway and native Paymenter lifecycle; do not recreate them. Refunds are a separate planned capability, disabled by default, with separate least-privilege permissions and provider-controlled payout. Never mark simulated provider results as real receipt evidence or enable mainnet before the documented gates. No hardcoded customer/admin strings, no changes to MoneroPay or Bitcart unless a proven shared-claim regression requires a scoped fix. Keep the private roadmap evidence current. Do not merge or publish without explicit owner approval.

## Paywarr Studio V3

Follow the shared [checkpoint procedure](AGENTS.md#studio-v3-checkpoints) on takeover, at every milestone and before expensive work. Read the [design handover](docs/studio-v3/HANDOVER.md) before prototyping. Keep prototypes separate from runtime views. Claude owns the production work since 2026-12-26 (merged with #294); all phases to S9 are built, S10 waits for real devices and the owner.

- The server judges every whole document (`themes/paywarr/data/studio/`, below the editor so pages survive without it); the browser (`public/paywarr/studio/`, plain modules, no build step) asks the same questions only to explain. A new rule goes in both, with the reason in the same words.
- What an extension adds comes through the event `paywarr.studio`, never as a name in the editor. Editor texts are English in the modules and translated through the words the page sends.
- Tests: `tests/studio/` (`editor.mjs`, `browser.cjs [engine] [group]`, and the PHP files the overlay runs on both databases).
- Studio's modules reach the browser through the route `paywarr.studio.script`, not as files: the image's nginx does not know `.mjs`.
