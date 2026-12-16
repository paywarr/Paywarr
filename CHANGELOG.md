# Changelog

What changed in each version of Paywarr. The official public version series starts at 1.0.0. Earlier development releases are preserved in [the archived changelog](docs/legacy-changelog.md). The version reset does not downgrade the database or functionality.

## Unreleased

- Christmas calendar V2 (Paywarr Seasons): a reward library (**Christmas rewards**, with an installable starter library of 80 rewards: 40 Common, 18 Uncommon, 12 Rare, 7 Epic, 3 Legendary), adjustable odds per rarity with decimals (and door 24's own), checked to add up to exactly 100% and against the library, a shuffle that fills 24 doors with 24 different rewards (limits per kind, minimum Rare/Epic/Legendary doors, a budget, locked doors, one door at a time), and a draft per year that reaches customers only through **Publish**. Publishing never changes a door a customer opened or whose day has come, and doors keep a copy of their reward. The admin page has tabs: Overview, Reward Library, Odds & Rules and Calendar Builder; the builder shows each door's icon, name, rarity, gift and value.
- Christmas winners (Paywarr Seasons): every opened door with the customer, door, reward, rarity, time and status, with search and filters.
- The Christmas calendar page follows the theme's colours (light and dark), shows each opened door's picture or icon, name, rarity and value with a reveal, counts opened and missed doors, keeps **Your winnings** in its own scrolling box, and shows **The odds** as this calendar's actual share per rarity (the gifts are set in advance), with door 24's own when it draws when opened. Danish texts for the page.
- Upgrading: nothing to migrate; existing plans (such as this year's) and opened doors stay as they are.

## 1.0.0-beta.1 (planned prerelease)

**Testing only.** This is the first planned public Paywarr 1.0 beta. Do not install on production or share stable appdata or databases. No stable/latest promotion is implied.

### Highlights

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
