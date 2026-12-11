# Paywarr 3.0.0-beta.1 — draft release notes

Not yet published; do not treat as proof that any pending gate passed.

## Candidate changes
- Organization migration and isolated development/beta channels.
- Native Silo live playback and Tracearr integration, with mixed-source duplicate suppression under the tested configurations.
- Improved dashboard resource authorization and stats identity/bounds.
- Refund-event service deduplication (within a single event); malformed backup settings validation and secret preservation.
- Theme migration preservation and responsive/customer QA in progress.
- CI resilience and browser diagnostics; both Paymenter 1.5.9 and 1.6.1 passed the earlier compatibility matrix, but final candidate must be verified separately.

## Known limitations and gates
- Production external payment disputes/refunds are not automatically reconciled; manual handling remains required.
- Multi-Silo server identity, real API sandbox validation, UX fixes and final CI evidence: only confirmed results belong in final release notes.
- MariaDB upgrade/rollback and public registry digest verification pending.
- AMD64 only; ARM64 not yet validated. No production installation or shared database/appdata recommended.
- Current Dockerfile pins Paymenter 1.5.9; do not advertise a new default until it is independently validated.
- See beta-install.md for isolated installation and backup/rollback. Fill in the exact tested commit, digest and supported matrix before publishing.
