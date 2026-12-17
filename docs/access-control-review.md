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
