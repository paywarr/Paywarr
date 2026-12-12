# Paymenter compatibility protection

The Dockerfile pins the current Paymenter base. A newer upstream release is a **test candidate**, not an approved upgrade.

## Daily discovery

The Paymenter check workflow is scheduled daily at 06:17 UTC after it reaches the default branch. Scheduled and manual runs check the exact develop revision, look for stable upstream tags, and never select a prerelease or downgrade. A new candidate is built locally on a disposable runner. The workflow tests fresh installation, browser and authentication flows, extension scenarios, PHPStan against the proposed base, Seasons (SQLite and MariaDB), Stats, upgrade and backup restoration from the pinned base on both databases, and critical fixable vulnerabilities. CI on a PR changing the pinned base repeats the candidate-specific gates.

A passing or failing discovery run creates or updates a GitHub compatibility review issue with its source revision, version and run link. It has no package-write permission, does not update paymenter-compat.json, does not change the Dockerfile and cannot approve stable. Failed, skipped and cancelled checks are not approval.

## Promotion

1. Review the exact candidate evidence. For failure, investigate on a separate compatibility branch and repeat all gates. Never change the published image just to make discovery green.
2. Open a separate develop PR changing the pinned base; review and merge only after its current tests pass. The ordinary develop publisher builds the tested commit. Test Dev on a disposable or backed-up installation.
3. Promote to Beta only through the explicit release process after Dev validation.
4. Approve a Stable release separately. The legacy stable builder reads paymenter-compat.json on main, so adding an upstream version to its tested list is a separate release decision, not a discovery result.

The new workflow must reach the default branch before the daily schedule replaces the legacy weekly check. Until then the existing main workflow remains in force. Do not mark the new schedule as active prematurely.

## Recovery

Record the current image digest and take a verified database and volume backup before an upgrade. If a missed regression appears, stop rollout; restore the old image **and** pre-upgrade data if schema migrations require it. Never assume a downgrade is safe without restoring data. Test restoration on SQLite and MariaDB.

## Remaining work

Automatic candidate PR creation (requires trusted workflow credentials and CI-trigger verification), a machine-readable compatibility history and Admin Updates UI, immutable upstream image identity/promotion across channels, stable release policy migration and live external integration/payment sandbox verification. The existing test suite reduces risk but cannot guarantee every external integration works.
