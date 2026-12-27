# Release history and registry migration

The numbering reset is discontinued. The published v1.0.0 remains an immutable historical release; v2.29.0 continues the existing v2.28.0 series. All releases, Git tags, branches and Docker images are retained. Do not run any legacy release cleanup script.

| Purpose | Reference |
|---|---|
| Legacy rollback baseline | ghcr.io/lolles1911/paywarr:v2.28.0 |
| Historical published reset | ghcr.io/paywarr/paywarr:1.0.0 |
| Official stable | ghcr.io/paywarr/paywarr:stable and :latest |
| Previous immutable stable | ghcr.io/paywarr/paywarr:2.29.0 |
| Next immutable stable | ghcr.io/paywarr/paywarr:2.30.0 (after verified publication) |
| Development | ghcr.io/paywarr/paywarr:dev |

Stable publication requires a matching explicit tag at the current main tip, full tests, approved Paymenter base, AMD64 build, fresh installation and authentication, SQLite/MariaDB upgrade and recovery from both the legacy baseline and current official stable, critical vulnerability checks, immutable version tag and verified matching public aliases. Existing aliases may only advance; no writes to the legacy registry. The original first-publication rule remains a historical safeguard; it is not needed to advance the existing registry from 1.0.0 to 2.29.0.

## Existing installations

Back up the matching database, APP_KEY, uploads, mounted themes and current image. If using the old registry, manually change the repository to ghcr.io/paywarr/paywarr:stable after the release is verified. Keep all existing persistent paths and settings. Do not downgrade against upgraded data; restore a matching backup when rolling back.

The original legacy source remains on archive/legacy-v2.28.0. See [historical changelog](legacy-changelog.md) and [release readiness](release-readiness.md). The separate Unraid catalog template can be updated after release verification; Community Applications approval is separate.
