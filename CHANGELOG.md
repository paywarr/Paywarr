# Changelog

What changed in each version of Paywarr. The official public version series starts at 1.0.0. Earlier development releases are preserved in [the archived changelog](docs/legacy-changelog.md). The version reset does not downgrade the database or functionality.

## 1.0.0-beta.1 (planned prerelease)

**Testing only.** This is the first planned public Paywarr 1.0 beta. Do not install on production or share stable appdata or databases. No stable/latest promotion is implied.

### Highlights

- Paywarr Crypto 0.2.0: isolated staff-only sandbox checkout, eight simulated payment scenarios and test history, with no live ledger or wallet side effects.

- Experimental Paywarr Crypto gateway: optional, disabled by default, self-hosted Bitcart checkout, encrypted token storage, signed notifications, periodic recovery, customer payment history and operator-reviewed native invoice credit. Optional automatic Bitcoin on-chain credit requires an independently configured watch-only Bitcoin Core node and at least six confirmations; real-provider and node verification remain release gates.

- Improved admin and customer navigation, mobile layouts, translations, and server/extension overviews.
- Plex Migration Engine: retain the logical server, detect a changed physical Plex identity when prior inventory is known, preview and confirm product library mappings and eligible customer recovery in one operation. Manual preparation supports previously edited connections; ambiguous mappings, extra seats and existing accepted shares remain for review.
- Native Silo live playback alongside Tracearr historical data, improved provider identity and scoped Stats caching, bounded provider requests and resilient synchronization.
- Safer subscription lifecycle: stale/cancelled access jobs, refund ordering and ownership, failed provider writes, request accounting and retry safeguards.
- Separate Dev/Beta publication gates, fresh installation, authentication, populated SQLite/MariaDB upgrade and rollback tests, and critical fixable vulnerability checks.
- Paymenter compatibility discovery and immutable candidate references; daily discovery and automated proposal require deployment and configuration on the default branch.

### Installation and limitations

- AMD64 Docker candidate; Paymenter 1.5.9 baseline. Do not interpret newer upstream smoke tests as stable approval.
- Beta image (when published): ghcr.io/paywarr/paywarr:beta. Use isolated test accounts, a separate container, database and appdata.
- Live media provider and payment sandbox checks and real host backup/recovery are required release gates. External refunds/disputes, ambiguous Plex migrations and provider-specific Silo quotas/limits have documented constraints.
- Back up the database, APP_KEY, uploads and previous image. Restore matching pre-upgrade data before downgrading.
- Report issues on GitHub with redacted logs. Use only content you may legally share and follow provider terms.

See the README and release-readiness documentation. The planned version becomes a published prerelease only after explicit approval and successful exact-commit build/pull verification.
