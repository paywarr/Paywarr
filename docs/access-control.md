# Access Control — application and invitation-only storefront

Status: phase 1 admission policy implemented and locally tested, not wired to runtime. No settings switch, routes, migrations, registration changes or customer access changes yet. Public behavior remains unchanged.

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

No dedicated application/approval workflow identified in the inspected paths. Audit remaining upstream code, extensions and settings before adding storage.

## Product behavior

- Public (default/off): preserve native storefront and current Discord requirements exactly.
- Application only: public landing page with apply, login, and private application status. Admin reviews applications and may request information, approve or decline.
- Invite only: no open applications; a trusted administrator can issue an invitation. Unredeemed invitations do not permit shopping.
- Approved applicants use the existing Paymenter account and authentication flows. Prefer native email verification and password broker rather than a parallel registration implementation. Verify terms and required custom fields before access. If native registration cannot safely consume an invitation, provision only an explicitly approved account with random credentials and verified mailbox onboarding using native mechanisms. Never create an account or grant access merely because a submitted address matches.
- Existing customers: explicit grandfathering at activation, with preview and reversible admin control. No dynamic bypass merely because an account has a service. Revoked users cannot purchase new products, but may manage existing obligations, pay invoices, cancel services and get support. Staff retain authorized admin access.
- Theme-independent access checks. Public landing must not expose restricted products through native home, Paywarr catalog, direct links, alternate theme, product feeds or stale Livewire state. Hiding navigation is not authorization. Public login, recovery, email verification, legal pages and payment callbacks remain reachable as appropriate.
- The new policy is an additional requirement, not a replacement for existing Discord membership checks, product requirements, permissions, capacity, trial eligibility or native checkout rules.

## Delivery slices

1. **Admission policy** — pure policy and 34 regression scenarios. Public/off and explicit grandfathering preserve compatibility; unredeemed, pending, denied, revoked, unknown or invalid closed-mode state cannot enter the shop. Staff bypass only when authenticated. New approved users require verified email. Unknown mode fails closed. Null mode means explicitly unset, not an unsuccessful settings read; runtime must distinguish configuration failure. This policy alone cannot authorize an actual purchase.
2. **Durable applications and invitation workflow** — confirm Paymenter native extension storage/migration mechanism; record minimal application data and configurable question snapshots, versioned decisions with authorized reviewer, timestamps and audit. Use transactional decisions, unique pending request per normalized identity, bounded submission rates/CAPTCHA, expiring single-use invitation bound to verified identity and user ID. Generic public responses prevent account enumeration. Use native support/notification facilities where appropriate; do not duplicate helpdesk, authentication or email verification. Define data retention and deletion.
3. **Enforcement** — compose native and Discord checks; server-side authorization on all storefront reads, registration/alternative sign-in, cart writes and final purchase; admin/API permission exceptions only after explicit verification. Review native upgrade paths and product visibility. Never block payment webhooks, scheduled renewals or existing invoice payment as a side effect. Admission must be loaded from trusted storage, not customer-editable properties; bind approval to current verified identity and review email changes.
4. **Admin and public UI** — settings for modes, configurable questions, open/close applications, review, approve/decline/revoke, mail and invitations, theme-aware locked landing and application status. Product visibility is a separate explicit option; buying always requires admission in closed modes. Existing admin permissions and theme components; no duplicate menus.
5. **Verification and rollout** — real Paymenter SQLite/MariaDB tests, concurrent decisions and redemption, old sessions, direct Livewire checkout, standard and Discord/OAuth registration, alternative themes, direct links/catalog, existing obligations, admin operations, webhook processing, restart/rollback, upgrade from stable and browser mobile/desktop. No activation switch until the complete feature passes. No stable publication without separate approval.

## Verification so far

Local PHP 8.4: test script failed before class existed; 34 scenarios passed after implementation, both files syntax-checked and committed blobs matched local source. CI will run the same tests on PHP 8.3. Full repository tests and runtime/browser checks not run locally. No changes to production behavior.
