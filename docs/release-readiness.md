# Release readiness and supported scope

Target: direct public stable 1.0.0, approved by the owner on 2026-12-17. No public beta is required for this initial release. Publication remains pending exact-candidate automated verification. The owner reports completing practical testing; individual manual test evidence was not supplied to this review. Previous development images use 2.28.0-dev.<revision>; after the reset, new Dev images use 1.0.0-dev.<revision>. Legacy stable remains on the old registry until a separately verified manual migration.

## Checklist for every release

Before a stable, beta or release candidate promotion, complete the
[release readiness section of the PR template](../.github/PULL_REQUEST_TEMPLATE.md).
Use the same checklist for API-created release PRs and work performed by
development agents. Automatic Dev images keep their existing CI gates and
do not need a separate release promotion review.

1. Compare the exact candidate with the previous applicable published
   release. Select the semantic version, check extension version metadata,
   channel policy and the approved Paymenter baseline.
2. Review and update README, feature lists, supported providers, screenshots,
   links, installation instructions and release-channel status. Describe only
   verified capabilities; do not present abandoned experiments as shipped
   functionality or an unapproved release as available.
3. Prepare the exact version section in CHANGELOG.md with user-visible
   changes, security fixes, upgrade instructions and known limitations.
   Review the generated GitHub notes against it; remove internal planning
   details and automated commit noise that do not belong in public notes.
4. Review affected API/extension documentation, gateway configuration,
   environment variables, official plugins and themes, Docker/Compose and
   Unraid templates, including separate official repositories where relevant.
   Review backup, migration and rollback instructions and the support matrix.
   Record why unchanged items are not applicable.
5. Verify the relevant payment and subscription lifecycle in an isolated
   sandbox: checkout, confirmed payment and invoice credit, duplicate or
   delayed events, retries, renewal, suspension, cancellation and applicable
   refund/dispute handling. Check media access and provider identity. For
   cryptocurrency changes, independently validate network, wallet and receipt
   evidence; do not claim live settlement is verified by fixture tests.
   Never use production customer funds or credentials for release testing.
6. Confirm all existing exact-candidate CI, compatibility, security,
   fresh-install, populated upgrade and rollback gates. Record real-provider
   and manual/browser checks and remaining limitations. Obtain explicit owner
   release approval before tagging.

After publication, verify the immutable image tag and digest, anonymous
pull, supported architectures, correct channel aliases and public release
notes. Ensure the notes match the reviewed changelog even when the release
was created by a workflow token. Update the external Unraid listing if
needed, keep legacy recovery artifacts, and communicate only verified
availability. Never move a published tag to repair documentation.

This is a required maintainer review, not automated README generation or a
new CI enforcement gate. Existing publication, Paymenter approval and
payment safety gates are unchanged.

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

## Before the first public stable release

- Verify an isolated Unraid Dev installation and the provider/billing/recovery workflows above.
- Publish accurate release notes, supported matrix and limitations; prepare matching stable metadata and tag.
- Verify the exact stable candidate, public image digest and registry pull through the existing gated workflow; only promote new-registry stable/latest after verification. Preserve legacy appdata and images.
- Owner approved direct stable publication on 2026-12-17. This does not bypass the automated gates or approve live Monero settlement.
- For Unraid Community Applications, validate the public template repository and complete the submission portal review. No catalog approval is implied by a green GitHub build.

Report issues with version, platform, database type and redacted logs. Do not use production customer accounts or payment credentials in a beta test.
