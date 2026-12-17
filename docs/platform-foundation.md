# Platform foundation — phase 0

Status: started 2026-12-17; source/documentation inventory only. No runtime tests executed by this review. No schema or behavioral changes in this slice.

## Existing capabilities to preserve and reuse

| Capability | Existing evidence on develop | Decision |
| --- | --- | --- |
| Billing and lifecycle | Paymenter; `extensions/Servers/Paywarr/Paywarr.php` imports native service, invoice and transaction events and uses lifecycle concerns; `docs/how-it-works.md` | Keep native billing and service models; adapt at the provisioning boundary |
| Provider access | `MediaAccessClient.php`, direct Plex/Jellyfin/Emby/Silo adapters described in `docs/development.md` | Characterize all existing adapters before extracting a shared contract |
| Retries and account ownership | existing one-time invitation reuse, cleanup and customer deletion safety documented in `docs/development.md` and `docs/subscriptions.md` | Preserve safety behavior; inventory persistence/locking and external-operation uncertainty |
| Gifts, referrals, loyalty | `Concerns/Gifts`, `Concerns/Loyalty.php` (referral code, rewardReferrals, customerPause/customerResume); gift codes already use Paymenter coupons | Reuse existing features; no parallel coupon/reward system |
| Customer experience | README, Dashboard, Notifications, Help, HomeScreen, Stats and Seasons | Consolidate existing functions; PWA-related capabilities need audit before new work |
| Monitoring and admin | Health, Capacity, AtRisk, Reports, Stats and Tracearr/Silo integration | Unify actionable incidents; preserve source-specific accuracy and permissions |
| Crypto | `docs/moneropay-transition.md`, native gateway and test suite | Stagenet only for actual testing until existing gates pass; do not alter mainnet switches or historical reconciliation |
| Themes and plugins | `docs/development.md`, server/other/gateway extensions, Paywarr and admin themes | Keep Paymenter extension compatibility; inventory current SDK before expanding |

## First implementation slices (in order)

1. Read the actual create/suspend/unsuspend/terminate lifecycle methods and all callers, retry/cleanup, ownership and grant storage, and corresponding scenario tests. Record exact file/method references and invariants; identify existing coverage versus gaps. Verify current develop commit and CI. This document is the initial inventory, not a complete code audit.
2. Add characterization tests for any uncovered lifecycle invariants (begin with duplicate provisioning and provider failure/recovery). Observe RED for a genuine uncovered bug before any fix, and GREEN afterward; preserve existing passing behavior. Do not invent a second service model.
3. Propose a provider-neutral contract that wraps existing direct operations without altering defaults; test contract against current adapters. Record an ADR including data ownership, idempotency and rollback before introducing persistence.
4. Introduce feature-flagged operation journaling only after reviewing existing data storage and native Paymenter hooks. Add reversible migration and both database integration tests. Shadow comparisons must perform no external mutations.
5. Start Clubarr API contract design independently of implementation; do not activate an integration until both sides agree on grants, identity and lifecycle semantics.

## Regression matrix

| Scenario | Expected invariant |
| --- | --- |
| Same create request delivered twice | Reuse existing owned grant/invitation; never create two external accounts |
| External timeout with unknown result | Reconcile ownership/result before retry; uncertain result is reviewable |
| Shared access across active services | Revocation of one service must not remove entitlement still needed by another |
| Suspension and later paid invoice | Preserve owned account/history when possible; restore only authorized entitlement |
| Trial converts to paid | Reuse same authorized identity; no duplicate welcome/invitation |
| Cancellation while renewal arrives | Recheck authoritative service state and serialize conflicting operations |
| Full/partial refunds | Preserve documented full refund suspension and partial refund behavior; external disputes remain manual until verified |
| Customer deletion with unreachable provider | Do not remove local ownership record while external cleanup remains unsafe |
| Restart during pending operation | Durable retry/reconciliation without duplicate side effects |
| Existing install upgrade/rollback | Preserve services, customer identities, credentials, invoice history and legacy crypto records |
| Staff/customer boundary | No cross-customer access to service data or actions; secrets redacted |

These are acceptance targets, not claims that each scenario is missing or already tested.

## Repository test commands

Per `docs/development.md` and `.github/workflows/tests.yml`:

- `bash tests/run.sh` (PHP 8.3+, Python 3, curl); focused topics via `tests/run.sh <topic>`. Verify exact topic filenames first.
- `php tests/seasons/run.php`; `bash tests/stats/run.sh`.
- Use the existing Tests workflow for PHPStan, browser, install, crypto, Stats and SQLite/MariaDB integration. Use the existing Docker candidate/recovery gates before Dev publication and exact release approval before beta/stable.

The historical baseline in release-readiness is not evidence that the present branch is green. Record a current commit and workflow links before marking phase 0 complete. Real provider and payment sandbox checks must remain isolated from live customer accounts and funds.

## Phase 0 follow-up — v2.29.0 baseline

Reviewed the published 2.29.0 source at `7b98d126ae0ccad3b09fe91f51c38e0bca6d6b14` on 2026-12-17. [Stable publication](https://github.com/paywarr/Paywarr/actions/runs/49965586315), [Tests](https://github.com/paywarr/Paywarr/actions/runs/49964693007) and [Paymenter check](https://github.com/paywarr/Paywarr/actions/runs/49964693115) passed. Develop has been fast-forwarded to that commit; [Dev publication](https://github.com/paywarr/Paywarr/actions/runs/49969047962) was still running when inspected. These are baseline results, not tests of future Service Engine code.

| Boundary | Source at baseline | Findings and work to validate |
| --- | --- | --- |
| Native lifecycle | Paywarr.php:1392–1730 | createServer, suspendServer, unsuspendServer, upgradeServer and terminateServer already cover Paymenter callbacks. Gift and top-up paths are different commercial operations; exclude them from first adapter. Delayed cancelled activation guarded; investigate serialization across all access entry points. |
| Grant ownership | Concerns/Grants.php:350–436,496–606,628–657 | Per-service, per-server/seat properties; existing invitations and users reused, identity checked, migration protected. Sequential reuse is not proof of concurrent idempotency. Provider creation precedes storage of invitation identity, so a crash/unknown response is a candidate gap to reproduce. |
| Provider contract | MediaAccessClient.php; OwnClient.php:165–222,442; SiloClient.php:142–187; PlexAccessClient.php:153–202 | Existing client interface is low-level and should remain. Local invite store already uses a lock; this alone does not establish atomicity across Paymenter service and provider stores. Silo POST disables automatic retries and returns a one-time claim URL. Plex invitation is local; actual remote sharing occurs later. Do not equate issuing an invitation with confirmed access. |
| Retry and stale actions | Concerns/Health.php:64–146; Paywarr.php:1331–1365,1490–1659 | Existing durable wizarr_pending property covers suspend/terminate; retry refreshes service and drops stale markers. Comment explicitly notes refresh is not a distributed lock. Hourly scheduler overlap protection does not serialize all concurrent web/queue requests. Activation/resume uncertainty requires separate characterization. |
| Refund/deletion | Concerns/CustomerLifecycle.php:58–126,203+ | Deletion blocks if cleanup throws; refund path uses database transaction/row lock. Preserve behavior and avoid holding a database transaction during remote network calls. |
| Existing tests | tests/cases/subscriptions.php:44–81,164–312,408–520,624–731,915–1002; tests/cases/access-jobs.php | Sequential duplicate create, repeated cancellation, ownership, stale retry, renewal, trial adoption, full/partial refund and secret redaction already have scenarios. Do not duplicate these tests without an additional failing case. |

### Next slice: characterization before implementation

1. Reproduce duplicate activation when both jobs start from the same stale property snapshot; separately simulate remote success followed by response loss or process interruption before property persistence. Confirm exact provider behavior, including the one-time Silo link. A suspected gap is not a confirmed regression until a failing test demonstrates it.
2. Model a suspend/retry racing a paid renewal or cancellation, with authoritative service state re-read before dispatch. Include shared entitlements and extra seats. Validate SQLite and MariaDB concurrency, rather than relying solely on PHP stubs.
3. Prove what can be recovered after restart for each provider, and when human review is necessary. Never infer ownership from username/email alone or blindly repeat an ambiguous provider write.
4. Only then implement a minimal service-level coordinator around existing Paymenter callbacks, keeping default legacy behavior. No migration, provider switch or additional external request in this documentation PR.

### Proposed phase 1 contract (review draft)

- Native Paymenter service/invoice remains authoritative for commercial eligibility; existing grant properties remain authoritative for legacy access ownership until a separately tested migration.
- A service operation has a stable operation ID, service ID, operation kind, desired-state generation, provider/connection identity, target grant/seat and redacted outcome. A new renewal/cancellation generation supersedes older requests; do not deduplicate all future renewals by service ID alone.
- Provider capabilities explicitly differentiate local invitation creation, remote invitation creation, accepted access, disable/enable versus revoke/reinvite and supported reconciliation. Reuse MediaAccessClient via a legacy lifecycle adapter; never call an existing and new adapter to mutate the same grant.
- Candidate durable journal states: pending, running, succeeded, retryable_failure, manual_review, permanent_failure, superseded. Ambiguous writes require proof of remote result or manual review. A failed provider read is unknown, not revoked.
- Future persistence ADR must specify unique operation identity, short transactional reservation, leases/fencing and stale generation protection, provider reconciliation strategy, redacted audit and recovery. No database lock held across external I/O; no claim of exactly-once remote behavior without a provider contract.
- Rollout: characterization -> contract tests -> opt-in journal and read-only shadow comparisons -> migration/rollback tests -> opt-in legacy adapter; Clubarr API remains separately scoped. Do not introduce customer-facing behavior in phase 0.

Still open: all callers (including customer claim/admin/maintenance and direct provider account writes), exact per-provider reconciliation capabilities, shared-grant behavior and real concurrency tests. No new runtime tests were run in this review.

## Progress

- [x] Record platform direction and phase ordering.
- [x] Inspect repository README, development, lifecycle, subscriptions, release readiness, MoneroPay transition, test workflow, extension entry point and selected concerns.
- [x] Document reuse decisions and initial acceptance matrix.
- [ ] Complete method-level lifecycle/storage audit and test inventory.
- [x] Record verified v2.29.0 stable baseline and initial method-level findings.
- [ ] Complete characterization tests, including concurrency and unknown remote outcomes; run full gates.
- [ ] Approve Service Engine contract and migration ADR.
- [ ] Implement feature-flagged Service Engine first slice.

## Phase 1A implementation progress

The isolated [operation policy](../extensions/Servers/Paywarr/ServiceEngine/OperationPolicy.php) and its standalone contract tests are now implemented. The test script failed locally before the policy existed and passed after implementation (PHP 8.4); both files passed PHP syntax checks. The Tests workflow runs the new test on PHP 8.3. Full CI is required; the full repository suite could not be run locally in the network-isolated session. No existing runtime hooks were changed.

- [x] Pure operation identity, generation and dispatch/outcome decisions.
- [x] [Journal ADR draft](service-engine-adr.md), including cross-target conflicts, fencing and rollback.
- [x] [Phase 2 API contract draft](clubarr-integration-contract.md) and [phase 3/4 design draft](automation-action-center.md).
- [ ] Independent review of ADR and actual lifecycle callers; characterize concurrent/unknown write failures using real SQLite/MariaDB and provider stubs.
- [ ] Durable journal, provider adapters and shadow projection; no production enablement yet.

Phase 0 remains open for characterization and review; later phases are design only unless stated otherwise. An independent reviewer should examine target identity, shared grants, generation allocation and fencing before phase 1B persistence.
