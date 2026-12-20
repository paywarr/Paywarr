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

Before each implementation slice, inspect the actual Paywarr source and the pinned supported Paymenter source (currently 1.5.9), including models, extension hooks, events, jobs, permissions, admin pages, migrations and existing tests where relevant. Do not rely solely on product documentation or a newer upstream version. Record the reviewed revision and file/method references in the PR.

Classify each proposed capability as **reuse unchanged**, **extend existing**, or **new — demonstrated gap**. Prefer the first two. A new component needs evidence of the missing capability, explanation of why existing extension points are insufficient, and regression tests. If the supported upstream implementation cannot be inspected, mark the relevant design decision unverified and defer duplicating that behavior.

- Service Engine: retain native Paymenter service lifecycle, billing events and jobs and existing Paywarr grant ownership/retry paths. Add only proven missing coordination or recovery safeguards; review existing persistence and job facilities before introducing a journal. The isolated operation-policy prototype is not a second subscription engine.
- Action Center: extend existing Checks, Status, failed jobs, notifications and monitoring sources. No parallel health checks, notification store or duplicate admin menu unless a documented gap warrants it.
- Automation: inventory Paymenter scheduling, event hooks, queues and existing Paywarr mail, reminders, campaigns and Seasons rules first; reuse their execution paths rather than creating duplicate jobs.
- Customer experience: improve and consolidate native customer pages, invoices, credits and support, and existing Paywarr features; do not build a parallel ledger, wallet, helpdesk or account system.
- Plugins: extend existing Paymenter extension mechanisms and existing Paywarr plugins/themes where possible; no independent plugin loader or marketplace until a gap analysis justifies it.
- Clubarr and Paywarr are separate products. No cross-platform connector, shared database, payment bridge or integration API is planned. Keep existing APIs and extensions independent.

Remove or revise proposed roadmap components if the audit shows they are redundant. No production behavior changes on the strength of a proposed design alone.

## Delivery phases

| Phase | Deliverable | Exit gate |
| --- | --- | --- |
| 0 – Foundation | Inventory existing lifecycle, billing, tests and extension points; characterize behavior; record baseline and release blockers | Current scenarios and exact candidate CI recorded; regression gaps explicitly tracked |
| 1 – Service Engine | Provider-neutral lifecycle contract and registry; desired/observed state, durable operation journal, reconciliation; legacy adapter first | Duplicate/concurrent requests, timeouts, shared grants, upgrades and rollback proven on SQLite and MariaDB; old path remains default |
| 3 – Automation Engine | Typed event/condition/action registry, durable workflow runs, retries, audit, test mode; visual editor after execution engine | Duplicate/out-of-order events, bounded loops, timeouts, disabled flows, secret redaction, permissions and preview verified |
| 4 – Action Center | Unified actionable incidents from billing, provisioning, integration health, capacity, quotas and Stats | Deduplication, acknowledgement, assignment and resolution; no automated sanctions from uncertain playback signals |
| 5 – Customer Experience | Consolidated subscription, notification, rewards and support centers; existing gifts/referrals/Seasons reused; evaluate wallet/credits | Accessible responsive UI, ownership tests, localized states, ledger integrity and consent; no stored-value rollout without separate accounting/legal assessment |
| 6 – Plugin Ecosystem | Versioned SDK, compatibility manifest, extension points, example plugins, lifecycle/update checks; curated catalog later | Compatibility tests, permission/secret model, integrity checks, disable/uninstall/recovery; no arbitrary untrusted code execution promise |
| 7 – Optional expansion | General digital-service providers, multi-store/tenant evaluation and mobile/PWA enhancements | Separate product decision and threat model; tenant isolation before multi-tenant launch |

Priority: phases 0–1, followed by Action Center (4), Automation Engine (3), Customer Experience (5) and Plugin Ecosystem (6). The former phase 2 is withdrawn; phase numbers are retained for existing handoff references. Read-only Action Center improvements can proceed before the durable Service Engine journal. Start from the verified v2.29.0 stable baseline; all existing releases remain intact. Parallel work is allowed for independent tests, documentation and UI discovery, not for incompatible changes to the same payment/access path.

## Bitcoin gateway

Owner decision 2026-12-19: PaywarrBTCPay is a supported, independent gateway beside PaywarrMoneroPay. Guide: [Bitcoin with BTCPay Server](btcpay-gateway.md). The existing Greenfield client, attempts table, credit claims and permissions are reused; Paymenter stays the ledger.

| Step | Deliverable | Status |
| --- | --- | --- |
| A – Core | Payment rules, one open checkout per invoice, automatic recording once, earlier records kept | Implemented, tested against a simulated server |
| B – Webhook and networks | Signed webhook, minute check, testnet and mainnet apart, off by default | Implemented, tested against a simulated server |
| C – Pages | Customer's payment page and staff page in the shop's own design | Implemented |
| D – Lightning | Optional Lightning beside on-chain | Implemented, tested against a simulated server |
| E – Real server | A testnet payment on-chain and one over Lightning against a real BTCPay Server 2.x: exact, part, too much, late, and a webhook sent again | **Open. Required before any release with mainnet** |
| F – First mainnet payment | One small real payment by the owner | **Open. Owner only** |

Not planned: refunds from Paywarr, automatic renewal (Bitcoin cannot be charged), other coins, Taproot or older address types, and changing between Monero and Bitcoin on an invoice where one was started.

## Service Engine MVP

Reuse Paymenter service IDs and lifecycle hooks. Define explicit operations (provision, suspend, resume, terminate, reconcile; renew/update only where supported). Model provider and external identifiers separately from the service ID. Proposed operation states: pending, running, succeeded, retryable failure, manual review, permanent failure. Actual service states and migration mapping must be derived from the existing implementation before schema changes. An unknown provider result must not be blindly repeated.

Acceptance scenarios: duplicate paid event; same customer with two subscriptions or shared libraries; payment after suspension; failed revoke; identity mismatch; provider timeout after remote success; worker crash; retry after restart; cancellation racing renewal; trial conversion preserving history; full vs partial refund; account deletion with failed external cleanup; migration and rollback without silently removing access.

## Automation example

Verified invoice paid -> validate product and ownership -> request service activation -> wait for confirmed provider outcome -> send one welcome notification -> schedule renewal reminder. Failure -> actionable incident, safe retry or human review. Flow authors must not be able to bypass billing or authorization invariants. Use allowlisted actions and bounded executions; no arbitrary shell/URL execution in MVP.

## Release policy

Work on feature branches targeting develop. Keep docs, README, changelog, migration and rollback notes synchronized with shipped changes; release notes describe publicly delivered changes, not discarded private experiments. Every behavioral change requires a failing characterization/regression test first, then implementation and full CI. Dev builds follow the existing pipeline; beta/stable require separate exact-candidate verification and explicit approval. The published v2.29.0 stable remains unchanged while this roadmap is developed. No release or live enablement is implied by approval of this plan.

See [foundation inventory](platform-foundation.md), [release readiness](release-readiness.md), [development](development.md), [MoneroPay transition](moneropay-transition.md).
