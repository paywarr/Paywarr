# Changelog

The official public version series starts at 1.0.0. Earlier internal development releases are preserved in [the archived changelog](docs/legacy-changelog.md). The version reset does not downgrade the database or functionality.

## Unreleased

No changes beyond the first stable candidate are recorded here yet.

## 1.0.0

First official public stable release, pending successful release workflow and registry verification. The owner has approved direct stable publication without a public beta. Experimental payment functionality remains opt-in and is not approved for production funds.

### Highlights

- Improved admin and customer navigation, mobile layouts, translations, and server/extension overviews.
- Plex Migration Engine: retain the logical server, detect a changed physical Plex identity when prior inventory is known, preview and confirm product library mappings and eligible customer recovery in one operation. Ambiguous mappings, extra seats and existing accepted shares remain for manual review.
- Native Silo live playback alongside Tracearr historical data, improved provider identity and scoped Stats caching, bounded provider requests and resilient synchronization. Conservative playback-chain normalization and exclusion of independently matched, expired zero-playback sessions improve history statistics.
- Christmas calendar V2 (Paywarr Seasons): 80 starter rewards, adjustable rarity odds, distinct rewards, shuffle rules, locked doors, per-year drafts and explicit publishing, winners overview and filters. Greeting-only rewards are opt-in. Existing published doors and claims are preserved. The customer calendar has a festive winter design, responsive layout, reveal effects and reduced-motion support.
- Experimental MoneroPay (XMR) gateway, disabled by default: native Stagenet checkout for isolated test installations, configurable read-only wallet and daemon verification, exact amounts, QR and confirmation progress, status refresh, and staff diagnostics/wallet overview. Mainnet is not approved for production use; ambiguous receipts require review. Existing historical payment reconciliation is preserved.
- Safer subscription lifecycle: stale/cancelled access jobs, refund ordering and ownership, failed provider writes, request accounting and retry safeguards.
- Separate Dev/Beta publication gates, fresh installation, authentication, populated SQLite/MariaDB upgrade and rollback tests, and critical fixable vulnerability checks.
- Paymenter compatibility discovery and immutable candidate references; daily discovery and automated proposal require deployment and configuration on the default branch.

### Installation and limitations

- AMD64 Docker release; Paymenter 1.5.9 baseline. Do not interpret newer upstream smoke tests as stable approval.
- Stable image (once publication is verified): `ghcr.io/paywarr/paywarr:1.0.0`, `:stable` and `:latest`. Existing legacy users must follow the manual registry migration and backup instructions.
- Live media provider and payment sandbox checks and real host backup/recovery are required release gates. External refunds/disputes, ambiguous Plex migrations and provider-specific Silo quotas/limits have documented constraints.
- Real Monero Stagenet receipt/settlement acceptance is required separately; fixture and CI results do not prove live settlement. Do not enable mainnet or use real funds to test.
- Back up the database, APP_KEY, uploads and previous image. Restore matching pre-upgrade data before downgrading. Existing calendar plans and opened doors must be preserved.
- Report issues on GitHub with redacted logs. Use only content you may legally share and follow provider terms.

See [README](README.md), [release readiness](docs/release-readiness.md) and [version reset and recovery](docs/public-version-reset.md). Publication requires successful exact-commit build/pull verification.
