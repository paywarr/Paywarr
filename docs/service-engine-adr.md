# Service Engine: operation identity and journal design (ADR draft)

Status: proposed, phase 1A implementation only. The pure OperationPolicy is implemented and tested; no runtime wiring, migrations or provider changes in this branch.

## Ownership and identity

Paymenter owns the commercial service and invoices. Legacy per-service grant properties remain authoritative for existing external account ownership. The new journal must record intent and observed outcomes, not replace these properties or treat a paid invoice as proof of provider access. Gift and request top-up operations remain outside the initial access coordinator.

A proposed operation key is a versioned digest of the local Paymenter service ID, operation kind, positive desired-state generation, non-secret canonical provider/connection fingerprint and grant/seat identifier. Generation must be allocated durably under a short transaction. A credential is not a connection fingerprint. A new generation is assigned for a real authorized change, not each duplicate webhook, queue delivery or retry. The key is local identity only; it is not a promise of remote idempotency.

## Persistence proposal (not migrated)

- A service intent table: service ID, desired state, generation, canonical ownership references, timestamps; uniquely indexed by service ID. Do not copy invoice amounts, passwords, links, or customer data.
- An operations table: immutable operation key (unique), service ID, generation, kind, provider connection identity and grant key; state, attempt count, not-before timestamp, lease/fencing token, outcome code, timestamps. Keep enough history for recovery; do not persist provider response bodies or tokens.
- Target-wide coordination must prevent concurrent conflicting operations across kinds/generations and shared entitlements, not merely unique duplicate rows. Determine the canonical target from verified existing grant ownership, not username or email alone. Design and test the cross-service/shared-grant lock scope before implementing writes.
- Reserve work in a short SQLite/MariaDB-safe transaction. Commit before calling any provider. A stale worker may not overwrite newer local state. Fencing a local journal does not fence an external provider.
- If a provider write is in flight or ambiguous, block conflicting writes until reconciled. A newer generation cannot erase older uncertain work. An expired lease alone is not proof of no external effect.
- For a definite no-effect outcome, bounded retry with backoff is allowed after re-reading authorization and generation. Unknown authorization, unverified identity and unknown provider state fail closed. Provider reads may be retried separately from writes.
- Manual-review resolution needs explicit permission, validated evidence, an audit record and re-check of current intent. Do not implement an unrestricted "force retry" button.

## State policy

`pending/retryable_failure` -> dispatch only if authorized and generation matches; older safe work may be superseded. `running` -> wait; if interrupted, enter `manual_review`. A confirmed outcome may record `succeeded`, `retryable_failure` (confirmed no effect), `permanent_failure` (confirmed no effect), or `manual_review` (unknown). Terminal states do not dispatch. Operation success is operation-specific: a generated invitation is not accepted access. The pure decision policy evaluates a single row; a future coordinator MUST also check target-wide conflicts and durable reservations.

## Migration and rollback gates

Legacy path remains default. First implement read-only projection/shadow comparisons that do not call provider writes, followed by opt-in operation journaling with migration and both database tests. Before routing real operations, demonstrate stale snapshot, simultaneous activation, cancellation/renewal, shared grants, extra seats, process crash after provider success, lost Silo claim URL, provider identity change and backup/restore. Review every direct mutation caller (admin, claim, trial, retry, cleanup) before enabling the coordinator. Old and new paths must never both mutate an entitlement. Rollback must preserve journal evidence, unresolved operations and existing ownership; do not silently re-enable legacy writes with uncertain operations outstanding.

## Verification

Run `php tests/service-engine/run.php` and the existing full Tests workflow. Pure contract checks cover keys, generation, authorization, duplicate-running decisions, outcomes and recovery decisions. They do not prove real transaction isolation, lease behavior, adapter ownership, or crash recovery. Those are phase 1B/1C gates.
