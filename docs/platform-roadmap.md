# Paywarr platform roadmap

Status: proposed implementation plan, approved direction 2026-12-17. This is not a release announcement. Existing supported functionality and release gates remain in force.

## Vision

A self-hosted commerce and service-management platform for lawful digital services, subscriptions and memberships. Paywarr independently owns its commercial workflow and supported direct media integrations. No cross-platform dependencies or mandatory migrations.

## Architecture decisions

- Retain Paymenter as the billing/invoice/service system of record on the pinned supported baseline. Do not fork or duplicate its ledger, gateway, checkout or subscription model as part of this roadmap.
- Extract cohesive capabilities incrementally from the existing Paywarr extension. Introduce stable, versioned contracts before moving existing functionality. No big-bang rewrite.
- Separate payment confirmation, desired service state and observed provider state. A paid invoice is not proof of successful provisioning. Reconcile independently and surface failures.
- Use explicit per-service ownership, provider capability checks, durable idempotency keys, transactions/outbox where appropriate, bounded retry/backoff, audit trails and manual review of ambiguous external operations. Never revoke access solely because a provider is unreachable.
- Keep provider-specific behavior behind existing direct Plex/Jellyfin/Emby/Silo adapters; a grant must have exactly one owner.
- Keep themes responsible for presentation; plugins use documented hooks/contracts, permissions and localization. Existing Seasons, Stats and themes remain compatible.
- Keep all new behavior opt-in until migration and rollback gates pass. No automatic changes to production customers, payment credentials, or live Monero settings.
- Respect provider terms and content rights. No claims of compliance or commercial permission from software support alone.

## Mandatory reuse-first gate

Owner decision 2026-12-17: do not recreate functionality already available in Paywarr or Paymenter.

Before each implementation slice, inspect the actual Paywarr source and the exact pinned Paymenter source for the intended channel (develop selects v1.6.1 via paymenter-candidate.json; stable approval is separate), including models, extension hooks, events, jobs, permissions, admin pages, migrations and existing tests where relevant. Do not rely solely on product documentation or a newer upstream version. Record the reviewed revision and file/method references in the PR.

Classify each proposed capability as **reuse unchanged**, **extend existing**, or **new — demonstrated gap**. Prefer the first two. A new component needs evidence of the missing capability, explanation of why existing extension points are insufficient, and regression tests. If the supported upstream implementation cannot be inspected, mark the relevant design decision unverified and defer duplicating that behavior.

- Service Engine: retain native Paymenter service lifecycle, billing events and jobs and existing Paywarr grant ownership/retry paths. Add only proven missing coordination or recovery safeguards; review existing persistence and job facilities before introducing a journal. The isolated operation-policy prototype is not a second subscription engine.
- Action Center: extend existing Checks, Status, failed jobs, notifications and monitoring sources. No parallel health checks, notification store or duplicate admin menu unless a documented gap warrants it.
- Automation: inventory Paymenter scheduling, event hooks, queues and existing Paywarr mail, reminders, campaigns and Seasons rules first; reuse their execution paths rather than creating duplicate jobs.
- Customer experience: improve and consolidate native customer pages, invoices, credits and support, and existing Paywarr features; do not build a parallel ledger, wallet, helpdesk or account system.
- Plugins: extend existing Paymenter extension mechanisms and existing Paywarr plugins/themes where possible; no independent plugin loader or marketplace until a gap analysis justifies it.
- Clubarr and Paywarr are separate products. No cross-platform connector, shared database, payment bridge or integration API is planned. Keep existing APIs and extensions independent.

Remove or revise proposed roadmap components if the audit shows they are redundant. No production behavior changes on the strength of a proposed design alone.

## Delivery phases

The customer UX maintenance branch covers shared navigation, Storyline's read-only data preview and editor exit,
catalogue and Watch consistency, and pending Plex invitation recovery. Rollout requires the PR's exact-revision CI
and image verification. See [Next Experience](next-experience.md), [Theme Studio](theme-studio.md#storyline) and
[media setup](media-servers.md#plex).

[PR #299](https://github.com/paywarr/Paywarr/pull/299) covers partial playback-source failures, direct Jellyfin Watch
status and live playback, and Tracearr's display-label and stable account mapping across live playback and history.
[PR #300](https://github.com/paywarr/Paywarr/pull/300) keeps the linked server when Stats has a separate API key
for the same Tracearr instance. Both shipped to Dev. WaffleHub reports the title in Tracearr history and Watch,
with the title absent from both My stats and See all. The follow-up shares native Jellyfin and Emby account IDs
with Stats for pinned grants where Watch already knows the account. Live ownership and history response still
need verification on WaffleHub. Server display names and Silo history reconciliation remain separate checkpoints.

### Bugfix and admin maintenance checkpoint

Base: `01dfd60ba56e` on develop. Keep the following draft slices independent.

| Scope | Evidence and delivery | Next check |
| --- | --- | --- |
| Watch and Stats | [#301](https://github.com/paywarr/Paywarr/pull/301) supplies the direct native account ID for pinned Jellyfin and Emby grants and samples the history endpoint in staff diagnostics. [#310](https://github.com/paywarr/Paywarr/pull/310) adds read-only live Emby sessions for pinned accounts. | Confirm WaffleHub against the updated build. The current report establishes that Watch and Tracearr History see the title while My stats and See all omit it. Customer display names remain open. |
| Silo counts | [#308](https://github.com/paywarr/Paywarr/pull/308) reconciles native watch-summary counts against positively identified zero-play expirations without changing saved history. | Verify the reported installation and Tracearr's separate aggregate totals. |
| Access and rewards | [#302](https://github.com/paywarr/Paywarr/pull/302) binds accepted invitations through native email verification. [#305](https://github.com/paywarr/Paywarr/pull/305) adds opt-in calendar reward queueing and history in the existing UI. | Review production-style permissions and theme access states. Shop-access, welcome and verification layout remain open. |
| Bitcoin and Monero | [#303](https://github.com/paywarr/Paywarr/pull/303) removes BTCPay diagnostic Testnet from invoice choices while keeping existing sandbox and settlement gates. | Separate Sandbox and Mainnet profiles, preserve old credentials, and demonstrate isolated settlement for both gateways before changing deployment activation. |
| Customer designs and Studio | [#307](https://github.com/paywarr/Paywarr/pull/307) prototypes six purchase and access screens across the six designs. | Approve the browser prototype and coordinate production changes through the Studio handover. |
| Email and Membership | [#309](https://github.com/paywarr/Paywarr/pull/309) groups both template systems and branding, and moves welcome settings in Eclipse. | Move Paywarr mail triggers to the shared template path before moving the last Membership settings and removing any legacy menu entry. |
| Media and System | [#304](https://github.com/paywarr/Paywarr/pull/304) moves Media operations into Experiences, retains recent media connection evidence and consolidates the Updates menu. | Finish combined media server management, Requests overlap, System Health and Updates evidence UX. Confirm Stripe HTTP failures and migration warnings on a site with matching configuration. |

Paymenter v1.6.1 sends `new_server_created` from its server creation job and
the manual admin activation action. Paywarr sends its optional welcome mail
during provisioning, before Paymenter sends that notification. Unify that
trigger per service and retain Paymenter's in-app notification and per-product
mail text. Admission still sends through its own delivery service.

[Candidate #306](https://github.com/paywarr/Paywarr/pull/306) passed full CI at
`3bfabbbed13f` for #301–#305 and #308. The next local candidate adds #309 and
#310 and passed 476 Paywarr scenarios. The browser prototype stays separate.

| Phase | Deliverable | Exit gate |
| --- | --- | --- |
| 0 – Foundation | Inventory existing lifecycle, billing, tests and extension points; characterize behavior; record baseline and release blockers | Current scenarios and exact candidate CI recorded; regression gaps explicitly tracked |
| 1 – Service Engine | Provider-neutral lifecycle contract and registry; desired/observed state, durable operation journal, reconciliation; legacy adapter first | Duplicate/concurrent requests, timeouts, shared grants, upgrades and rollback proven on SQLite and MariaDB; old path remains default |
| 3 – Automation Engine | Typed event/condition/action registry, durable workflow runs, retries, audit, test mode; visual editor after execution engine | Duplicate/out-of-order events, bounded loops, timeouts, disabled flows, secret redaction, permissions and preview verified |
| 4 – Action Center | Unified actionable incidents from billing, provisioning, integration health, capacity, quotas and Stats | Deduplication, acknowledgement, assignment and resolution; no automated sanctions from uncertain playback signals |
| 5 – Customer Experience | Consolidated subscription, notification, rewards and support centers; existing gifts/referrals/Seasons reused; evaluate wallet/credits | Accessible responsive UI, ownership tests, localized states, ledger integrity and consent; no stored-value rollout without separate accounting/legal assessment |
| 6 – Plugin Ecosystem | Versioned SDK, compatibility manifest, extension points, example plugins, lifecycle/update checks; curated catalog later | Compatibility tests, permission/secret model, integrity checks, disable/uninstall/recovery; no arbitrary untrusted code execution promise |
| 7 – Optional expansion | General digital-service providers, multi-store/tenant evaluation and mobile/PWA enhancements | Separate product decision and threat model; tenant isolation before multi-tenant launch |

Priority (changed 2026-12-25): Customer Experience (5) first, see [Next Experience](#next-experience-approved-2026-12-25). Then phases 0–1, followed by Action Center (4), Automation Engine (3) and Plugin Ecosystem (6). The former phase 2 is withdrawn; phase numbers are retained for existing handoff references. Read-only Action Center improvements can proceed before the durable Service Engine journal. Start from the verified v2.29.0 stable baseline; all existing releases remain intact. Parallel work is allowed for independent tests, documentation and UI discovery, not for incompatible changes to the same payment/access path.

## Bitcoin gateway — completion plan (2026-12-20)

Owner requests planning for the six phases below. This extends the 2026-12-19 decision: BTCPay remains independent beside MoneroPay; Bitcart stays retired. [PR #183](https://github.com/paywarr/Paywarr/pull/183) was merged to develop at `d4c290f8ee6bbcde419b791693086242bc41f8b5`. Main still has the retired/manual-only version; do not infer stable availability from develop. [Setup and current behavior](btcpay-gateway.md).

| Phase | Deliverable / reuse decision | Status and next gate |
| --- | --- | --- |
| BTC-1 Webhooks | Reuse signed raw-body HMAC in GreenfieldClient/CheckoutPages, Runtime::notified and minute sweep; extend only demonstrated reliability gaps | Implemented; verify actual 2.x delivery, duplicate/out-of-order notifications, wrong networks, backlog and recovery |
| BTC-2 Automatic credit | Reuse InvoicePolicy, Runtime::refresh/credit, shared crypto claims, native invoice transaction and Paymenter lifecycle; no second ledger | Implemented; verify exact amounts, confirmations, partial/over/late receipts, concurrent competing gateways, changed/cancelled invoices, reorg/recovery and access grants |
| BTC-3 Lightning | Reuse optional BTC-LN, BOLT11/network policy, payment-hash claims and existing QR/status views | Implemented; verify real testnet Lightning, expiration, failure, mixed methods and node outages without weakening on-chain behavior |
| BTC-4 Refunds | New demonstrated gap: existing gateway cannot refund; extend native invoice refunds and BTCPay's invoice-refund/pull-payment/payout facilities, not a bespoke wallet or ledger | Planned; full/partial/excess refunds, reconciled payout status, separate least-privilege credentials, admin-selectable disabled/manual/automatic policy (default disabled); automation requires explicit security approval and sandbox evidence |
| BTC-5 Administration | Extend existing gateway settings, Pages, CheckoutPages and native admin permissions; consolidate status, review, refund controls, health and audit | Existing pages implemented; refund UI and any verified UX gaps planned. Responsive, accessible, translated, no folded admin sections |
| BTC-6 Verification | Extend existing tests/crypto and exact-candidate CI; validate real BTCPay Server 2.x on-chain and Lightning, refunds, browser, concurrency, installation/rollback | On-chain regtest and owner-observed public sandbox completed; remaining exact-candidate checks, Lightning, XMR Stagenet and refund verification tracked in #191/#193. No mainnet authorization |

### Unified admin (checkpoint 2026-12-23)

- Done: [Paywarr Console](admin-console.md) with the Nocturne look, personal preferences, Dashboard Studio, one flow for creating and editing, English and Danish, and tests on Paymenter 1.5.9 and 1.6.1 with SQLite and MariaDB. In the image and installer, switched off.
- Done after approval of design and architecture: amounts never cut, a fast badge for Streams and sharing, Danish for the existing pages, Firefox and WebKit, keyboard, documentation.
- Remaining: merge approval, one Dev image, a test shop, a listen with a real screen reader. Then on by default for new shops, when the owner decides.

### Meridian customer design (checkpoint 2026-12-23)

- Done: selectable pack `theme-packs/paywarr-meridian` on the existing contract, shared read-only dashboard data (`themes/paywarr/data/overview.php`), names for two unnamed Paymenter controls through the existing build-time patch, docs and tests. Gateways, admin and other designs are unchanged.
- Verified locally: unit suite, crypto fixtures and the repository's browser test. Payment states were drawn from invented data; that is not payment evidence.
- Remaining: owner review, exact-revision CI, and real BTCPay testnet and Monero Stagenet payments seen in this design ([procedure](release-readiness.md#seeing-a-real-test-payment-in-a-customer-design)). Until then the rows below stay as they are.

### Nova customer design (checkpoint 2026-12-24)

- Done in PR #246, approved by the owner: selectable pack `theme-packs/paywarr-nova` on the existing contract, with optional `art/` and `script.js` added to the contract, docs and tests. Redesigned the same day without pictures: a time line, a deck with the next step and its own payment drawing. Gateways, admin and the other designs are unchanged.
- Verified locally, with invented payment data; that is not payment evidence.
- Remaining: a real BTCPay testnet and Monero Stagenet payment seen in this design ([procedure](release-readiness.md#seeing-a-real-test-payment-in-a-customer-design)).

### Ember customer design (checkpoint 2026-12-24)

- Done in PR #247 (after #246), approved by the owner: selectable pack `theme-packs/paywarr-ember` with tests and docs. Gateways, admin and the other designs are unchanged. `days` and `progress` of a service moved from `overview.php` to `records.php`, so every page can show them.
- Verified locally, with invented payment data; that is not payment evidence.
- Remaining: the [six open test payments](release-readiness.md#test-payments-still-open-for-ember-2026-12-24) on Bitcoin testnet and Monero Stagenet.

### Jade customer design (checkpoint 2026-12-24)

- Visual direction approved by the owner: selectable pack `theme-packs/paywarr-jade` with tests and docs. `themes/paywarr/data/product.php` also gives streams and extra users as numbers (`amounts`). Gateways, admin and the other designs are unchanged.
- Verified locally, with invented payment data; that is not payment evidence.
- Remaining: a real iPhone, and the [open test payments](release-readiness.md#test-payments-still-open-for-jade-2026-12-24).

### Crimson and the shared media experience (checkpoint 2026-12-25)

- Prototype approved by the owner. Selectable pack `theme-packs/paywarr-crimson`, and [one data layer](media-experience.md) for every design (`Concerns/MediaExperience.php`). Gateways, access rules and the other designs' looks are unchanged.
- Verified locally with invented payment and media data; that is not evidence for a real server or payment.
- Remaining: a real iPhone, a shop with real media servers, and the [open test payments](release-readiness.md#test-payments-still-open-for-crimson-2026-12-25).
- Next: [Meridian, Nova, Ember and Jade](media-experience.md#plan-for-the-other-designs), each with its own idea, one pull request at a time.

### Admin, shop front and Theme Studio (checkpoint 2026-12-25)

| Part | Done | Accepted when |
| --- | --- | --- |
| Classic admin and console | A menu item in each for the other; the choice is kept on the account | `docker/console-test.cjs` and the last step of `tests/console/browser.cjs` |
| Access notice | First in the page, once, in every design and width | `tests/banner/`, `docker/mobile-test.cjs` |
| Ember's front page | Half as tall, every plan once | `docker/theme-test.cjs` |
| Navigation | Communication, Experiences and Design are places of their own | A page without a place fails `tests/cases` |
| Theme Studio | Visual editor, look fields for every design, versions, export and import, extension fields | `docker/theme-studio-test.cjs`, `tests/cases/theme-contract.php` |
| Options | "What it controls": names from Paywarr and extensions, with checks | `tests/console/setup.cjs` |
| Look of the console | Dashboard, lists, empty states, Danish | The same, and `lang/da.json`'s test |

What was asked about and already has a place, so nothing was built twice: one page per customer (Customers), what waits
for a person (Today), service and server state (Integration Center, Connections), operations (Media operations, Scheduled
jobs, Failed jobs), activity (Audit log, Mail log), quick actions and search (Ctrl + K), a dashboard per person.

Not built: one filter that follows from page to page, and moving sections on pages other than the front page and the
dashboard, whose order payment and access depend on.

### Seasons in one place, and the console on a phone (checkpoint 2026-12-25)

| Part | Done | Accepted when |
| --- | --- | --- |
| Theme Studio from the menu | Its script registers also after a page change without a reload; a page's name is never an address | `tests/console/browser.cjs`, `docker/theme-studio-test.cjs` |
| Classic admin and console | A choice takes a whole new page, both ways, so the two looks never mix | `docker/console-test.cjs` |
| Seasons | One page with Overview, Effects, Schedule and Settings beside a live preview; same stored settings and order | `tests/seasons/`, `tests/console/browser.cjs` |
| Console on a phone | One set of rules for every page: edges, bar, lists, filters, dialogs, forms, long texts | `tests/console/browser.cjs`, every place at 390 and 320 px |

Open: Safari on a real iPhone.

### Faster CI, Integration Center and Catalog Studio (checkpoint 2026-12-25)

| Part | Done | Accepted when |
| --- | --- | --- |
| CI | The image test runs its parts beside each other and opens the designs a change can touch: 34 to under 10 minutes ([measurements](ci-cd.md#measurements)) | `tests/ci-strategy-test.sh` |
| Integrations | Several Seerr, Sonarr, Radarr, Tracearr and Tautulli; one gallery, one set of steps; types from other extensions | `tests/cases/connections.php`, `tests/console/setup.cjs` |
| Media servers | One flow from type to products; what products start with; copy; works while the server is down | `tests/cases/media-servers.php`, `tests/console/setup.cjs` |
| Catalog Studio | Order by dragging or menus, preview, products by type, options by what they control, sets, drafts | `tests/console/setup.cjs` |
| Watch data | Read from every Tracearr or Tautulli that is connected | `tests/stats/` |

Reused: Paymenter's servers, products, categories, options, plans and policies, and Paywarr's own settings. No tables and
no migration. Left out, because Paymenter has nothing behind it: icons, a switch and access rules for a category.

Open: Safari on a real iPhone; real Plex, Emby and Silo servers in the new flow (tested against stand-ins).

### Next Experience (approved 2026-12-25)

Audit, integration matrix, structure, decisions and steps N0 to N10 with their gates: [Paywarr Next Experience](next-experience.md).
By decision D1, phase 5 (Customer Experience) now comes before phases 0–1.

| Step | State |
| --- | --- |
| N0 Repairs, N1 Foundation, N2 Views | Merged 2026-12-26 (#262, #264, #265, #263) |
| NP Prototypes | All seven approved by the owner 2026-12-26 |
| N3 to N9, ND Paywarr Default, NR Move from the retired designs | Merged 2026-12-26 (#273 to #282) |
| N10 Whole check | Passed with simulated services; [what was not run](next-experience.md#n10-the-whole-check) |
| Remove Bento, Cinema, Modern Commerce and Premium Portal | In review; a pull request of its own. Paywarr V2 stays as a way back |

Next: try the Dev image with real media services and a real iPhone, then #270 (a BTCPay test that failed once). A stable release needs its own review and approval.

### Admin redesign (stage 1 approved 2026-12-30)

Eight stages, each its own pull request and approval: 1 menu, rights and tokens; 2 one source for status; 3 a connection is entered once;
4 settings in one place; 5 guides and first start; 6 new checks; 7 payment guide; 8 customer page, staff list and clean-up.

| Stage 1 | Done | Accepted when |
| --- | --- | --- |
| Menu | Ten areas, 47 items, all 82 pages with their class, address and saving | "ten areas" in `tests/console/browser.cjs`, `tests/cases/admin-console.php` |
| Rights | Tabs, items and areas follow each page's own `canAccess()` | `tests/console/rights.php`: each permission alone, none and all |
| Tokens | Text sizes, corners and the menu's colors, same values as before | `tests/cases/admin-console.php` |

Stages 2 to 8 are not started. Pages that later stages merge (settings, payment methods, currencies, taxes) are tabs until then.

### Evidence: real server and sandbox (updated 2026-12-21)

| Evidence | Covers | Does not cover |
| --- | --- | --- |
| `tests/crypto/btcpay.php`, `tests/crypto/integration/btcpay.php` (simulated server) | Rules, mainnet and Lightning paths, sandbox, forged and repeated webhooks, double activation | BTCPay Server's own behavior |
| `tests/crypto/btcpay-server/run.sh` (real BTCPay Server 2.5.1, NBXplorer and Bitcoin Core on a private chain) | Order to active service, confirmation count, part, too much, lost and repeated webhooks, expired and late | Lightning, public testnet, mainnet, refunds |
| Public BTC testnet sandbox (owner-observed, 2026-12-21) | Invoice 26 reached paid with 1/1 confirmations retained on the completed receipt after enabling the counter; service activation was owner-observed in earlier sandbox checkout | Independent repeat, failure injection, Lightning, mainnet |
| [PR #203 candidate](https://github.com/paywarr/Paywarr/actions/runs/50781387115) | Native payment error/retry/reference browser coverage at 320/390px across shipped themes; simulated BTC/XMR transport/auth/redirect/invalid responses on SQLite/MariaDB | Actual provider outage or full accessibility certification |
| [PR #204 BTCPay 2.5.1 regtest](https://github.com/paywarr/Paywarr/actions/runs/50781965537) | Actual private-chain API/store/wallet-read/sync checks and signed webhook delivery; diagnostic persistence and invalidation tested separately | Lightning node/liquidity, production readiness |
| Public XMR Stagenet full native checkout | Pending independent full-flow evidence on the exact candidate (existing fixtures and owner sandbox setup are not equivalent) | Real checkout, restart/reconciliation on Stagenet |
| Mainnet smoke by the owner | **Not done; not authorized** | |

Next: execute the [read-only Lightning sandbox procedure](btcpay-lightning-evidence.md) on the real node and record BOLT11/settlement evidence (#191; synthetic verifier coverage is not a real node result), real XMR Stagenet full native checkout, and remaining exact-candidate checks (#193). Use the [four-checkpoint local accounting gate](release-readiness.md#remaining-crypto-acceptance-191-193-151) for an isolated single BTC/XMR sandbox payment; it cannot establish real network receipt or release readiness. The owner-observed BTC on-chain sandbox is recorded above, not evidence for every provider case. Re-run the regression matrix on the exact candidate before any separate mainnet approval. Refund quote foundation is not a payout integration; see [refund design](btcpay-refunds.md).

### Refund design boundaries

First inspect the actual approved Paymenter source/version (Docker on develop selects 1.6.1; compatibility approval is tracked separately), its native refund events, status and service/admission observers. Inspect the target BTCPay 2.x instance's documented API and permission contract. References: [Greenfield integration](https://docs.btcpayserver.org/Developers/api/), [Refunds](https://docs.btcpayserver.org/Refund/), [Payouts](https://docs.btcpayserver.org/Payouts/) and [Greenfield API reference](https://docs.btcpayserver.org/API/Greenfield/v1/). Provider API behavior and scopes are not yet runtime-verified.

Use the provider's existing claim/payout flow. A created refund link is not a completed payout. Persist an immutable refund request, provider-side IDs and amount/currency policy; reserve refundable balance atomically, distinguish excess (not invoice credit) from native partial/full invoice refunds, reconcile durable state before native accounting/service changes, and handle externally completed refunds. Never infer a payout destination from the inbound transaction; verify authorized customer ownership, recipient claim, network and destination. Reuse existing permissions and audit mechanisms; segregate refund credentials from receive-only keys, avoid wallet seed/private keys in Paywarr. Automatic payout, if supported and approved, is separately opt-in with configurable limits, review/escalation, kill switch and provider-controlled signing. No automatic retry of uncertain money movement; no payout without verified settlement and available refundable balance. Existing receive-only behavior must remain intact.

For BTC-1–3, run characterization and real-provider checks before writing any replacement code. Record verified evidence and deficiencies; implement only demonstrated gaps. Current automatic credit trusts BTCPay's confirmations, not an independent wallet check. Explicitly review that trust boundary and independent read-only evidence options before mainnet approval; fail closed on ambiguity.

No automatic wallet debits/billing agreements, other coins, retired Bitcart checkout, new wallet custody, or cross-gateway switching are part of this plan. No production funds, no merge or publication is authorized by this planning change.

## Service Engine MVP

Reuse Paymenter service IDs and lifecycle hooks. Define explicit operations (provision, suspend, resume, terminate, reconcile; renew/update only where supported). Model provider and external identifiers separately from the service ID. Proposed operation states: pending, running, succeeded, retryable failure, manual review, permanent failure. Actual service states and migration mapping must be derived from the existing implementation before schema changes. An unknown provider result must not be blindly repeated.

Acceptance scenarios: duplicate paid event; same customer with two subscriptions or shared libraries; payment after suspension; failed revoke; identity mismatch; provider timeout after remote success; worker crash; retry after restart; cancellation racing renewal; trial conversion preserving history; full vs partial refund; account deletion with failed external cleanup; migration and rollback without silently removing access.

## Automation example

Verified invoice paid -> validate product and ownership -> request service activation -> wait for confirmed provider outcome -> send one welcome notification -> schedule renewal reminder. Failure -> actionable incident, safe retry or human review. Flow authors must not be able to bypass billing or authorization invariants. Use allowlisted actions and bounded executions; no arbitrary shell/URL execution in MVP.

## Release policy

Work on feature branches targeting develop. Keep docs, README, changelog, migration and rollback notes synchronized with shipped changes; release notes describe publicly delivered changes, not discarded private experiments. Every behavioral change requires a failing characterization/regression test first, then implementation and full CI. Dev builds follow the existing pipeline; beta/stable require separate exact-candidate verification and explicit approval. The published v2.29.0 stable remains unchanged while this roadmap is developed. No release or live enablement is implied by approval of this plan.

See [foundation inventory](platform-foundation.md), [release readiness](release-readiness.md), [development](development.md), [MoneroPay transition](moneropay-transition.md).

### Crypto audit follow-up (2026-12-20)

Owner-operated testnet checkout showed a real receipt awaiting confirmation on 2026-12-20; settlement and webhook delivery are not yet independently verified. Follow-up: display the received BTC amount, last provider check and honest waiting guidance; correct the misleading testnet settlement text. No guessed confirmation counts or ETA, extra permissions, or changes to settlement policy.

Issues #187–#193 track shared invoice reservation, native checkout feedback, readiness diagnostics, mainnet opt-in, Lightning presentation, admin UX and compatibility. The audit branch implements shared reservation and safe error feedback, explicit BTC deployment authorization, transport diagnostics, one-at-a-time Lightning presentation and localizable Monero settings. Remaining gates: concurrent connection tests, actual provider and webhook readiness, BOLT11 decoding/expiry verification, full cross-theme browser checks and exact-candidate CI. Paymenter v1.6.1 is selected by the Dockerfile but is not yet listed as tested in `paymenter-compat.json`. Do not mark the audit issues complete or publish before their verification criteria pass.

Checkout follow-up: retain the recorded completion time, first observed receipt, elapsed time and validated on-chain IDs on the final receipt; improve the mobile waiting layout. Numeric confirmations and network-specific explorer links require verified provider/network information; do not infer them from payment status. Real settlement and webhook evidence remain open.

Optional BTC block counter follow-up: use the documented store wallet transaction GET with store-limited read-only permission and invoice checkout speed policy; show minimum count across identified on-chain receipts. Keep current LowSpeed creation policy and settlement rules unchanged. Wallet permission/response compatibility on the owner's actual BTCPay 2.x instance still needs verification. No external explorer or RPC exposure.

## Legacy server identity (#150)

[Inventory and migration gates](server-identity-migration.md): phase 1 adds a read-only database inventory and extends the existing real SQLite/MariaDB upgrade/restore fixture with server identity, settings and queue history. No runtime or persisted rename in this phase; require green CI and subsequent explicit migration work before closing #150.

## Paywarr Studio V3

[S0 audit and S1–S10 gates](paywarr-studio-v3.md) · [handover](studio-v3/HANDOVER.md) · [open decisions](studio-v3/DECISIONS.md) · [designs and recommendation](studio-v3/DESIGN.md) · [specification](studio-v3/SPEC.md) · [implementation](studio-v3/IMPLEMENTATION.md)

S0 documents feasibility on the merged Next Experience views. Extend optional Theme Studio and the six native packs. Prioritize protected regions and concurrent edit safety before broader page editing. **Design approved by the owner (checkpoint 2026-12-26):** Storyline (prototype C) with the resizable panels and advanced tools of A and the guided setup and ready-made ideas of B. Staff change freely between customer, all pages and one page; the page overview uses light outlines with lazy loading. **S1–S9 are built** on draft PR #294 (Claude, 2026-12-26); S10 needs real devices, a screen reader by ear and the owner's word on the earlier editor ([state](studio-v3/PROGRESS.md#claude-from-2026-12-26)). Nothing is merged. Keep existing settings and classic admin usable during rollback.
