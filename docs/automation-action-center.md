# Automation Engine and Action Center (phase 3/4 design draft)

Status: proposed, not implemented. Depends on durable Service Engine operations and verified provider outcomes.

## Automation Engine

Reuse native Paymenter events and the existing scheduled jobs, notifications, loyalty, campaigns and Seasons features. Introduce a versioned allowlisted registry of trigger, condition and action types; no arbitrary shell, code or URL execution. Draft/publish versioning, enable/disable, dry-run, bounded run count, event deduplication and explicit scoped permissions. Secrets remain in the owning integration, not in rules.

Initial triggers: verified invoice paid, service intent changed, confirmed access operation, operation needs review, provider health degraded/recovered. Conditions: current commercial eligibility, selected product, provider capabilities and ownership, time window. Actions: request an authorized Service Engine operation, send one notification, create/update incident, schedule reminder. Every action must re-check the relevant current state and may not bypass billing/access policy. Separate event acceptance from execution; durable runs and retries must survive restart. Loop limits, retry budget and redacted run history are required before a visual editor.

Example: paid invoice -> validate eligibility -> request activation -> await confirmed access operation -> send one welcome notification (invitation-issued and access-confirmed are distinct events). Unknown provider result -> Action Center incident, no automatic duplicate write. Existing production jobs are not replaced in this phase.

## Action Center

A read-only aggregation prototype should first consume existing retry/health summaries, capacity/at-risk, provider status and Stats signals. A durable incident model later uses source, source key, affected object, severity, state, first/last observed, occurrence count, assignment and redacted resolution record. Deduplicate repeated incidents while retaining recurrence. Do not infer access revocation or abuse from a failed read or uncertain playback signal. Scope staff permissions; customer-facing messages show only their own sanitized state. Acknowledgement is not resolution. Staff retry/resolve requires source-specific authorization and evidence through the owning service.

## Delivery order and tests

1. Read-only event and incident projections; no duplicate notification or write.
2. Durable event/outbox and workflow runs after phase 1 persistence is reviewed.
3. Allowlisted actions; simulate duplicate/out-of-order inputs, disabled rules, concurrent workers, restart, permission failures, secret redaction, bounded retries and loop suppression.
4. Action Center UI with filters, ownership, assignment and auditable resolution; accessibility/mobile and localization checks.
5. Visual automation editor only after engine safety and versioning gates pass.

These phases may be designed in parallel but cannot be enabled before the service/provider contracts are established.
