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

## Progress

- [x] Record platform direction and phase ordering.
- [x] Inspect repository README, development, lifecycle, subscriptions, release readiness, MoneroPay transition, test workflow, extension entry point and selected concerns.
- [x] Document reuse decisions and initial acceptance matrix.
- [ ] Complete method-level lifecycle/storage audit and test inventory.
- [ ] Verify current CI baseline; add focused characterization tests and run full gates.
- [ ] Approve Service Engine contract and migration ADR.
- [ ] Implement feature-flagged Service Engine first slice.
