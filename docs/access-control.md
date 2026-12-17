# Access Control — application and invitation-only storefront

**Draft for integration testing.** Phases 1–4 now work together on the shop access branch. Phase 5 includes database, HTTP and Chromium checks. Production rollout remains a separate decision. Existing installations stay Public until a permitted operator confirms a mode change. No automatic migration of customers, account creation or checkout occurs.

## Phase 4 — managing shop access

Open **Paywarr → Access → Shop access** at `/admin/paywarr-shop-access`. Use a staging installation with the Paywarr server extension loaded. The public entry point is `/shop-access`. In either private mode the home page sends people without shop access there. Guests in either private mode are restricted to the admission portal and authentication routes, not other customer pages (even direct URLs and stale Livewire snapshots). Native sign-in, recovery, verification, CAPTCHA and Discord rules still apply. New self-service accounts require the latest unexpired invitation for their email address. An account by itself grants no shopping rights. Explicit signed email preference links, technical assets and machine callbacks keep their existing authentication.

| Mode | Customer experience | Administrator action |
| --- | --- | --- |
| Public | Normal storefront. The portal returns to the home page. | Review existing customers before changing modes. Codes can be prepared but only redeemed in a private shop. |
| Application only | Guests or verified customers can apply when the form is open. Verified customers can check their own status. | Set up to five questions, open or close the form, approve and invite, decline or send a direct invitation. Closing the form leaves invitations available. |
| Invite only | Sign in with a verified address and paste the most recent invitation code. The application form stays hidden. | Send a direct invitation, replace an unused code or revoke access. |

- A reviewer needs `admin.users.viewAny`. Decisions require `admin.users.update`, and issuing codes also requires `admin.users.create`. Changing settings and retaining verified customers require all three plus `admin.settings.update`. Impersonation disables review, form submission and redemption.
- The reviewer can search for an exact address or page through recent records. Lists omit answers and code digests. The detail view shows submitted answers. Approval sends an invitation. Only the verified recipient can activate it, once, within 1–30 days (default 7). Redemption binds the account ID and email. Reissue invalidates the previous code. A decline or revocation blocks a fresh direct invitation for that address.
- Configure a canonical HTTPS site URL and an enabled mail transport. The mail body contains a code and a fixed portal link. The URL never carries the code. Delivery uses the native mailer after commit, outside Paywarr's full-body email history. Review external transport logging before use. If dispatch fails, the page warns the reviewer. Correct the settings, then use **Issue new code**. A successful dispatch only indicates acceptance by the transport.
- The form uses the native CAPTCHA configuration, a submission limit and server-owned question labels. Generic guest responses prevent disclosure of previous applications. New answers cannot replace an existing submission. The review team handles follow-up through existing support.
- Application addresses and answers are personal data. Records persist until explicitly maintained. The audit rows store the action, actor, time, record key and version without the raw address, code or answers. Treat hashed keys as identifying information. Generic Paywarr JSON exports and imports exclude protected admission data. Protect full database backups and define retention before production use.

## Phase 5 — verification and rollout

1. Rehearse on an isolated copy with a working admin account, a full database backup and test mail delivery. Confirm native registration policy, mail verification and any required Discord connection. If registration is disabled, use an existing verified account or native administrator provisioning. A shop invitation cannot bypass registration rules. New guests enter their invited email and code on /shop-access to unlock native registration for up to 30 minutes. The invitation must still be valid at account creation. A different address is refused, also through Discord or a stale Livewire request. Register, verify the mailbox, then redeem the same code to obtain shop admission. Staff with user-create permission, authorized admin API keys and trusted console provisioning are unaffected.
2. Before restricting access, use **Keep an existing customer**. Preview the Paymenter user ID, verify the displayed address, then confirm **Keep shop access** individually. The server checks the current verified address again. Existing records, including revoked access, require separate review. Customers with active services receive no automatic exemption.
3. In the staging UI select the mode and type its exact value (`application` or `invite`). Saving applies the new mode immediately there. Check a fresh guest session, an existing session, a newly issued code and a revoked account. Confirm that invoices, services and support still work. Check that closing applications leaves direct invitations usable.
4. To reopen the shop deliberately, select Public, type `public` and save. This preserves application records and **allows normal public purchases**. If the shop must stay private, keep it in maintenance during a rollback. Restore the full matching database and application version together. Verify the protected mode, bindings and revocations before accepting traffic. A version without the guard cannot enforce a private shop. Never remove individual protected properties as a recovery method.

The Tests workflow runs `tests/access-control/integration/run.sh` with `DB=sqlite` and `DB=mariadb`. It mounts the candidate extension in disposable Paymenter containers, exercises real HTTP routes, native sessions, stale decisions, protected settings, invitation redemption, a captured mail transport, revocation and public rollback. The SQLite job additionally runs Playwright with `PORTAL_BROWSER=1`. Chromium checks the desktop review page, mobile application and invitation forms, native login, closing applications, direct invitations, redemption and revocation. Screenshots are saved in the `shop-access-preview` workflow artifact with disposable identities and empty code fields.

Before production, check external SMTP and CAPTCHA delivery, actual OAuth/Discord providers, the deployed themes, real upgrade and restore procedures, billing webhooks, and data retention. The fixture does not certify external services. Separate product previews and automatic deletion remain outside this draft.

## Phase 6 — review corrections and data retention

Administrators with the shop configuration permissions can select a record and confirm one of three independent actions. Each operation checks the record version, writes an audit event and commits atomically. No mail is sent by these actions.

- **Reopen for review** returns a declined application or a withdrawn, unused invitation to pending review. It grants no access. Use **Approve and invite** separately to send a fresh code.
- **Restore shop access** immediately reinstates the original verified account only when the account ID, current email and revoked binding still match. Changes of identity need separate review.
- **Delete answers** permanently removes the question and answer snapshot from a reviewed record. It preserves the email, account, decision, invitation expiry, access and audit history. Pending reviews keep their answers. Existing database backups retain their own copies until their scheduled expiry.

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

## Original product goals

- Public (default/off): preserve native storefront and current Discord requirements exactly.
- Application only: public landing page with apply, login, and private application status. Admin reviews applications and may request information, approve or decline. Authorized administrators may also issue a direct invitation without a prior application or second approval. Closing the public application form does not disable direct administrator invitations.
- Invite only: no open applications; an authorized administrator can issue a direct invitation. Both restricted modes use the same invitation issuance and redemption workflow, with no separate invitation system. Unredeemed, expired or revoked invitations do not permit shopping. A valid invitation redeemed by its intended verified identity leads to the same approved admission as an approved application. It does not create a paid subscription or bypass checkout.
- Approved applicants use the existing Paymenter account and authentication flows. Prefer native email verification and password broker rather than a parallel registration implementation. Verify terms and required custom fields before access. If native registration cannot safely consume an invitation, provision only an explicitly approved account with random credentials and verified mailbox onboarding using native mechanisms. Never create an account or grant access merely because a submitted address matches.
- Existing customers: explicit grandfathering at activation, with preview and reversible admin control. No dynamic bypass merely because an account has a service. Revoked users cannot purchase new products, but may manage existing obligations, pay invoices, cancel services and get support. Staff retain authorized admin access.
- Theme-independent access checks. Public landing must not expose restricted products through native home, Paywarr catalog, direct links, alternate theme, product feeds or stale Livewire state. Hiding navigation is not authorization. Public login, recovery, email verification, legal pages and payment callbacks remain reachable as appropriate.
- The new policy is an additional requirement, not a replacement for existing Discord membership checks, product requirements, permissions, capacity, trial eligibility or native checkout rules.

## Original delivery plan

1. **Admission policy** — pure policy and 34 regression scenarios. Public/off and explicit grandfathering preserve compatibility; unredeemed, pending, denied, revoked, unknown or invalid closed-mode state cannot enter the shop. Staff bypass only when authenticated. New approved users require verified email. Unknown mode fails closed. Null mode means explicitly unset, not an unsuccessful settings read; runtime must distinguish configuration failure. This policy alone cannot authorize an actual purchase.
2. **Durable applications and invitation workflow** — confirm Paymenter native extension storage/migration mechanism; record minimal application data and configurable question snapshots, versioned decisions with authorized reviewer, timestamps and audit. Use transactional decisions, unique pending request per normalized identity, bounded submission rates/CAPTCHA, expiring single-use invitation bound to verified identity and user ID. Direct administrator invitations must work independently of public application availability. Record issuer, issue time, expiry, redemption and revocation; optional application reference only. Reuse the same invitation workflow after an application approval. A direct invitation must never silently override an explicit revocation; any restoration requires an authorized, audited decision. Generic public responses prevent account enumeration. Use native support/notification facilities where appropriate; do not duplicate helpdesk, authentication or email verification. Define data retention and deletion.
3. **Enforcement** — compose native and Discord checks; server-side authorization on all storefront reads, registration/alternative sign-in, cart writes and final purchase; admin/API permission exceptions only after explicit verification. Review native upgrade paths and product visibility. Never block payment webhooks, scheduled renewals or existing invoice payment as a side effect. Admission must be loaded from trusted storage, not customer-editable properties; bind approval to current verified identity and review email changes.
4. **Admin and public UI** — settings for modes, configurable questions, open/close applications, review, approve/decline/revoke, mail and invitations, a Create invitation action available in both restricted modes even with public applications closed, theme-aware locked landing and application status. Product visibility is a separate explicit option; buying always requires admission in closed modes. Existing admin permissions and theme components; no duplicate menus.
5. **Verification and rollout** — real Paymenter SQLite/MariaDB tests, concurrent decisions and redemption, direct invite without application in both restricted modes, direct invite with applications closed, wrong identity, expired/revoked/used invite, existing revocation and no automatic purchase, old sessions, direct Livewire checkout, standard and Discord/OAuth registration, alternative themes, direct links/catalog, existing obligations, admin operations, webhook processing, restart/rollback, upgrade from stable and browser mobile/desktop. No activation switch until the complete feature passes. No stable publication without separate approval.

## Admission storage and onboarding

- `AdmissionStore::mode()` reads the uncached protected `shop_admission:mode` property. A successful read with an absent row means legacy Public. A storage exception or invalid value fails closed. `AdmissionSettings` atomically updates the mode, form and audit with a version check and explicit confirmation for mode changes.
- `AdmissionWorkflow` validates transitions for a normalized email. `AdmissionStore` uses the unique native properties key, expected record and version to reject competing decisions. Only SHA-256 digests of random 32-byte invitation codes are stored. The review boundary removes digests from its results.
- Approved and revoked users have a separate account binding. `AdmissionStore::forUser()` keeps a revoked account revoked after an email change. Approved accounts with changed email need review. See [the review results](access-control-review.md#review-results-claude-2026-12-17).
- `AdmissionOnboarding::redeem()` reloads the native signed-in user under lock, requires verified email and a private mode, and consumes the invitation and writes the account binding and audit in one transaction. The web route uses an authenticated, CSRF-protected and throttled POST. The browser cannot supply an actor or account ID.

## Phase 3 — storefront and checkout enforcement (branch `feature/access-control-enforcement`)

The checks use `AdmissionStore::mode()` and `AdmissionStore::forUser()` on each request.

- `StorefrontAccess` decides per request, uncached, through
  `ShopAdmission::decision`. Staff need the selling permissions below. An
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
- Invoices, payments, renewals, cancellations and tickets remain available.
  See the separate rules below for annual billing, server switches and upgrades.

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


## Portal personalization and pending applications

In **Admin → Shop access → Portal texts and appearance**, administrators with the full shop configuration permission can edit the portal title, descriptions, labels, buttons, status messages and submission notices for application and invite-only modes. The preview uses the active theme; no independent palette or HTML is accepted. Restore defaults loads a draft that must be saved. Texts are versioned separately from admission settings and changing them does not invalidate existing application forms or codes. Native Paymenter account forms, CAPTCHA, validation and mail templates remain managed by Paymenter.

The navigation badge and Applications and invitations count show only pending applications, not issued codes or approved, declined or revoked records. Counts require the same review permission as the application list, and update on page rendering. Existing admission enforcement is unchanged.

## Capacity pools and paid access (issue #151)

Off by default. Both pools start unlimited and paid access starts `off`, so an
upgraded shop behaves exactly as before until staff change a setting.

**Storage.** An additive migration (`extensions/Servers/Paywarr/migrations`,
run by the image entrypoint and `install.sh`) adds `paywarr_admission_pools`
(limit, validity, optimistic version) and `paywarr_admission_seats`. The
admission record and account binding stay the only authority for *who* is
admitted; a seat only counts capacity and carries the grant's terms (expiry,
payment snapshot). `live_identity` is unique while a seat is reserved or active,
so one verified identity never holds two seats; `invoice_id` is unique.

**Ordinary pool** (invitations, approvals, retained and restored customers):

- Approval or a direct invitation reserves a seat until the code expires; a
  re-sent code keeps the same seat; revoking an unused code releases it.
- Redemption turns the reservation into an active grant with the pool's
  validity (empty: until revoked).
- A full pool hides the application form and refuses new applications (also a
  stale form or a direct POST); pending applications stay in review and are not
  seats. Staff approval and direct invitations are refused while full.
- At the first allocation after the upgrade every approved account receives a
  `grandfathered` active seat and every open invitation a reserved one, even
  above a newly set limit. Lowering a limit never revokes anyone.

**Premium pool** (paid access): `unlimited` or `limited` (staff set the number;
nothing is assumed). The buy entry appears only in a private mode, with sales
on and a free premium seat; when full only that entry disappears. An open
attempt can always be resumed from the portal.

**Payment.** Paymenter's own invoice, payment page and gateways. The invoice has
one line without a service, upgrade or credit reference, so Paymenter's paid
invoice processing ignores it.

1. A verified, signed-in, not-admitted customer sees the final amount (fee,
   currency, explicit tax treatment with Paymenter's tax rate) and accepts the
   terms. A new customer gets a short native registration window for their
   address; registration grants nothing.
2. Under the customer lock and the premium pool lock a seat is reserved with a
   bounded hold and one invoice is created; amount, currency, tax, terms,
   validity and the allowed gateways are snapshotted. A retry returns the same
   attempt.
3. `Invoice\Paid` and transaction events trigger a fresh locked settlement after
   commit; the hourly scheduler (every five minutes) reconciles. Admission is
   granted only when the invoice is paid and its succeeded transactions, from
   allowed gateways and not account credit, equal the snapshot exactly for the
   bound customer.
4. Account credit is refused before any balance is used. A manual mark-paid,
   another gateway, a changed invoice, an overpayment, a payment after a
   decline or revocation, or a payment after the hold lapsed goes to **review**
   (staff grant it if a seat is free, or record the refund). Nothing is granted
   on a redirect or a processing payment.
5. A processing payment keeps the hold for at most the configured settlement
   window; an untouched expired hold cancels the invoice (Paymenter no longer
   offers it for payment) and releases the seat.
6. A refund or chargeback that the gateway reports (succeeded payments no longer
   cover the amount, or the invoice is cancelled) ends the paid grant and frees
   the seat. Staff can also record a refund made outside Paywarr.

Ending access (expiry, release, refund, revocation) never cancels services or
touches invoices and support. Turning sales off keeps grants and open attempts.
Expiry is checked on every guarded request and purchase, before reconciliation.

**Admin.** *Shop access* shows in-use / held / free counts per pool and the
pending applications separately, the limits and validity, paid access settings,
the latest seats with source, expiry and state, and explicit release, renew,
refund and review actions. Every change is audited with the identity digest,
never an address or code. All customer-facing texts are in *Portal texts*.

**Tests.** `tests/access-control/integration/seats.php` runs on SQLite and
MariaDB (defaults, backfill, lowered limits, full-pool refusals, reissue,
expiry and release, a last-seat race on two connections, the payment cases
above with Paymenter's `addPayment`); `browser.cjs` covers the buy entry on
mobile and the admin counts on desktop. Live gateways still need a sandbox
run before paid access is exposed.
