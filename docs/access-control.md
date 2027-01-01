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

1. Rehearse on an isolated copy with a working admin account, a full database backup and test mail delivery. Confirm native registration policy, mail verification and any required Discord connection. If registration is disabled, use an existing verified account or native administrator provisioning. A shop invitation cannot bypass registration rules. New guests enter their invited email and code on /shop-access to unlock native registration for up to 30 minutes. The invitation must still be valid at account creation. A different address is refused, also through Discord or a stale Livewire request. New customers redeem the invitation automatically when verifying the registered address. Existing accounts redeem the code once after signing in and verifying their email. Staff with user-create permission, authorized admin API keys and trusted console provisioning are unaffected.
2. Before restricting access, use **Keep an existing customer**. Preview the Paymenter user ID, verify the displayed address, then confirm **Keep shop access** individually. The server checks the current verified address again. Existing records, including revoked access, require separate review. Customers with active services receive no automatic exemption.
3. In the staging UI select the mode and type its exact value (`application` or `invite`). Saving applies the new mode immediately there. Check a fresh guest session, an existing session, a newly issued code and a revoked account. Confirm that invoices, services and support still work. Check that closing applications leaves direct invitations usable.
4. To reopen the shop deliberately, select Public, type `public` and save. This preserves application records and **allows normal public purchases**. If the shop must stay private, keep it in maintenance during a rollback. Restore the full matching database and application version together. Verify the protected mode, bindings and revocations before accepting traffic. A version without the guard cannot enforce a private shop. Never remove individual protected properties as a recovery method.

The Tests workflow runs `tests/access-control/integration/run.sh` with `DB=sqlite` and `DB=mariadb`. It mounts the candidate extension in disposable Paymenter containers, exercises real HTTP routes, native sessions, stale decisions, protected settings, invitation redemption, a captured mail transport, revocation and public rollback. The SQLite job additionally runs Playwright with `PORTAL_BROWSER=1`. Chromium checks the desktop review page, mobile application and invitation forms, native login, closing applications, direct invitations, redemption and revocation. Screenshots are saved in the `shop-access-preview` workflow artifact with disposable identities and empty code fields.

**Several at once:** tick applications under **Applications & invitations**, or use **Select all on this page**, then **Approve and invite** or **Decline**. Each goes through the same steps as one by hand: its own version check, place, audit event and mail. The run stops when no places are free, a mail cannot be sent, 30 were sent within a minute or 20 seconds have passed; whoever was not reached stays ticked.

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
- On SQLite a revocation waits while a checkout writes ([how](sqlite.md)). Only after a
  minute it fails with "database is locked" and must be retried (no data is changed).


## Portal personalization and pending applications

In **Admin → Shop access → Portal texts and appearance**, administrators with the full shop configuration permission can edit the portal title, descriptions, labels, buttons, status messages and submission notices for application and invite-only modes. The preview uses the active theme; no independent palette or HTML is accepted. Restore defaults loads a draft that must be saved. Texts are versioned separately from admission settings and changing them does not invalidate existing application forms or codes. Native Paymenter account forms, CAPTCHA, validation and mail templates remain managed by Paymenter.

The navigation badge and Applications and invitations count show only pending applications, not issued codes or approved, declined or revoked records. Counts require the same review permission as the application list, and update on page rendering. Existing admission enforcement is unchanged.

## Capacity pools and paid access (issue #151)

Off by default. Both pools start unlimited and paid access starts `off`, so an
upgraded shop behaves exactly as before until staff change a setting.

**Storage.** Additive migrations (`extensions/Servers/Paywarr/migrations`, run
by the image entrypoint and `install.sh`) add `paywarr_admission_pools` (limit,
validity, optimistic version) and `paywarr_admission_seats` (with a version per
seat, `resolved_at` for closed payment attempts and `manual_at` for staff-entered
money). The admission record and account binding stay the only authority for
*who* is admitted; a seat counts capacity and carries the grant's terms. One
live seat per identity and one invoice per attempt are unique in the database.

**Ordinary pool** (invitations, approvals, retained and restored customers):

- Who has not used an invitation gets one mail in its last two days (not within a
  day of the invitation). The code is not in it: only a digest of it is kept.
- Approval or a direct invitation reserves a seat until the code expires; a
  re-sent code keeps it; revoking the invitation releases it. Redemption turns
  exactly that reservation into the grant: a code whose place was released never
  takes a new place.
- A full pool hides the application form and refuses new applications, approvals
  and invitations; pending applications stay in review and are not seats.
- Existing customers: every approved account receives a `grandfathered` seat
  before the first limit is stored (under the pool's lock), even above it.
  Lowering a limit never revokes anyone.

**Premium pool and paid access.** The buy entry appears only in a private mode,
with sales on and a free premium place; when full only that entry disappears.
An open attempt can always be resumed.

1. The buy page shows the offer: fee with Paymenter's own tax rules
   (`tax_enabled`, `tax_type`, the customer's rate — exactly as a product price,
   so portal, invoice, PDF and receipt agree), currency, terms, validity and the
   accepted gateways. The offer is kept in the server-side session, bound to the
   account and valid for 30 minutes; the form carries only its nonce.
2. Under the customer lock, the settings lock and the premium pool lock the
   offer is compared with a fresh one; any change (amount, currency, tax, terms,
   validity, gateways, settings revision, sales turned off) refuses with "offer
   changed". Then one place is held and one invoice created (one line without a
   service, upgrade or credit reference). A retry returns the same attempt.
3. Paymenter's invoice page lists only the offer's gateways and saved methods,
   and its pay call is refused server-side for any other gateway, account credit,
   or an attempt that is closed or past its deadline. Ordinary invoices are not
   touched.
4. One state machine (`AdmissionPayments::settle`) runs after commit on payment
   events, from the scheduler (every five minutes, in chunks, one failing attempt
   does not stop the rest) and from staff actions; lock order is customer, pool,
   invoice, seat, admission. A held attempt counts as occupied until this state
   machine releases it, so the free count shown is what can be allocated.
5. A grant needs the invoice paid and its succeeded transactions — from accepted
   gateways, with a provider reference, no credit, none entered by staff — to
   equal the snapshot exactly, before the settlement deadline. Late money, money
   after a decline or revocation, partial money after the hold, a mark-paid
   without money, another gateway or an edited invoice go to **payment review**,
   once. A pending payment keeps the hold, never beyond the settlement window.
6. Money is used once. A grant that expires, is released, revoked or refunded is
   terminal; a review closed as refunded is terminal. Neither is reviewed or
   granted again; access again needs a new fee. If the money of an active grant
   changes (extra, edited or staff-entered transactions), access pauses for review;
   staff may accept it as it is (kept until the money changes again). A refund or
   chargeback the gateway reports ends the paid grant. A deleted native invoice
   closes its attempt.

Ending access (expiry, release, refund, revocation) never cancels services or
touches invoices and support. Turning sales off keeps grants and open attempts.

## One-time Access and Product Access together

*Shop Access → Premium Access* has one choice: **Disabled** (default), **One-time
Access**, **Product Access** (V2, below) or **Both**. Underneath, these are two
independent switches, so changing one never changes the other's settings.

| | One-time Access | Product Access |
|---|---|---|
| Customer buys | a fee, no product | a Paymenter product |
| Settings | `shop_admission:onetime` (fee, currency, terms) | `shop_admission:sales` |
| Places | pool `onetime`: own limit and validity | pool `premium`: shared or per service |
| Access lasts | the validity, or until revoked | as long as the service |
| Invoice line | no reference: nothing is provisioned | the service of the checkout |

- **Shared:** accepted gateways, hold and settlement times, portal texts, the admin
  page, and the payment state machine (`AdmissionPayments::settle`).
- **The offer.** `OneTimeAccess::offer` computes the amount with Paymenter's tax rules.
  The confirmation link is signed for 30 minutes and carries a digest of the account,
  amount, currency, terms, validity, gateways and settings revisions. `start` computes
  it again under the locks; any difference must be confirmed again.
- **One place per customer.** Both ways lock the customer first. An open payment or a
  place of one model blocks buying the other. A customer with one-time access shops
  like any admitted customer and uses no premium place.
- **Upgrade.** `2026_12_19_000001_add_paywarr_onetime_pool` only adds the pool row.
  Product settings, limits, places and grants stay. Earlier one-time places stay in the
  premium pool with their terms. A fee saved by the first version appears as a draft and
  stays off until staff choose One-time Access.
- **Known limit.** As for products, a refund made outside a gateway that reports it is
  recorded by staff under *Members & places*.

Sections above that describe selling a fee from the premium pool are the first
version; the payment rules (steps 3–6) still apply to both models.

## Premium Access V2: services and products

Premium Access V2 sells access with Paymenter's own catalogue. Staff
offer ordinary Paymenter products. Customers who are not admitted buy one of
them through native checkout and the cart. Paid access stays
**off** by default. Applications, invitations and admitted customers are not
affected.

**Reuse.** There is no parallel product system. Paymenter supplies the products,
plans, prices, billing periods, tax, coupons, gateways, invoices and
provisioning. A *service* is the Paymenter server of an offered product, named
as in Paymenter: Plex, Emby, Jellyfin, Silo or any other server extension. No
service is hardcoded.

**Settings** (*Shop Access → Premium Access*):

- on or off;
- the offered products, grouped by service;
- capacity: one shared limit (the premium pool) or a limit per service, where
  empty means unlimited;
- whether a customer may buy more than one service;
- the gateways allowed for the first invoice;
- the hold and settlement windows;
- the terms.

V1 settings (a fee) read as off and keep their revision and gateways.

**The way in.**

1. The access page lists each service with its products, plans, prices and free
   places. The customer accepts the terms and chooses a product.
2. The signed selection URL binds product, service and terms for 30 minutes.
   Guests choose **Create account** or **Sign in**. Only Paymenter's registration
   form asks for an email. Its 30-minute purchase grant requires the same
   available selection on submit. Invitation registration still checks the
   invited address and code.
3. Paymenter's login event moves the guest choice to the account. After login
   or successful email verification (including on another device), Paywarr
   checks availability and terms again and opens native product checkout.
   The original browser retains its own pending choice while the mail link
   can be opened in another session. The purchase and resend pages check
   verification on return and every eight seconds while visible for up to
   30 minutes. Refreshing the purchase page also works without JavaScript.
   The status check never opens checkout. Only a normal page visit can resume
   the same account and selection, subject to eligibility and capacity.
   Paymenter skips configuration for a single plan without options.
   While the choice holds, only that product's page and the cart open for a
   customer who is not admitted.
4. In Paymenter's checkout transaction:
   - `Service::creating` claims the purchase, and refuses a changed choice or
     terms, a free plan, or a customer who is not eligible;
   - `Service::created` reserves a place under the pool lock: the shared limit,
     or the per-service count of reserved and active places;
   - `InvoiceItem::created` binds the place to the invoice line and its amount.

   A full service refuses and rolls back the whole checkout.
5. The gateway rules of V1 apply to that first invoice.
6. The same state machine grants after commit. It needs the invoice paid, by an
   accepted gateway, to exactly the line's price × quantity.
7. Paymenter provisions the service natively. The place then has no expiry: it
   lasts as long as the service.

**Release.** A place is released when its service is cancelled or deleted
(`service-ended`), when the customer is revoked (all places), or when staff
release it. An abandoned unpaid hold cancels its invoice and its pending
service. Renewals are ordinary Paymenter invoices.

**Several services.** Places are unique per identity *and* scope
(`service:<server id>`, or empty for ordinary and V1 places). With *multiple* on,
a customer admitted only through bought places may buy another service. Buying
more of a service already held is an ordinary purchase without a new place.

**Migration.** `2026_12_18_000001_add_paywarr_admission_seat_scope` adds `scope`
and `service_id` and widens the live uniqueness to `(live_identity, scope)`.
Existing places get scope `''`. Open V1 fee attempts still settle with their own
terms and validity.

**Known limits.**

- A line priced at zero (a free plan or a full coupon) cannot buy a place: the
  checkout is refused.
- Paymenter 1.5.9 can dispatch `CreateJob` from `RenewServiceService` for a
  pending service when the invoice becomes paid. Paywarr settles after commit.
  Review blocks shop admission but cannot recall that job. Check external
  provisioning before resolving a review and suspend or cancel the service
  separately if refunding. A refund decision alone does not undo provisioning.
- A suspended service keeps its place until it is cancelled.

**Admin.** One *Shop access* page with an always visible summary (mode, pending
applications, ordinary and premium places in use / held / free with open, full,
unlimited or off — the same numbers the gate uses) and five tabs:
*Applications & invitations* (status filter, pending first, search, direct
invitation), *Members & places* (all places with search, pool and status filters
and paging; customer and place detail; release of one exact place, renew,
restore, revoke, payment review and refunds — all with optimistic versions),
*Access settings* (mode, applications, ordinary limit and validity),
*Premium Access* (services and products, places, payment, terms and the places per
service) and *Portal texts*. The open tab
is kept in the URL; unsaved drafts survive switching tabs.

**Email verification.** Buying needs a verified address; nothing is
approved or charged before it. Paymenter's *Verify Email* link works behind a
TLS-terminating reverse proxy without Trusted Proxies (see
`Security/VerificationLink.php`: Laravel's `signed` middleware compared the
signature with `http://…` and refused every mailed link with 403, while
Paymenter's own check against `APP_URL` passed). Opened in another browser,
the link asks the customer to log in and then verifies; opened while signed in
as another account, or when changed or expired, it shows what to do instead of
a bare 403. Tests: `http.php` (https `APP_URL`, plain http through the proxy,
the link read from Paymenter's email log) and the browser journey.

**Downgrade.** Not supported once paid access was used. Rolling back V2's scope
migration needs at most one live place per customer, so release extra service
places first. Without the seat tables
every approved account is admitted again, including expired or refunded paid
ones. Revoke those first, or keep the release with these migrations.

**Tests.** `tests/access-control/integration/seats.php` and `payments.php` run on
SQLite and MariaDB; `browser.cjs` covers the portal on mobile and every admin
tab on desktop and at 390px (screenshots in the `shop-access-preview` artifact).
The cross-browser test checks the database before and after verification,
then follows the original browser to Paymenter's PayPal IPN sandbox redirect.
Playwright intercepts that request. Provider processing and callbacks still
need a sandbox run before paid access is exposed.
