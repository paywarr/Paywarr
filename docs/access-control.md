# Access Control — application and invitation-only storefront

Status: phase 1 admission policy, phase 2 internal application/invitation workflow and storage adapter, and part of phase 4 internal administrator review implemented. SQLite and MariaDB stale-snapshot tests passed on 87bb6fe741a70284ec8557f9ca390fea76d965a3; later changes require fresh CI. No settings switch, public/admin routes, registration changes or customer access changes yet. Public behavior remains unchanged.

## Reuse-first audit

Reviewed Paywarr develop 35730b54bab316a1ef1fa501f4eabfe8579fd9f1 and Paymenter v1.5.9. Clubarr's Applications service was consulted only as a UX reference; no dependency, shared API or code integration.

| Existing capability | Reuse decision |
| --- | --- |
| Paywarr ShopGate.php, Concerns/Discord.php: shopAccess, guardCheckout, finishDiscordSignIn; Paywarr.php: boot | Extend existing storefront and transactional checkout guards, preserving Discord requirements. Current route list covers only categories, products, checkout and cart; current checkout guard applies only to Wizarr products. Neither alone is a complete private storefront. |
| Paywarr Concerns/Settings.php and Admin/Pages/PaywarrSettings.php | Reuse shop-wide settings and admin navigation; do not create a new settings subsystem. |
| Paywarr Waitlist | Separate purpose: sold-out product capacity. Do not equate being on a waitlist with approved storefront access. |
| Paymenter routes/web.php, app/Livewire/Auth/Register.php and app/Attributes/DisabledIf.php | Reuse native registration and registration_disabled; audit Livewire hydration/action enforcement and registration-disabled behavior before wiring. Native registration already handles CAPTCHA, terms and custom properties. |
| Paymenter app/Http/Controllers/SocialLoginController.php | Native social login finds existing accounts; Paywarr's Discord callback can create accounts. Both must respect admission policy; never auto-link an account based solely on an application email. |
| Paymenter app/Livewire/Auth/Password/{Request,Reset}.php, UserObserver.php, Admin/Resources/UserResource/Pages/CreateUser.php | Reuse native password broker, email verification, account creation and User events. Do not implement another password/authentication system. |
| Paymenter app/Livewire/Cart.php: checkout | Checkout locks user/product and creates services in a transaction. Validate admission at the real transaction boundary for every storefront product, not just Paywarr services. Preserve authorized admin/API operations and existing billing jobs. |
| Paymenter routes/api.php, Admin/UserController.php | Existing permission-based admin APIs remain unchanged. Review authorized account/order creation paths; no public purchase bypass. |

No dedicated application/approval workflow identified in the inspected paths. Further review confirmed that Paywarr's PublicInvites grants a free subscription and ShopInvites supports existing media-account adoption; neither is shop admission. Preserve those workflows and reuse the native Paymenter properties table (v1.5.9 migration 2024_07_15_134515_create_properties_table.php, unique key/model_id/model_type) rather than adding a second authentication store or a new migration.

## Product behavior

- Public (default/off): preserve native storefront and current Discord requirements exactly.
- Application only: public landing page with apply, login, and private application status. Admin reviews applications and may request information, approve or decline. Authorized administrators may also issue a direct invitation without a prior application or second approval. Closing the public application form does not disable direct administrator invitations.
- Invite only: no open applications; an authorized administrator can issue a direct invitation. Both restricted modes use the same invitation issuance and redemption workflow, with no separate invitation system. Unredeemed, expired or revoked invitations do not permit shopping. A valid invitation redeemed by its intended verified identity leads to the same approved admission as an approved application. It does not create a paid subscription or bypass checkout.
- Approved applicants use the existing Paymenter account and authentication flows. Prefer native email verification and password broker rather than a parallel registration implementation. Verify terms and required custom fields before access. If native registration cannot safely consume an invitation, provision only an explicitly approved account with random credentials and verified mailbox onboarding using native mechanisms. Never create an account or grant access merely because a submitted address matches.
- Existing customers: explicit grandfathering at activation, with preview and reversible admin control. No dynamic bypass merely because an account has a service. Revoked users cannot purchase new products, but may manage existing obligations, pay invoices, cancel services and get support. Staff retain authorized admin access.
- Theme-independent access checks. Public landing must not expose restricted products through native home, Paywarr catalog, direct links, alternate theme, product feeds or stale Livewire state. Hiding navigation is not authorization. Public login, recovery, email verification, legal pages and payment callbacks remain reachable as appropriate.
- The new policy is an additional requirement, not a replacement for existing Discord membership checks, product requirements, permissions, capacity, trial eligibility or native checkout rules.

## Delivery slices

1. **Admission policy** — pure policy and 34 regression scenarios. Public/off and explicit grandfathering preserve compatibility; unredeemed, pending, denied, revoked, unknown or invalid closed-mode state cannot enter the shop. Staff bypass only when authenticated. New approved users require verified email. Unknown mode fails closed. Null mode means explicitly unset, not an unsuccessful settings read; runtime must distinguish configuration failure. This policy alone cannot authorize an actual purchase.
2. **Durable applications and invitation workflow** — confirm Paymenter native extension storage/migration mechanism; record minimal application data and configurable question snapshots, versioned decisions with authorized reviewer, timestamps and audit. Use transactional decisions, unique pending request per normalized identity, bounded submission rates/CAPTCHA, expiring single-use invitation bound to verified identity and user ID. Direct administrator invitations must work independently of public application availability. Record issuer, issue time, expiry, redemption and revocation; optional application reference only. Reuse the same invitation workflow after an application approval. A direct invitation must never silently override an explicit revocation; any restoration requires an authorized, audited decision. Generic public responses prevent account enumeration. Use native support/notification facilities where appropriate; do not duplicate helpdesk, authentication or email verification. Define data retention and deletion.
3. **Enforcement** — compose native and Discord checks; server-side authorization on all storefront reads, registration/alternative sign-in, cart writes and final purchase; admin/API permission exceptions only after explicit verification. Review native upgrade paths and product visibility. Never block payment webhooks, scheduled renewals or existing invoice payment as a side effect. Admission must be loaded from trusted storage, not customer-editable properties; bind approval to current verified identity and review email changes.
4. **Admin and public UI** — settings for modes, configurable questions, open/close applications, review, approve/decline/revoke, mail and invitations, a Create invitation action available in both restricted modes even with public applications closed, theme-aware locked landing and application status. Product visibility is a separate explicit option; buying always requires admission in closed modes. Existing admin permissions and theme components; no duplicate menus.
5. **Verification and rollout** — real Paymenter SQLite/MariaDB tests, concurrent decisions and redemption, direct invite without application in both restricted modes, direct invite with applications closed, wrong identity, expired/revoked/used invite, existing revocation and no automatic purchase, old sessions, direct Livewire checkout, standard and Discord/OAuth registration, alternative themes, direct links/catalog, existing obligations, admin operations, webhook processing, restart/rollback, upgrade from stable and browser mobile/desktop. No activation switch until the complete feature passes. No stable publication without separate approval.

## Phase 2 implementation checkpoint

- AdmissionWorkflow: submit only while applications are open; authorized direct invitations in all three modes without an application; same issuance path for approved applications; decline, reissue, verified identity redemption and revoke. Store only SHA-256 token digests, never plaintext tokens. Proposed maximum validity is 30 days; token generation must use random_bytes(32) in the trusted caller. Direct invitations cannot silently override declined or revoked admission. Redemption binds approval to the Paymenter user ID and normalized verified email; changed identity needs review. No media access or purchase is created by admission.
- AdmissionStore: individual versioned rows in the existing properties table; duplicate creation rejected and conditional update against the expected previous record prevents a stale administrator decision or stale redemption from overwriting a newer state. Validate record shape and storage size; database/read errors propagate instead of silently appearing as a missing record. Keys hash normalized email for indexing, not anonymization. Application answers and emails remain personal data; access, retention, backup/export handling and redacted audit need review before exposing this workflow.
- Internal workflow and store are not authorization boundaries. Future controllers must obtain identity from the authenticated account, check verified email and current permissions, use cryptographically random tokens, check current mode and revalidate the record in the actual transaction. No route accepts these records from a browser. Need a user-ID-level revocation and email-change policy across identities, grandfathering and explicit audited restoration before activation; email-only lookup is insufficient for those cases.
- Latest actor, state, time and version are recorded, not a complete append-only decision history. Add sanitized audit records and native mail delivery/retry handling before an admin can issue or resend invitations. Existing Paymenter terms, custom fields, password broker and email verification remain authoritative.
- Next: verify stale decisions on actual SQLite and MariaDB; simultaneous-worker tests still required. Then design and implement the native onboarding handoff, public/admin endpoints, permission and privacy checks, and only afterwards enable storefront enforcement. No live lock until the entire flow is covered.

## Phase 3/4 checkpoint

- Added AdmissionReview as an internal administrator boundary: obtain the actor from native Auth, require admin.users.viewAny to inspect and admin.users.create plus admin.users.update to issue/reissue, require admin.users.update to decline or revoke. Each mutation rechecks the expected record version; no untrusted actor ID. Random token generated server-side; only the digest is stored, plaintext returned once for a future mail-delivery caller. No email has been sent, no UI, public routes or activation switch yet.
- Reuse Paymenter v1.5.9 UserPolicy and config/permissions.php; current permission mapping is intentionally conservative and subject to independent review. Need real-auth integration tests (including role removal, impersonation and stale UI submissions). Local review suite uses a store double and native-auth doubles.
- Guard generic Paywarr JSON backup export/restore against all shop_admission: keys, case-insensitively. Reject a protected restore before any write, preserve ordinary backup behavior. Full Paymenter database backups remain necessary; rehearse recovery and reconcile admission/identity state before allowing writes after restore.
- Both native database fixtures passed on head 87bb6fe. PHPStan reported two already-narrowed is_string checks caused by inaccurate PHPDoc. Corrected input annotation to accept unvalidated values, preserving runtime checks. Fresh CI is required; no suppression added.
- Audited Paymenter 1.5.9 native OrderObserver and Order/Creating event (called before order insertion), UserObserver and User/Creating event, ComponentWithProperties and native Register. These are candidate reuse points, not proof of complete coverage. Native Cart locks the user before order creation in its transaction; verify any other customer order/upgrade paths and all direct free/trial/gift/referral/public invitation service writers. Preserve approved native registration terms, CAPTCHA, custom properties, verified email and password reset. Do not copy upstream checkout or auth. Do not wire the lock before the identity, registration and revocation model is reviewed.
- Mandatory open issues: stable user-ID-level admission and revocation across email changes, atomic verified redemption including account ownership, invitation delivery/privacy, safe activation/grandfathering and rollback, complete route/Livewire/write-path coverage, configurable public visibility, admin/public UI. See [independent review handoff](access-control-review.md).
 
## Review checkpoint (account binding)

- Approval and revocation now also write an account row `shop_admission:user:<id>` in the same transaction as the record. `AdmissionStore::forUser()` is the lookup for enforcement. A revoked account stays revoked under any email, and an approved account whose email changes needs review. See [the review results](access-control-review.md#review-results-claude-2026-12-17).

## Verification so far

Local PHP 8.4: test script failed before class existed; 34 scenarios passed after implementation, both files syntax-checked and committed blobs matched local source. AdmissionWorkflow and AdmissionStore codec each failed locally before their implementation existed, then passed their focused PHP 8.4 test scripts. PHP syntax checks passed for those files and tests; committed source/test blob hashes matched local tested files. The Tests workflow runs the admission, workflow and codec suites on PHP 8.3, plus a separate SQLite/MariaDB integration matrix using the published 2.29.0 image and mounted candidate classes. The integration fixture tests duplicate creation and sequential competing stale snapshots, not simultaneous workers. Both database jobs passed on 87bb6fe; full Tests failed on PHPStan as described above. Backup isolation and administrator review tests failed before their implementations, then passed locally on PHP 8.4 with test doubles; committed blobs verified. Docker and PDO database drivers were unavailable locally. Updated full CI, real-auth and concurrent integration, runtime/browser checks remain unverified. No changes to production behavior.

## Enforcement prerequisite — protected mode read

- Claude's final review head `8b985f6e7dccea46f434c79f0651a3fbfacc0b2b` had successful Tests, Develop candidate, and Dev and beta channel workflows before this slice.
- `AdmissionStore::mode()` reads the uncached native properties row `shop_admission:mode` (model_type paywarr, model_id 0). The canonical stored values are JSON strings `"public"`, `"application"`, and `"invite"`. A successful query with no row is the legacy public default. An invalid value or storage exception is `unavailable`, never public. The existing prefix guard excludes the mode from ordinary JSON export and rejects any attempted restore of it.
- Added native SQLite/MariaDB fixture coverage of absent, valid, corrupt, and unknown modes plus simulated database failure; backup tests explicitly cover the mode key. Fresh CI is required; local PHP and Docker were unavailable.
- No mode writer, setting switch, route, or runtime enforcement has been added. Activation still requires a permission-checked explicit transition, grandfathering and recovery plan (including rollback/full database restore), checkout transaction and link-flow enforcement, verified onboarding and UI. Do not write the mode key manually or merge/publish/enable the feature before that review.

## Parallel implementation checkpoint — onboarding and administration

- Claude owns storefront and checkout enforcement on a separate integration branch; keep this branch focused on the native account onboarding and review UI contract. Neither branch may activate the feature or publish a release independently.
- `AdmissionOnboarding::redeem(string $token): bool` takes no browser-supplied identity or mode. It rejects impersonation, reloads and locks the native authenticated Paymenter user, requires `email_verified_at`, checks the protected restricted mode, and delegates the one-time token and account binding to the existing workflow/store within the transaction. Responses are intentionally generic; no media account, order or subscription is created. No route calls this class yet. Rate limiting, CSRF, native registration/verification handoff, safe token delivery, and verified-email change behavior still require runtime integration and review.
- `AdmissionReview::issue(string $email, ?int $expectedVersion, int $days)` now reads the protected mode internally and rejects impersonation alongside existing permission checks. Do not send a mode or actor ID from the browser. Direct invites remain independent of application-form availability. `AdmissionReview::recent(?int $beforeId, int $limit)` is a permission-checked keyset-paginated list of admission metadata (max 100 records). Answers remain in authorized detail inspection only; token hashes never leave the review boundary. User/account binding rows and settings are not included.
- Added real native user onboarding and list fixtures to the existing SQLite/MariaDB CI matrix, and admin test-double coverage for list permission, invalid mode and impersonation. These latest commits require fresh CI. The previous mode-read head `34b153b` passed Tests and both admission integration DB jobs; its Develop candidate had a separate Seasons/MariaDB image-pull EOF, not an admission assertion failure.
- Remaining UI work: role-protected admin page, server-owned application questions, application submission with native CAPTCHA/throttling, private status and invitation redemption page, mail/reissue and audit/retention. Activation, explicit grandfathering/recovery and end-to-end coverage remain mandatory before exposing any locked shop.

## Phase 3 — storefront and checkout enforcement (branch `feature/access-control-enforcement`)

Built on `AdmissionStore::mode()` and `AdmissionStore::forUser()`; nothing
writes the mode row, so every install stays Public until a later phase
activates it.

- `StorefrontAccess` decides per request, uncached, through
  `ShopAdmission::decision`. Staff means a Paymenter role (`role_id`). An
  unreadable mode or admission is `unavailable` (fail closed).
- `ShopGate` is always on the `web` group. In Application Only and Invite Only
  it refuses the shop pages (`category.show`, `products.show`,
  `products.checkout`, `cart`) and Paywarr's catalog, shared-invitation and
  friend-pass pages to anyone not admitted: guests go to sign-in, unverified
  accounts to email verification, others to the dashboard. The Discord gate
  then runs exactly as before. `wizarr.shopLocked` is true when either refuses.
- `AdmissionGuard` checks inside the purchase transaction, on Eloquent
  `creating` for `Order`, `Service` and `ServiceUpgrade` (any product). It
  throws `DisplayException`, so Paymenter's checkout and upgrade roll back and
  show the message — whatever the theme, Livewire call or Paywarr flow
  (shared invitation, gift, referral, trial) created the row.
  - A signed-in customer is checked, and the owner too when someone else owns
    the row. While an admin impersonates, `Auth::user()` is the customer, so
    the customer's admission applies.
  - Staff (admin pages, admin API) are not restricted.
  - Console and queue work without a user (renewals, jobs) is not
    restricted. A web request without a user creating a row for an unknown
    owner is refused outside Public.
- Not touched: invoices, payments, renewals, cancellations, tickets. Changes
  to an existing service that create none of these rows (yearly billing,
  server switch) stay open to a revoked customer; an upgrade does not.

### Hardening

- **Revocation race.** Inside the purchase transaction the account binding is
  read with `forUser(..., lock: true)` (`FOR UPDATE`), the row `replace()`
  locks to approve or revoke. On MariaDB a revocation waits for the checkout,
  or the checkout reads the committed revocation. SQLite serializes writing
  transactions: a revocation cannot commit while the checkout's read
  transaction is open, and a checkout whose snapshot went stale cannot commit
  either. Tested with a second connection revoking between check and insert;
  on both databases the purchase committed and the revocation waited.
- **Staff by permission.** A role passes only with the permission for what it
  creates: `admin.orders.create` for orders, `admin.services.create` or
  `admin.services.update` for services (Paywarr's admin pages use update),
  `admin.services.update` for upgrades. Any other role (support, impersonate
  only) is a customer and needs admission. The shop pages are open to roles
  with any of these three. Paymenter's admin API passes with a key holding
  the permission.
- **Impersonation** goes through Paymenter's `ImpersonateMiddleware`: with
  `admin.users.impersonate` the request is the customer's, so the customer's
  admission applies; without it the session is dropped and the admin acts
  as themselves.
- **Yearly billing** is a new commitment: `yearlyOffer()` offers nothing and
  `switchToYearly()` refuses for customers who may not buy. "Keep paying
  monthly" stays open. **Server switches** stay open: they create no invoice
  or service, move only to an equal or cheaper choice, and a dearer one goes
  through Upgrade, which is refused.
- **Product exposure.** A global scope on `Category` empties root-category
  listings (`whereNull('parent_id')`) for web visitors who may not buy. That
  covers Paymenter's home page and shop menu in every theme. A service's own
  category (`$service->product->category`) is not a listing and still loads.
  Category, product, cart, catalog, shared-invitation and friend-pass routes
  are refused by `ShopGate`, also for direct form posts.

Verified on real SQLite and MariaDB (`integration/enforce.php`, and
`integration/http.php` over nginx and PHP-FPM with a configured Wizarr
server) and in unit tests (`storefront.php`).

Remaining risks:
- A theme or extension that queries products or child categories directly
  (not through root categories) can still list them; buying them is refused.
- Purchase paths that create services outside a database transaction get the
  check without the lock (none known in Paymenter 1.5.9 or Paywarr).
- A future job that creates a service while a customer is the authenticated
  user is checked against that customer.
- On SQLite a revocation that loses the race fails with "database is locked"
  and must be retried by the admin (no data is changed).
