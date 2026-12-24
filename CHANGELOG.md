# Changelog

Paywarr continues its existing version series. Earlier releases remain available on GitHub and in [the historical changelog](docs/legacy-changelog.md). The one-off 1.0.0 release remains available as a historical version; 2.29.0 follows 2.28.0 and supersedes it and 1.0.0.

## Unreleased

- Ember's front page is half as tall: a smaller opening, every plan shown once, small categories side by side, the steps and the questions in one row, and as many plans in a row as there is room for.
- "Your access is ready" stands first in the page in every design and at every width, instead of floating over the lower right corner. It is shown once: the dashboard's Watch card leaves the invitation to it, and a subscription's own page keeps only its own button.
- Paywarr Console: after choosing the classic admin there was no way back in the menu. Both now have a menu item for the other, and the choice is kept on the account through a new sign-in, a restart and a direct address.
- Paywarr Console: the navigation is sorted anew. Communication, Experiences and Design are places of their own instead of parts of Contact; old addresses, favourites and search still work. The dashboard shows the curve, the figures and what waits in one view. Lists show what they left out (a product's price, billing, integration, state and active subscriptions, a coupon's use, a subscription's price), an empty list says why and what to do next, monthly reports compare with the month before and lead to the records behind each figure, and the Danish is gone through.
- Config Options: "What it controls" lists the names Paywarr reads, with what each does and what a choice can be, and checks the values. A name of your own can still be typed, and extensions can add theirs. See [Config Options](docs/config-options.md).
- Paywarr Console, a new administration for the whole shop (off until it is installed under Extensions): one navigation by goal over every Paymenter and Paywarr page, a dashboard each person can arrange, name, export and import, one page per customer, the same guided way to create and edit products, customers, subscriptions, invoices and more, an Integration Center, search with Ctrl + K, light and dark, and English or Danish. Permissions and saving are unchanged, and the classic admin is one click away. See [the guide](docs/admin-console.md).
- Admin: the menu opens faster in shops with many subscriptions; the badge for Streams and sharing reads only the subscriptions it concerns (with 18,000 of them 0.02–0.19 seconds instead of about 2).
- A fifth optional shop design under Settings → Theme: Meridian, dark graphite with champagne gold. It suits any membership or subscription shop, not only streaming. The dashboard opens with a dial that counts down to the next renewal, followed by what is outstanding, renewals and billing. Bitcoin and Monero payments share one status ring, a step per block confirmation and a short animation when the payment is recorded. Colors, logo, pictures and layout are set as in the other designs, and "Light and eclipse effects" can be turned down or off. Nothing moves for visitors who have asked their device for less motion. The current theme stays selected.
- A sixth optional shop design under Settings → Theme: Nova, slate blue with ice blue, turquoise and northern light, for any subscription shop and without any pictures of its own. The dashboard shows the member's subscriptions as lanes in time with a day that can be dragged, what they have paid month by month, and the next renewal. Their pages and the next step stay at the bottom of the screen. Bitcoin and Monero payments light a strand per confirmation. Movement can be Full, Calm or Off, each kind of light is set separately, and visitors can stop movement themselves. The current theme stays selected.
- A seventh optional shop design under Settings → Theme: Ember, warm charcoal with champagne and copper, for any subscription or membership shop. Members get a rail with the main pages, a bar with a page finder (Ctrl + K) and, on a phone, a dock that never covers the page. Each subscription without a picture carries its letter on its own metal. The dashboard shows every day left before the next renewal, a plan is compared and ordered on one page, and a Bitcoin or Monero payment is drawn block by block until the server has recorded it. Movement can be Full, Calm or Off, and visitors can stop it themselves. The current theme stays selected.
- On a phone nothing lies over the page any more, in every theme: the notice about the access stands first in the page, the question about mail last, and the Seasons button in the footer (also on a tablet). The empty space the notice left under the footer is gone.
- Silo: when a customer's account was deleted in Silo, the shop said "Your user was not created". It now says "Your user no longer exists", with the button for a new link. An account made administrator in Silo is no longer taken for a failed link and cannot get a second account that way.
- Subscriptions: a new link allowed in admin no longer calls a link that still works a failure. A customer who asked for a new link within the last hour is told so, instead of seeing no button.
- Nova on a phone: the time line's handle has a row of its own above the names, the strands on a plan are lower, and the page ends right above the navigation. Nova, Meridian and Premium Portal: short pages no longer scroll under Safari's toolbar.
- Designs may bring pictures and one small script for light and movement ([rules](docs/theme-contract.md)). Nova and Ember have a script; the other designs have neither and are unchanged.
- Paywarr settings: a saved key, secret or token can be removed again with "Remove saved value", the field says when one is saved, and browsers no longer fill in a password there by themselves. Before, a password a browser had put in "Discord application: Client Secret" could be neither seen nor emptied, and the connection test kept complaining about Discord.
- Accessibility, in every theme: the notification switches under Account and the button that renames a service now have names for screen readers.
- Admin → Checks: with a media server but no product yet, Checks now says "No product yet" with a link to create one, instead of "Everything looks right" while the dashboard asks to finish setup.
- Address fields (Tracearr, Tautulli, Silo, Seerr, Sonarr, Radarr, Plex, customer URL and others) only accept an http(s) address. Before, a browser could fill in an email address and Stats showed "URI must include a scheme and host".
- Paymenter 1.6.1 is approved for stable (`paymenter-compat.json`), on the exact candidate digest in `paymenter-candidate.json`.
- Admin dashboard: a warning when the shop's address (App URL) has another host than the one the admin page was opened on, or is empty. A wrong address gives a blank-looking shop and wrong links in emails.
- Plex server sign-in: the window now moves on to Choose server by itself once Plex approves the sign-in. Next still works.
- Docker: an address in `APP_URL` written as `HTTPS://…` or with a trailing slash is now used. Before, Paymenter refused it, kept `http://localhost`, and the shop showed a blank white page. An address without `http://` or `https://` is reported in the container's log.
- Bitcoin through your own BTCPay Server, as an optional gateway beside MoneroPay. Off until it is set up under Gateways, with testnet for staff and mainnet kept apart. Payments are recorded by themselves from BTCPay's signed webhook and a check of the invoice itself; part, late, double and too large payments are handled. Lightning is optional. It replaces the retired BTCPay gateway, whose earlier records are kept. See [the guide](docs/btcpay-gateway.md).
- Bitcoin: a Sandbox for test installations, where staff pay with test coins and the service is activated as with a real payment. It needs `PAYWARR_BTCPAY_SANDBOX_ENABLED=1` and cannot be on together with mainnet. The number of block confirmations can be chosen for each network (6 unless changed).
- The Docker image is based on Paymenter 1.6.1 (was 1.5.9). Back up the database, the key and the uploads before updating: going back to the earlier image needs that backup.
- Paywarr Theme Studio (off until it is installed under Extensions): change the fields of any design under Settings → Theme in a draft with a live preview, and publish it when it is ready. Colors that are hard to read are refused. The Paywarr designs have new fields for corners, spacing, headline type, and the dashboard's layout and the order and choice of its parts, also under Settings → Theme.
- Four optional shop designs under Settings → Theme: Premium Portal, Cinema, Bento and Modern Commerce. Each is a normal Paymenter theme with its own settings; the current theme stays selected. Each has its own version of every customer page ([how](docs/theme-contract.md)); payment, sign-in and forms are shared.
- The four designs are about films and streaming, each as a place of its own. Premium Portal: a picture palace with velvet curtains, a stage and foil on the member's card. Cinema: films on the screen above an audience, with light bulbs round the popular subscription. Bento: the start screen of a television, with films someone is watching, a remote and popcorn. Modern Commerce: a video shop with films on shelves, a cassette at the sign-in and a till receipt for the order. Subscriptions without a picture get a drawn film still. With "Show the selection to visitors" on, Bento and Modern Commerce show posters from your server on the front page. Nothing moves for visitors who have asked their device for less motion.
- The four designs: on a narrow phone a long shop name is shortened instead of pushing the menu's button off the screen when there is something in the cart.
- With Theme Studio installed there is one place to change the design: it now takes pictures too, with the preview, and Settings → Theme shows a button to it instead of the same fields. Without Theme Studio, Settings → Theme works as before.
- The four designs have new fields under Settings → Theme: page width, the welcome's layout, subscriptions beside each other, the front page's parts and their order, a short or full menu with links to leave out, and your own pictures for the front page, sign-in, the background and subscriptions without one. The menu on a computer is now short, with the less used links under "More"; choose "Every link" for the old one.
- The four designs: categories with a single product stand beside each other instead of filling the page with one picture or leaving the row empty, and Premium Portal is centered on wide screens and keeps product names whole on small laptops.
- The four designs also shape Help, Service status, My devices, My stats, the upgrade page, password pages and modals, each in its own way. Cinema and Bento have links between the account pages. On a phone the notification list, notification switches and invoice lines fit the screen, and the notice about the access no longer covers a button.
- Paywarr Theme: on a tablet the top bar's links are in the menu instead of running off the screen, and "Create ticket" fits on a phone. Error texts, badges, the current page in the side menu and the calendar's rare and epic gifts are easier to read, and the ticket editor's buttons have names.
- Premium Access uses native registration with a single email entry, signed product selection and responsive purchase screens. Verified customers resume native checkout automatically, including in the original browser after verification in a separate browser. Existing invitation and payment checks remain in place.

- Premium Access can sell shop access in two ways, chosen under Shop Access → Premium Access: One-time Access (a fee without a product, with its own places and an optional end date), Product Access (as before), or both. Disabled stays the default, and saved product settings, places and customers are unchanged.
- Premium Access V2 (off by default): customers who are not admitted choose a Paymenter product of a service (any Paymenter server, e.g. Plex, Emby, Jellyfin or Silo) and buy it through the native checkout. Capacity is shared or per service; staff choose whether several services may be bought. The place opens after a confirmed payment and is freed when the service ends or access is revoked. All settings are in Shop Access → Premium Access. V1 fee settings read as off; existing places are kept.
- Deleting a user in the admin no longer shows "Error while loading page" next to "Deleted" when the old page is scrolled while the Users list loads.
- Customer pages no longer freeze now and then when going to the next page: the home-screen app's service worker leaves page loads to the browser. Without a connection the browser shows its own offline page.
- Paymenter's Verify Email link works behind an https reverse proxy without Trusted Proxies, and refused links explain what to do.

## 2.29.0

Continues the existing release numbering after 2.28.0. Includes the same application capabilities as the previously published 1.0.0, with updated version metadata, installation and release documentation. Experimental payment functionality remains opt-in and is not approved for production funds.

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
- Stable image (once publication is verified): `ghcr.io/paywarr/paywarr:2.29.0`, `:stable` and `:latest`. Existing legacy users must follow the manual registry migration and backup instructions.
- Live media provider and payment sandbox checks and real host backup/recovery are required release gates. External refunds/disputes, ambiguous Plex migrations and provider-specific Silo quotas/limits have documented constraints.
- Real Monero Stagenet receipt/settlement acceptance is required separately; fixture and CI results do not prove live settlement. Do not enable mainnet or use real funds to test.
- Back up the database, APP_KEY, uploads and previous image. Restore matching pre-upgrade data before downgrading. Existing calendar plans and opened doors must be preserved.
- Report issues on GitHub with redacted logs. Use only content you may legally share and follow provider terms.

See [README](README.md), [release readiness](docs/release-readiness.md) and [version reset and recovery](docs/public-version-reset.md). Publication requires successful exact-commit build/pull verification.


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
