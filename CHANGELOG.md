# Changelog

Paywarr continues its existing version series. Earlier releases remain available on GitHub and in [the historical changelog](docs/legacy-changelog.md). The one-off 1.0.0 release remains available as a historical version; 2.29.0 follows 2.28.0 and supersedes it and 1.0.0.

## Unreleased

- **Insights, Viewing and Stats overview open with an answer.** The heading says how the chosen figure moved (or, on Stats overview, how many are watching now), and one large chart stands
  under it. Press a figure to see it there, and a bar to see which products or servers it is made of. Every chart also shows its numbers as a table. A figure that hardly moves is no longer
  drawn from zero, so a change of 2% is seen. New in Insights: income by product with share and change, how people paid in the period, customers who came and left by month, and who
  watches much less than before. Viewing can show 30 days or 8 weeks and sets the media servers side by side. Nothing new is stored, and rights, filters, CSV files and widgets are as before
  ([how](docs/insights.md)).
- **Explore puts every figure on one timeline.** A new page under Insights: the figures of the shop and the media servers as small charts beside each other. Point at a day, or use the arrow keys, and all of them
  say what it was. Below: whose viewing moved most, when the servers are busy, and income stacked by product. It has the figures and the rights of Insights, and stores nothing of its own
  ([how](docs/insights.md#explore)).
- **My stats is built around what was on.** The period comes first: its time, the title watched most with its poster, and how it compares with the period before. *Your evenings* draws each day as
  a column and each play as a block at the time it was on, series and movies in their own colors; the day that is read lists its plays. Below are the titles as posters, as large as the time they got:
  press one and only its evenings stay lit. New too: the longest day, the twelve last months with the title that filled each, and the show that is nearly through. Twelve months are drawn by week.
  What was there before still is, all time now after the period, and *Last watched* is the first under *Recently watched*. It looks the same in every design, in the design's own colors. Nothing new is stored
  ([how](docs/stats.md)).
- **Charts have colors of their own.** Every design has four chart colors, chosen to be told apart also by the color blind, and a shop can change them in Theme Studio or under
  Settings → Theme. A shop with its own accent keeps it in the charts. My stats and Stats overview use them; there a fifth server and on is striped. Insights, Viewing and the
  Overview share one set in light and in dark, and the Overview's lines are now straight from day to day
  ([how](docs/theme-contract.md#chart-colors)).
- **A customer's page counts what was really paid.** *Paid so far* and the months beside it are the payments themselves: every one of them, credit on the account once, a part of an open
  invoice too, refunds off. *Owes* counts every open invoice, not the newest fifty. *Story so far* now also has payments, failed payments, cancellations, changes of access and what staff
  changed, each for staff who may see it, and *Show older* goes on ([how](docs/admin-console.md#a-customers-page)).
- **The forecast is 90 days and counts every renewal.** A subscription that renews each month is in it three times, not once. The dashboard's expected money is counted the same way.
- **Advice can be hidden for good.** *Don't remind me* in Needs action does it for you alone; what is wrong can only be put off. The list of staff now says who has a passkey, and that their
  password still works without it. On a phone the first task's button stands under its text.
- **Insights opens in the classic admin** also when more than five things wait for a person.
- **All settings keeps the group you chose.** An answer from the server that came late could put the group before back and hide the fields.
- **Small things on the customer pages.** Somebody sent to sign in is told why. A new ticket asks for a message, not a reply, and its button is inside the card. Table headings on a phone are 12 px.
  Help, guides, Pause, Invite a friend and Friend pass have their look in a stylesheet (`extensions/Servers/Paywarr/resources/customer.css`) a design can govern; their subheadings now follow the design.
- **The front page says what the shop sells.** A shop with media plans that has written no text of its own says so in every design; other shops keep the neutral words.
  The buttons say what comes next: *Choose* opens a plan, *Add to cart* fills the cart and *Place order* makes the invoice. Other languages and a shop's own wording stay.
  The front page, Home, Subscriptions and Support each have their own title in the browser. In Paywarr Default a plan without a picture is not stretched beside one with.
- **The account pages belong to the design.** Security, Credits, Payment methods and Notifications have one heading and one row of tabs, which Meridian lacked on a
  computer, with what a thing is beside what to do with it. On a phone every notification switch says what it is for. Changing plan shows the plans as choices, cannot
  be sent before another plan is chosen, and says what a cheaper plan gives back instead of a sum below zero. The code from an authenticator app is one field, which a
  phone can fill in, and the page about confirming a mail address names the address. What the pages do is Paymenter's own, as before.
- **Subscriptions are easier to read.** A subscription's page says *Subscription* for whether it runs and *Access* for the media server, which were both called Status.
  Paywarr Default shows each subscription once. The designs use one word for one thing in English: Subscriptions, Billing and Support; other languages and a shop's own
  wording stay. An empty page (Challenge, Movie night, What's new, Friend pass, Save with yearly, My devices, My stats, a pause that is not possible) has one button to go on with.
- **The question about news by mail is a card on Home** and no longer lies over menus and buttons on every page. A closed vote nobody took part in is not shown.
- **Paywarr Console has a new menu:** ten areas (Overview, Customers, Sales, Money, Media, Communication, Experience, Insights, Settings, System) with 47 items instead
  of 82. Pages that belong together are tabs of one item. Every page, address, shortcut and right is as before, search finds pages by their older words too, and the
  classic admin is not changed ([where everything is](docs/admin-console.md#where-everything-is)).
- **One list of how the shop is doing.** The dashboard, the new page *Needs action*, Checks and the Integration Center now say the same: Works, Look, Fix or
  Unknown. What was never tested, cannot be tested or was last answered over two hours ago is Unknown, and no longer looks right. When the hourly run stops, that is
  shown as a fault. Needs action lists everything that waits; before, it stopped at three conversations and three invoices
  ([how](docs/admin-console.md#one-list-of-how-it-is-doing)).
- **Each service is entered in one place.** Paywarr Stats reads every Silo server under Servers, not only one, and has no fields of its own for Tracearr and Silo in a
  new shop. A shop that filled them in keeps them until *Move Paywarr Stats' addresses* under Checks is used, which says what changes and can be put back for 30 days
  ([how](docs/stats.md)). *Plex shares* reads the Plex servers under Servers with the connection they have, several at once, and says when a connection is not the
  owner's instead of showing that nobody has a share ([how](docs/admin.md#plex-share-audit)). Only Plex behind Wizarr needs an address and token of its own.
- **All settings on one page.** Paywarr Console has the shop's and the membership settings together, in thirteen groups with plain names and a search that also knows
  the old ones and opens the very field. One Save covers every group and writes only what was changed, so two people no longer undo each other. Saved passwords are not sent
  to the browser. Rights and the classic admin are as before ([how](docs/admin-console.md#all-settings)).
- **Getting started.** A new shop has one list of what is missing, from its name to the first product, payment and mail, read from what is really there. New guides for
  the shop's basics and for mail ask one thing at a time; mail is tried with what is typed before anything is saved. A guide can be left as a draft and taken up again,
  without its keys and passwords ([how](docs/admin-console.md#getting-started)). In a shop without a media server the console's dashboard no longer fails.
- **Small faults in the admin:** Access methods says whether free access is in use and whether the waiting list takes names, not always "Open". Server status fits the
  page: when it was checked, how long it took and the error are under the status. Checks says in plain words which subscriptions could not be stopped. Two headings match
  their menu names in the classic admin, and a connection without an address no longer shows empty parentheses.
- **Checks look at more, and say whether the shop is ready to sell.** Keys for Stripe, PayPal, Mollie, MoneroPay and BTCPay Server and the sign-in to the mail server
  are tried every hour, without making or sending anything. Terms, new customers, staff without two-step sign-in, the age of Paywarr's backup, the alert webhook and
  the heartbeat are there too. What nothing can confirm stays Unknown. *Put off* in Needs action hides one thing until tomorrow, for you only
  ([how](docs/admin-console.md#one-list-of-how-it-is-doing)). The MoneroPay test now asks the network customers pay on, not always the test network.
- **A guide for payment methods, and a way to try one first.** The key is tried before it is saved, and a new method can be for staff only until it is opened to customers.
  A key for tests cannot be opened to them. Methods a shop has now, and what a new one starts as, are not changed
  ([how](docs/admin-console.md#a-payment-method-tried-before-customers-see-it)).
- **Media access on the customer page, and a staff list.** A customer's page shows the access to each media server and can send a new invitation or a password link.
  *Settings, Team, Staff* shows who can sign in and who uses a password only ([how](docs/admin-console.md#a-customers-access-and-who-can-sign-in)).
- **A product that stands alone has a card of its own.** In all six designs a group with one product shows its picture as a logo beside the name, what it gives as a list, and price, access,
  media server, screens, people, trial and a needed Discord membership beside the button. All of it comes from the product's own settings. The red dot in Crimson is gone from single products.
- **Checks:** the line about Paywarr Stats' own address has its *Move* button on it. *Go there* only opened the page it was already on.
- **Shop:** a sold-out product that takes names has a *Join the waiting list* button on the front page and in the product list, in every design.
- **Applications and members:** a press on a person brings their details into view. They opened above or below the list, outside the screen on a phone or far down the list.
  Who is approved or declined leaves the page at once; only when the mail could not be sent do they stay open, for a new code.
- **Paymenter 1.6.3.** It brings newer packages, among them the Livewire fix Paywarr has had since 2.29.1.
- **A reminder before an invitation to the shop expires:** one mail in the last two days to whoever was approved and has not used it, so places are not held for nothing.
- **New applications are told in your Discord channel for staff alerts:** how many wait and a link, never who. At most one message every 10 minutes.
- **Joining a private shop with Discord is shorter:** somebody new comes straight to the application with their Discord address filled in, and once approved presses the Discord button again and is in, without the code. You still approve everyone.
- **Choose how customers sign in:** Discord, email and password, or both as until now. With Discord only, new accounts are made with Discord, and accounts that exist can still use their password. Nobody has to be in
  your Discord server for it, and only the Client ID and Client Secret are needed. The language switch for guests works again in the top menu.
- **Signing in with Discord to a private shop** without an account now says what to do, not only that an invitation is required. The text can be changed under *Portal texts*.
- **Viewing per customer shows the trend:** a small graph of the last 8 weeks for each customer, and the hours per week on the customer's card.
- **Several applications at once:** tick them, or all on the page, and approve or decline them together. Each gets its own mail and code as before. It stops, and keeps the rest
  ticked, when no places are free or a mail cannot be sent.
- **Needs action on phones:** every row has its button in the same place. The note about the new design *Paywarr Default* goes away when another design is chosen.
- **Discord is set up in one place.** Paywarr Console no longer shows Paymenter's own Discord sign-in beside the Discord connection in the Integration Center. A shop that has
  it on finds it under All settings, Discord rules, until it is turned off.
- **Crimson on phones:** the shop's name in the top bar is no longer cut off at its last letter; a long name takes two lines.
- **Waiting list:** shows each media server's maximum, how many seats are in use, and which products sell out when it is full. It also opens when *In stock* on a
  product reaches 0, so the number is needed in one place only. A product set to 0 to stop its sale takes names too; keep it out of the shop to avoid that. A media server
  that does not answer no longer makes its products unlimited, and the form takes names only while a product is sold out.
- **Needs action:** something put off says when it comes back in the shop's own time zone, not in UTC. The days on *Coming soon* and the start of a busy
  period in Insights could be a day early for the same reason.
- **Paywarr Stats:** a Tracearr or Silo key left behind without its address (or the other way round) no longer keeps the shop's own connection away. It is ignored, and
  removed within the hour; it is no longer a task under Needs action. Texts in the admin no longer mention Wizarr; a shop that still uses it works as before.
- **Signing in, asking for help and paying, in every design:**
  - A ticket or reply without a message says so under the field and puts the cursor there. Before, nothing happened on the page.
  - *Sign in with a passkey* is on the sign-in page, as in Paymenter. Passkeys customers already have work.
  - An invoice shows its adjustments above the total, and a payment shows what was refunded. With Paymenter's setting for visible notes on, each note is listed too.
  - The payment window, and every other window, can be used with the keyboard and a screen reader: focus goes into it, stays there and comes back, and Escape does what
    the cross does. The question about news by mail no longer lies over it.
  - Forms say what is wrong at the field, also to a screen reader, and the cursor goes to the first one. A password can be shown while it is typed, and what it has to be
    is there from the start. Names, mail addresses and new passwords are filled in by the phone's own password manager.
  - On a phone, pressing a field no longer zooms the page in Paywarr Default and Meridian. Messages are as wide as the screen, tell success from failure, are read
    aloud and show over an open payment window. The bell has a name, and links in a sentence are underlined.
  - *Cancel subscription* says what it is and shows the day access ends, what happens after it, and that cancelling now gives no automatic refund. Cancelling itself
    works as before.
  - A product that stands alone in a narrow column (Ember) is stacked instead of squeezed.
  - Friend passes that are switched off say so, not that they are for paying customers. *Remember me* follows the customer's language.

## 2.30.0

New designs, a new administration, a visual design editor and much more for shops with media servers. The admin stays as it is until you
choose the new one. A shop on the Paywarr Theme gets a new design, and a shop on MariaDB has one thing to do first ([below](#before-you-update)).

### Before you update

- **Back up the database, the key (`/app/var`) and the uploads.** The image goes from Paymenter 1.5.9 to 1.6.2 and the database gets new tables. Going back to 2.29.0 needs that backup.
- **With the built-in database (SQLite)** the image also copies the database by itself before the upgrade, to `database-before-upgrade.sqlite` in `/app/var`. It needs as much free room as the database takes. If the copy fails, the container stops, changes nothing and says why in its log. Delete the file when you no longer need it. It holds your customers' data and does not replace a backup of the whole folder.
- **With MariaDB the shop does not start before you confirm the backup,** when a media server was added in 2.29.0 or earlier. Stop the container, take the backup, and add the variable `PAYWARR_SERVER_IDENTITY_CUTOVER` with the value `1` (in Unraid: Edit → Add another Path, Port, Variable). Then update and start. Without it the container stops and changes nothing. Remove the variable when the shop runs. The same goes for an installation without Docker, whatever its database ([why](docs/server-identity-migration.md)).
- **A shop on the Paywarr Theme** (now called Paywarr V2) opens in the new Paywarr Default, with its own texts, logo, pictures, layout and accent. Other colors do not come along. The old design can be chosen again under Settings → Theme ([how](docs/theme.md)). Shops on another design are not touched.
- **A connection that answers with a redirect** (usually from http to https) stops working: enter the final address. This also goes for the alert webhook and the heartbeat URL.
- **If Tracearr calls a media server something else than Paywarr does,** choose it on the server under *This server in Tracearr*. Until then what customers watched is left empty; the health check says which server it is ([why](docs/media-experience.md#whose-data-it-is)).

### New

- **Six designs:** Paywarr Default (light and dark), Meridian, Nova, Ember, Jade and Crimson. Each draws the front page, Home, subscriptions, billing, checkout and crypto payments in its own way, for any kind of subscription. They share one menu: Home, Watch, My stats, Subscriptions, Billing, Support and Shop. Movement can be full, calm or off, and follows the visitor's device ([designs](docs/theme.md)).
- **Theme Studio** (install it under Extensions): change colors, texts, pictures and the order of the sections by clicking on the page. Drafts, undo, the last 20 versions, and export and import ([how](docs/theme-studio.md)).
- **Storyline, in Theme Studio:** build pages from parts and choose which customers see each of them: guests, new, active, with several subscriptions, unpaid or expired. A menu for each kind of screen, copies of a design, and limited CSS. Membership, cart, payment and sign-in cannot be removed ([how](docs/theme-studio.md#storyline)).
- **Paywarr Console** (install it under Extensions): one administration for the whole shop, with a dashboard you arrange yourself, one page for each customer, guided forms, search with Ctrl + K, light and dark, on phones too, in English or Danish. The classic admin is one click away ([how](docs/admin-console.md)).
- **Integration Center and Catalog Studio,** in the console: set up every service in the same steps, with a test. Connect several Seerr, Sonarr, Radarr, Tracearr and Tautulli. Products, categories and options are on one page.
- **Watch,** a page for customers: their servers, what they have started, the next episodes, requests step by step, what is new and what is coming.
- **My stats** for a period of the customer's choice, beside the one before it, with the plays behind every number ([how](docs/stats.md)).
- **Media operations:** every request from asked for to ready, and what needs a person. Also follows Lidarr, Prowlarr, Bazarr and Uptime Kuma ([how](docs/media-operations.md)).
- **Insights:** income, subscriptions and use, day by day, who stayed and left, and what is expected. One total is kept for each day, without names or titles ([how](docs/insights.md)).
- **Bitcoin through your own BTCPay Server** (off by default), with optional Lightning. Payments are recorded from BTCPay's signed message and a check of the invoice. It replaces the retired BTCPay gateway, whose records are kept. Try it on a test network first ([how](docs/btcpay-gateway.md)).
- **Shop access** (the shop stays public until you change it): let people in by application or by invitation only, or sell access as a one-time fee, with a product, or both ([how](docs/access-control.md)).
- **Seasons** is one page, with a live preview and the coming year. The Christmas calendar has a page of its own ([how](docs/seasons.md)).

### Better

- **Bitcoin and Monero are turned on in the admin only.** `PAYWARR_BTCPAY_LIVE_ENABLED`, `PAYWARR_BTCPAY_SANDBOX_ENABLED`, `PAYWARR_MONEROPAY_LIVE_ENABLED`, `PAYWARR_MONEROPAY_SANDBOX_ENABLED`, `PAYWARR_MONEROPAY_STAGE_HTTP_HOSTS` and `PAYWARR_MONEROPAY_STAGE_PUBLIC_DAEMONS` are no longer read and can be removed. A gateway they held back is set to Off by the update; choose its network again. Monero's sandbox is now offered to staff only, like Bitcoin's.
- The checkout always says what is paid later, and a page with several subscriptions shows what differs between them.
- Before a customer writes a ticket, the page says what is known to be wrong on their servers. A number in the menu counts new answers.
- Pages no longer wait for Tracearr, Tautulli, Sonarr or Radarr when there is an earlier answer to show. The admin's menu opens faster in shops with many subscriptions.
- Config Options lists the names Paywarr reads and checks the values ([how](docs/config-options.md)).
- A saved key can be removed again. Address fields only accept an http or https address.
- The admin warns when the shop's address is not the one the page was opened on, and `APP_URL` may be written as `HTTPS://…` or end with a slash.
- Easier to read, use with the keyboard and hear in a screen reader, in every design.

### Security and privacy

- **Livewire 4.4.14** closes a critical hole that could let someone run code on the server through pages with page numbers ([GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p)). An image with an older Livewire cannot be built any more.
- **What a customer watched** is now matched by user name **and** server everywhere. Before, two customers with the same name on two servers could be shown each other's titles or devices, or have their streams counted together.
- A poster on a customer's page is only given to the customer it was shown to.
- No connection to a service follows a redirect to another address, and errors no longer show the address. A saved key is only sent to the address it was saved for.
- Paymenter 1.6.2, with its own security fix. Its safer texts in confirmation dialogs are in Paywarr's designs too.
- Tautulli's key is sent in a header instead of the address, from Tautulli 2.18.0.

### Fixed

- Shops on SQLite: checkout, queue and scheduler no longer fail with "database is locked" when they write at the same moment ([how](docs/sqlite.md)).
- Free access, At risk, challenges and reminders no longer take "can't tell" for "watched nothing". Nobody is warned, removed or mailed because a service did not answer.
- A media server is no longer called down when only Tautulli or Tracearr lost its connection.
- Silo: what plays now shows on Watch and Home without Tracearr, and what a customer started shows again with a Silo from 19 November 2026 or newer, which renamed what it reports. When Silo does not answer, the page says so.
- Silo: a deleted account is said to be deleted, and an account made administrator cannot get a second one.
- Customer pages no longer freeze now and then when going to the next page, and nothing lies over the page on a phone.
- Paymenter's *Verify Email* link works behind an https reverse proxy without Trusted Proxies.
- Monthly recurring is worked out the same way everywhere. A weekly or daily price differs by about 1 percent from before in Paywarr Stats.

### Known limits

- The new customer pages, Media operations and Insights are tested against simulated services, not against every version of the real ones.
- At most 20,000 plays are read at a time. Where that cuts a number, the page says from which day it counts.
- Crypto is off by default. Real Lightning payments and Monero with real money are not approved for use; test networks only.
- The image is for AMD64. Docker images: `ghcr.io/paywarr/paywarr:2.30.0`, `:stable` and `:latest`.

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
