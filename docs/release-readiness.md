# Release readiness and supported scope

Target prerelease: 1.0.0-beta.1 (not yet released). Official public stable starts at 1.0.0. Previous development images use 2.28.0-dev.<revision>; after the reset, new Dev images use 1.0.0-dev.<revision>. Legacy stable remains on the old registry until a separately verified manual migration.

## Verified development baseline

The 2026-12-12 candidate at 927545a09ed274a50ec614eb572fc3bd2fef7bf4 passed [tests](https://github.com/paywarr/Paywarr/actions/runs/48968697231), [Docker candidate gates](https://github.com/paywarr/Paywarr/actions/runs/48968697135) and [public Dev publication](https://github.com/paywarr/Paywarr/actions/runs/48968697116). 735 scenario checks passed, alongside browser, PHPStan, database integration, fresh install, login, populated upgrade/rollback and critical fixable vulnerability gates. AMD64 was verified. The published immutable Dev tag is 2.28.0-dev.927545a09ed2. Later revisions must pass their own gates.

## Scope and known limitations

| Area | Scope |
|---|---|
| Paymenter | 1.5.9 pinned; 1.6.1 smoke/auth reproduction passed earlier but is not approved as a stable upgrade. |
| Database | SQLite or MariaDB; matching pre-update database, key and uploads are required for rollback. |
| Media servers | Plex, Jellyfin, Emby and Silo have scenario coverage. Live provisioning, identity, suspension, recovery and revocation need authorized sandbox validation. |
| Plex replacement | Review library mapping and affected subscriptions manually; ambiguous grants and existing accepted shares require individual review. |
| Silo | Native live data and Tracearr Silo ingestion are supported paths; account-specific quota and stream-limit behavior depends on upstream capabilities and configuration. |
| Billing | Local subscription/refund scenarios tested; external payment gateway refunds and disputes require sandbox verification and manual handling until supported. |
| Recovery | New offline checkpoint helper has contract tests; real stopped-container restore must be validated. |

The default-branch legacy Paymenter schedule must be replaced with the reviewed daily compatibility policy before relying on automatic protection. Automatic candidate PR creation requires repository-scoped credentials; never publish them.

See [public version reset](public-version-reset.md) for registry isolation, archived history and the required order of release cleanup.

## Before the first public beta

- Verify an isolated Unraid Dev installation and the provider/billing/recovery workflows above.
- Publish accurate release notes, supported matrix and limitations; prepare matching prerelease metadata and tag.
- Verify the exact beta candidate, public image digest and registry pull, without changing stable/latest or existing appdata.
- Obtain explicit release approval.
- For Unraid Community Applications, validate the public template repository and complete the submission portal review. No catalog approval is implied by a green GitHub build.

Report issues with version, platform, database type and redacted logs. Do not use production customer accounts or payment credentials in a beta test.
