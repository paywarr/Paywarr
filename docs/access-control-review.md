# Independent Access Control review — before enabling private storefront

Review PR #145 on feature/application-access-control. Keep the two products independent. Reuse Paymenter v1.5.9 and existing Paywarr code. Do not merge, publish, or enable the feature.

## Current implementation

ShopAdmission (pure admission decisions), AdmissionWorkflow (application, direct invite, redemption, decline/revoke), AdmissionStore (native properties table with conditional writes), AdmissionReview (permission-checked admin operations), protected JSON backup behavior. The prior SQLite/MariaDB stale-snapshot matrix passed. Current branch has new changes and requires fresh CI. No public/admin UI or active gate yet.

## Review priority

1. Inspect actual upstream Paymenter v1.5.9 and Paywarr runtime. Identify every guest/customer registration, sign-in, cart, order, upgrade, direct free/gift/trial/referral invitation and payment path. Prefer native events, ShopGate and existing hooks, not a second registration/checkout system. Include Livewire hydration and direct requests, alternate themes, old sessions, customer-facing APIs, native admin API and Discord account creation. Show exact source references.
2. Propose the minimal secure account-bound admission authority: approval must follow user ID across email changes, and revocation cannot be bypassed by switching email or redeeming another link. Reuse native storage, database uniqueness and native verified identity; no automatic linking by email. Review transactional binding and compare-and-swap on both DBs, case-insensitive SQL collation, concurrent redemption vs revoke and checkout vs revoke. Add failing regression tests and fixes for demonstrable defects.
3. Review native admin permissions, impersonation, token storage/delivery/redaction, application privacy, mail failure/reissue, question validation, duplicate requests and retention. Application Only must always allow authorized direct invites even when public applications are closed. Invite Only has no public applications. Approval permits shopping, never grants a free subscription. Preserve existing invoice payments, cancellation, support and admin operations.
4. Review safe activation, explicit grandfathering, configuration read failures, backup/restore and rollback. Ensure native Public behavior and Discord checks stay unchanged. No activation until complete tests and a reviewed recovery path.
5. Record a concrete prioritized implementation handoff with severity, code paths, regression tests and remaining gaps. Fix only well-understood defects in isolated commits; coordinate any architectural changes. Add real SQLite/MariaDB and browser tests where feasible. Report exact tested SHA, test outcomes and unresolved findings.

Codex can implement admin/public UI after the review freezes the backend contract. Do not create a parallel API, user system or Clubarr connector.

## Review results (Claude, 2026-12-17)

Reviewed `4b17eb5` against Paymenter v1.5.9 (tag `v1.5.9`, `ee729f7`) and Paywarr on this branch. Nothing is wired yet: no route, guard, setting or UI uses the classes. The lock therefore cannot be bypassed at runtime today, and it does not protect anything either. The findings below are about the backend contract that the enforcement will rely on.

### Fixed

| # | Severity | Finding | Fix | Regression test |
|---|---|---|---|---|
| 1 | High | **Revocation followed the email, not the account.** A revoked account could change its verified Paymenter email and redeem a new direct invitation, or an application approved under the new address. Approved state was likewise lost on an email change without a review path, and one account could bind two identities. | `AdmissionStore` writes an account row `shop_admission:user:<id>` (native `properties`, unique key) in the same transaction as the record's compare-and-swap, for every approval and revocation. `forUser($userId, $email)` reads the account first: revoked stays revoked under any email; an approved account with a changed email gets `pending` (needs review); a second approval for an account with a binding is refused (`DomainException`, nothing written). The account row is covered by the existing `shop_admission:` backup exclusion and restore guard. | `tests/access-control/integration/check.php` on real SQLite and MariaDB. The test commit `69ab42d` failed in CI with "a revoked account cannot redeem another invitation after an email change"; it passes with the fix `48c3347` (all CI checks green on that SHA, SQLite and MariaDB included). |

Future callers must use `AdmissionStore::forUser()`, never `AdmissionWorkflow::admission()` on an email record alone.

### Bypass review: entry points the lock must cover (Paymenter v1.5.9)

The enforcement must be server-side on each of these paths. Hiding them in a theme is not enough.

| Path | Source | What it can do | Required check |
|---|---|---|---|
| Native registration | `routes/web.php:26`, `app/Livewire/Auth/Register.php:57` (`User::create`) | creates an account | an account alone grants nothing; admission is checked at shop and checkout |
| OAuth login | `app/Http/Controllers/SocialLoginController.php:87` | logs in existing accounts only, by email | no account creation; fine. Never link an admission by email |
| Paywarr Discord login | `extensions/Servers/Paywarr/Concerns/Discord.php:642` (`User::create`) | creates an account | same as registration: no admission from account creation |
| Catalog, product, checkout pages | `routes/web.php:66-71` (`checkout` middleware), Paywarr `catalog`, `coming-soon` | browse and add to cart | Paywarr `ShopGate` route guard for restricted modes (configurable visibility) |
| Cart checkout (Livewire) | `app/Livewire/Cart.php:98` (`checkout`), service create at `:182`, user lock in its transaction | buys any product | `Order` creating event / `guardCheckout` in the same transaction, for **every** product (not only Paywarr's), reading `forUser` |
| Service upgrade | `routes/web.php:47`, `app/Livewire/Services/Upgrade.php` (invoice at `:233`) | buys more on an existing service | decide policy: a revoked customer may keep and pay existing services; an upgrade is a new purchase and should be refused |
| Paywarr public invitation | `paywarr/invitations/{code}` → `Concerns/PublicInvites.php:190` | free subscription for a guest | must require admission (or create an approved admission explicitly) in restricted modes |
| Paywarr referral and join | `Concerns/Loyalty.php:478, 529` (`invite`, `join/{code}`) | new customer through a link | admission required before any order |
| Friend pass, gifts | `Concerns/FriendPass.php:200`, `Concerns/Gifts.php:122` | access or a purchase for someone else | the receiving account needs admission |
| Own-account adoption | `Concerns/Join.php:165` (`account/{code}`) | adopts an existing media account | admission required |
| Switch server, yearly | `Concerns/SwitchServer.php:213`, `Concerns/Yearly.php:165` | new order or plan on an existing service | treat like an upgrade |
| Admin-created services | `Concerns/FreeAccess.php:362`, `Concerns/MoveToPaid.php:171`, `Api/Admin/OrderController.php:49`, `Api/Admin/ServiceController.php:53` | staff actions | permission-checked; keep working |
| Payments and renewals | gateway webhooks, scheduled invoices | pay existing obligations | must never be blocked |

### Open, prioritised (not fixed here)

1. **High — enforcement does not exist yet.** All paths above are unguarded. Do it in one place per kind: `ShopGate` (pages), `Order` creating event or `guardCheckout` inside the checkout transaction (purchase), plus explicit checks in the Paywarr link flows. Add a browser and direct-Livewire test per path.
2. **High — the mode setting is not designed yet.** `ShopAdmission::decision(null, …)` allows the shop, and an unknown mode is unavailable. A failed settings read must map to `unavailable`, not `null`. The mode must not be restorable from the Paywarr JSON backup without an explicit confirmation, because a restore could silently switch a private shop to public.
3. **Medium — redemption has no runtime caller.** Build it on `AdmissionStore::replace` (which now binds the account), taking identity only from `Auth::user()` with a verified email, and returning a generic answer to the browser.
4. **Medium — staff bypass.** `decision(..., $staff, ...)` must use permissions of the real authenticated user. While Paywarr impersonation (`Security/ImpersonateMiddleware.php`) is active, it must use the impersonated customer, not the admin.
5. **Medium — MariaDB locking.** `lockForUpdate` on a missing account row takes a gap lock, so two first approvals at the same moment can deadlock. That fails closed (an exception), but the future UI should show "try again". A concurrent-worker test is still missing for both databases.
6. **Low — no audit history.** Only the latest actor, state and time are kept. Restoring a revoked account needs an audited decision, and none exists. Retention and deletion of applications are still undefined.
7. **Low — no list of all admissions.** Admins can find records only by email. The review UI needs an account view: `forUser` plus the record, and the reason when an account is revoked under an older email.

Application Only keeps direct administrator invitations independent of the public form. `AdmissionWorkflow::invite` does not check whether applications are open, and an integration test now covers a direct invite and redemption without an application.

Not done: merging, publishing or turning anything on. No UI or enforcement was added.
