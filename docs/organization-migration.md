# Organization migration

The source repository moved to paywarr/Paywarr. Existing installs still use ghcr.io/lolles1911/paywarr:latest; do not change that image or persistent paths during the migration. The intended new package is ghcr.io/paywarr/paywarr, not yet verified.

## Release gates

- Establish package access and anonymous pulls for the new namespace; verify whether the old namespace can still be published by its owner. Do not silently drop old users.
- Build the exact tested commit; run scenarios, PHPStan, browser, SQLite/MariaDB and upgrade/restore tests, vulnerability scan. Start with amd64; verify base-image ARM64 availability before enabling it.
- Publish dev separately; beta only from an approved RC; stable/latest only from an approved release. Verify image labels, digests and anonymous pulls. Do not overwrite production tags with a development build.
- Preserve APP_KEY, database, appdata and uploads. Back up before a migration; verify rollback in an isolated installation.
- Keep existing internal Wizarr identifiers and historical Stats fallback until an explicit compatibility migration exists.

Current stable baseline: v2.28.0. Paymenter v1.6.1 remains unverified (#33).
