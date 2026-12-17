# Paywarr–Clubarr integration API (phase 2 design draft)

Status: proposed contract, no routes, credentials, webhooks or external calls implemented. Requires joint review against the Clubarr Access Engine and Paywarr Service Engine journal.

## Boundaries

Paywarr remains the billing and commercial lifecycle authority (catalog, checkout, invoices, verified payments, refunds and subscriptions). Clubarr owns access and membership for services explicitly mapped to Clubarr. Existing direct provider adapters remain supported, and neither product requires the other. Exactly one provider owns a mapped grant. No cross-database reads or shared secrets in source.

## Proposed versioned resources

| Method/resource (proposed) | Direction | Purpose |
| --- | --- | --- |
| GET /api/v1/capabilities | Paywarr to Clubarr | Read provider version and supported operations |
| GET /api/v1/access-targets | Paywarr to Clubarr | Discover permitted servers/groups with opaque identifiers |
| POST /api/v1/access-plans/preview | Paywarr to Clubarr | Validate mapping and return a dry-run plan, never mutate |
| POST /api/v1/access-operations | Paywarr to Clubarr | Submit an authorized idempotent desired-state operation |
| GET /api/v1/access-operations/{operation_id} | Paywarr to Clubarr | Poll confirmed or ambiguous outcome |
| POST /api/v1/provider-events | Clubarr to Paywarr | Notify provider state change; not a payment confirmation |

Endpoint paths are proposals, not currently available. Read-only discovery and preview first; no live writes before both sides pass contract and recovery tests.

## Contract rules

- TLS; scoped, revocable per-installation credentials (discovery, preview, operation submit, read, event). Enforce scope and object ownership server-side. Do not expose keys in query strings or logs. No secrets in mapping/export/diagnostic data.
- Use opaque installation, service, entitlement and operation references; no automatic matching by email or username. Bind mapping explicitly to the verified provider identity. Refuse ambiguous ownership, shared grants and stale desired-state generations until verified.
- Each submit carries a stable idempotency key and a desired-state generation; same key/same canonical body returns same recorded operation, same key/different body is a conflict. Persist acceptance before responding. An accepted operation is not confirmed external access.
- Responses distinguish accepted/pending, confirmed, retryable no-effect, permanent no-effect, ambiguous/manual review, superseded. A timeout is unknown; poll/reconcile rather than blindly submitting a new key. Conflicting writes cannot overtake unresolved operations.
- Provider events carry immutable event ID, source installation, schema version, timestamp and opaque operation reference. Authenticate signatures over exact raw bytes plus versioned timestamp metadata; bounded replay window, constant-time verification, durable event deduplication and key rotation. Reject malformed, oversized, stale or unauthorized payloads. Out-of-order delivery must not regress observed state.
- Read-only capability and preview calls do not issue invitations, change membership, charge funds or revoke access. No arbitrary URL/action execution. Explicit opt-in per mapping and provider.
- Keep payment completion separate from access confirmation. No payment API callback can mark an invoice paid merely from a Clubarr membership event.

## Joint acceptance matrix

Scope/object isolation, replay and duplicate delivery, conflicting body, old generation, two subscriptions/shared entitlement, timeout after remote success, provider restart, credential revocation/rotation, partial operations, mismatched mapping, no dual provisioning, independent deployments and rollback with unresolved operations. Exercise SQLite and MariaDB on Paywarr and the actual Clubarr database. Document exact API version and supported capabilities; do not publish an integration until verified against both repositories.
