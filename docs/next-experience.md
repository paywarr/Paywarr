# Paywarr Next Experience

Status: **approved by the owner 2026-12-25, with the additions in [section 6](#6-decisions). All steps N0 to N9, Paywarr Default and the move from
the retired designs are merged into `develop` (2026-12-26, #260, #262 to #265 and #272 to #282), after the look of all seven designs was approved the
same day.** What was checked, and what was not: [the whole check](#n10-the-whole-check). The faults found on the way (#266 to #269) are fixed; #270 is open. Baseline: `develop` at `bc70930`,
Paymenter 1.6.1. The order of work and its gates are in the [platform roadmap](platform-roadmap.md); this page holds the
evidence and the plan. Rules that already apply are not repeated: [media data](media-experience.md),
[designs](theme-contract.md), [console](admin-console.md), [CI](ci-cd.md).

How sure each statement is:

| Mark | Meaning |
| --- | --- |
| **Source** | Read in the service's own API description or source code, in the version named |
| **Code** | Read in this repository |
| **Open** | Not confirmed. Nothing may be built on it before a check against a real instance |

No real media server was contacted for this audit.

## 1. Where Paywarr is today

**In short:** the business side is broad and needs few new functions. What holds the experience back is how pages are
made and how media data is fetched.

| Area | Finding | Evidence |
| --- | --- | --- |
| Commerce | Orders, invoices, services, credits, upgrades, tickets, notification preferences and access control work and are tested | Paymenter models; `AccessControl/`; `tests/` |
| Shop designs | Ten including Paywarr's own. Five newer ones (Meridian, Nova, Ember, Jade, Crimson) with 30 to 54 views each; four older ones with 26 to 28 | `theme-packs/*` |
| Media data | One layer for all designs on the dashboard, with ownership by user name **and** server | `Concerns/MediaExperience.php` |
| Integrations | Several instances of most kinds, tested, encrypted, in one place; other extensions can add kinds | `Connections.php` |
| Admin | The console sorts every page by goal and is optional; the classic admin keeps working | `PaywarrConsole/Map.php` |
| Stats | Personal page, history, playback check, year in review; four staff pages | `PaywarrStats/` |

### What limits it

| # | Limit | Why it matters | Evidence |
| --- | --- | --- | --- |
| L1 | Paywarr's own customer pages (requests, devices, gift, pause, invite, switch, help, status, coming soon, **My stats** and more) are HTML built in PHP with styles in the markup | A design can recolour them but not rearrange them. This is the largest obstacle to a customer experience of our own | `Loyalty::pageFrame()`, `PaywarrStats::pageHtml()`; no design has a stats view |
| L2 | Two sets of clients and play sources, one in Paywarr and one in Stats, for Tracearr, Tautulli and Silo; two ways to fetch posters | Every fix is made twice, and the same question is asked twice | `Servers/Paywarr/*Client.php`, `Others/PaywarrStats/*Client.php` |
| L3 | Media data is fetched while the customer waits. When a kept answer runs out, everyone who arrives asks again | A slow server makes a slow page; a busy moment multiplies the calls | `Cache::remember` throughout, `Cache::flexible` nowhere |
| L4 | No history of our own: plays, revenue per day of the past, queue and server state live in the other services or are computed now | No trend survives a lost Tracearr, and retention cannot be shown over time | No such tables |
| L5 | A connection is tested and reported healthy, but what that version **can** do is not stored | A design cannot know whether a part will ever have data | `Connections::working()` |
| L6 | Long lists of plays are cut at 3,000 rows for 30 days on the dashboard. Staff see a note; customers do not | In a busy shop a customer's own older plays can be missing from *Continue watching* | `MediaExperience::recentPlays()`, `AdminOverview::OVERVIEW_MAX_PLAYS` |

### Faults found on the way

Small, separate from the redesign, and first in the plan.

| # | Fault | Result |
| --- | --- | --- |
| F1 | *At risk* treats a play source that fails as "nobody watched anything", and keeps that for ten minutes | Every paying customer older than the chosen limit is listed as inactive, with a button that mails them |
| F1b | *Free access* and the automatic reminder read "not told" as "not watched": no play source, a server the source does not watch (Tautulli knows Plex only), or a list of plays cut at its limit | With their switches on, people who do watch can be mailed, and free access can be warned and removed |
| F2 | *At risk*, *Free access* and the staff statistics match by server type and user name, not by server as the customer pages do | Two people with the same name on two servers of one kind are counted as one, for staff only |
| F3 | Monthly income is computed in two ways: a week is 7/30 of a month in Stats and 84/365 in the console | A plan of 10.00 a week shows as 42.86 in one place and 43.45 in the other |
| F4 | Outgoing calls do not follow the same rules in every client (redirects, keys in headers) | To be made equal; no known misuse |

**Checked against the code of N0 on 2026-12-26**, call by call, not against its description:

| # | Resolved | What the check found, and what is left |
| --- | --- | --- |
| F1, F1b | Yes | Also fixed in N0 after the check: a Silo that did not answer lowered progress in a challenge, which could decide a prize; *Streams and sharing* showed "nothing" when rule breaks could not be read; the monthly report did not say that its list of plays was cut. **Left:** a challenge in a shop with more than 20,000 plays in its period counts the newest 20,000 only. The daily figures of N7 remove that limit |
| F2 | Yes | Also fixed after the check: a rule break in *Streams and sharing* was matched by name only, and could stand on the wrong customer; viewers in the monthly report. **Left:** the public "server year" text counts two people with one name on two servers as one viewer. It names nobody |
| F3 | Yes | One formula. The two pages may still show different sums, because they count different things: Stats counts Paywarr subscriptions without trials, the console every active recurring subscription. N7 gives them different names |
| F4 | Yes | Every client, the gateways included, refuses redirects; a test reads the source for it. Tautulli gets its key in a header from 2.18.0 (read in its source: 2.13.4 and 2.17.1 only know the `apikey` parameter); an older one in the address, which errors and logs leave out. Release checks on GitHub follow redirects and carry no key |

### Reuse

**Unchanged:** Paymenter's services, invoices, checkout, credits, notifications and policies; `Connections`;
`MediaServers` and `MediaAccessClient`; access control; gateways; `SqliteConnection`; quotas and credits for requests;
Seasons; `Map.php`, Dashboard Studio, Catalog Studio and Ctrl+K; Theme Studio's fields and versions.

**Extend:** `MediaExperience` (to more pages than the dashboard), `PlaySource` (one instead of two), `Connections` (what
an instance can do), `Figures` (the one place for money), `ArrOperations` (health and missing), `Checks` and *Today*
(one list of what needs a person), the shared views in `theme-packs/common`.

**New, because it is missing:** views for Paywarr's own customer pages, a daily record of figures, charts that every
design can draw, health for the services in section 2.

**Duplicates to remove:** the second clients and play sources (L2), the second monthly income (F3).

## 2. Integrations

Versions are the newest releases on 2026-12-25. "Customer" and "Staff" are the value for each, 0 to 3.

### Media servers

| Service | Today | Offered and not used | Customer | Staff | Care | Priority |
| --- | --- | --- | --- | --- | --- | --- |
| **Jellyfin** 12.4 | Users, libraries, password, access, backdrops | **Source:** resume list, next up, latest, counts, similar, message to a session, storage, activity log, Quick Connect | 3 | 2 | The key is an administrator's: always ask for one named user and check whose it is. The password route used is marked as kept for old clients only; move to the new one | **1** |
| **Emby** | The same as Jellyfin | **Source** (description of API 4.1, old): resume, next up, upcoming, sessions, message | 3 | 2 | **Open** for current versions | **1**, after a check |
| **Plex** | Shares, libraries, sign-in, posters | **Source:** continue watching, on deck, recently added, sessions, history, live events. **Source:** webhooks need Plex Pass; the page describes no signature | 2 | 2 | **Open:** whether the owner's token can read another person's list. Do not store customers' tokens for it | 2 |
| **Silo** (no release yet) | Users, invitations, history, sessions, requests, libraries | **Source** (`main`): a user's watch summary, devices, server status, capabilities, time series; for the person signed in: progress, home, calendar, notifications | 2 | 2 | Its v2 contract is not locked yet: ask its capability addresses first | 2 |

### Watching and requests

| Service | Today | Offered and not used | Customer | Staff | Care | Priority |
| --- | --- | --- | --- | --- | --- | --- |
| **Tracearr** 3.4.0 | Streams, stop, history, violations, new titles, libraries, users, watched titles | **Source:** live events, a title's watchers and figures, filters on user and server, state and version of each server | 3 | 3 | Names watchers: staff only. Live events have no replay and a cap on connections, so they do not fit PHP pages; asking for one user's history does | **1** |
| **Tautulli** 2.19.2 | Activity, history, libraries, users, stop | **Source:** the key in a header | 2 | 2 | Plex only | **1** (header) |
| **Seerr** 3.5.2 | Requests, search, discover, quota, users | **Source:** issues with comments, watchlist, upcoming, retry, webhook settings | 3 | 2 | A request's owner is checked by Paywarr, never taken from the page | **1** |
| **Sonarr** 4.0.20, **Radarr** 7.1.2 | Calendar, queue, disks, requests, settings | **Source:** health, missing, history, commands, tags, webhooks | 2 | 3 | The key can do everything. Paths and indexers are for staff only | **1** (health, missing) |
| **Lidarr** 3.1.6 | None | **Source:** calendar, queue, missing, health, disks, albums | 1 | 2 | Close to Sonarr, but API v1 | 2 |
| **Bazarr** 1.6.3 | None | **Source:** missing subtitles, providers, health; key in a header | 1 | 2 | Read only | 3 |

### Behind the scenes

| Service | Today | Offered and not used | Customer | Staff | Care | Priority |
| --- | --- | --- | --- | --- | --- | --- |
| **Prowlarr** 3.2.1 | None | **Source:** health, state and figures of indexers | 0 | 2 | Staff only | 3 |
| **SABnzbd** 5.2.0 | Seen through Sonarr's and Radarr's queue | **Source:** queue, history, warnings, status | 0 | 1 | The full key can change everything | 4 |
| **qBittorrent** 5.3.2 | The same | **Source:** API keys since WebAPI 2.14.1 | 0 | 1 | The same | 4 |
| **Uptime Kuma** 2.5.13 | None (Paywarr sends a heartbeat to an address) | **Source:** a public status page as data, badges, push. No general read API in its routes | 2 | 2 | Use only a page the owner made public | 2 |
| **Discord** | Sign-in, roles, messages, commands, webhook alerts | Not reviewed again | 2 | 2 | – | Keep |

### Others looked at

| Service | Worth it because | Verdict |
| --- | --- | --- |
| **Komga** 1.30.3, **Kavita** 0.9.2 (comics and books) | **Source:** accounts can be made through the API, so access can be **sold** like a media server's | Best candidates for a new kind of product. Later, on demand |
| **Audiobookshelf** 3.0.1 | Its published description has no user routes | **Open** |
| **Gatus** 5.38.0 | State of endpoints as data | Only if asked for; same place as Uptime Kuma |
| **Maintainerr** 3.34.0 | What is about to be deleted ("leaving soon") | Later; the API needs a check |
| Immich, Navidrome, Notifiarr | Not reviewed beyond their version | No plan |

### One way to connect

No new framework. `Connections` gets four additions, and the clients move together:

1. **An ID that stays.** Each instance gets one when it is saved. Kept answers, records and links use instance ID plus
   the other service's own user ID. Tracearr gives that ID for each account, so names are needed only where a service
   gives nothing better.
2. **What it can do.** The test already made on saving also stores version and abilities (`resume`, `next_up`,
   `history`, `issues`, `health`, …). They are asked for again when the version changes. Pages ask for the ability, never for
   the product's name.
3. **One client for each service**, in Paywarr. Stats already needs Paywarr. Every client gets the same rules: time limits, no
   redirects, key in a header where possible, and errors without addresses or keys.
4. **Ready before it is asked for.** Shared answers are renewed in the background by the schedule that exists; visitors
   get the last good answer with its time. One instance being down hides only its own part.

An answer has one of four states, and every design draws them the same way: **ready**, **old** (with the time), **not
available now**, **not supported**. The last one is not drawn. None of them is ever shown as zero.

## 3. Structure

### For customers

Seven places instead of a list of pages. A place without content is not shown, so a hosting business sees five.

| Place | Holds | Today | Shown when |
| --- | --- | --- | --- |
| **Home** | What needs doing, the subscription in use, then media or services | `/dashboard` | Always |
| **Watch** | Continue, new, coming, my requests, search and ask for a title | `/paywarr/requests*`, `/coming-soon`, `/catalog` | A media product and something that can answer |
| **My stats** | Figures, calendar, history, devices, year | `/stats*` | A play source |
| **Subscriptions** | Each service with its access, servers, seats, devices, change, pause, gift, cancel | `/services*`, `/paywarr/devices`, `pause`, `switch`, `yearly`, `gift` | Always |
| **Billing** | To pay, paid, credits, payment methods | `/invoices*`, `/account/credits`, `payment-methods` | Always |
| **Support** | Status, help, report a problem, tickets in one entrance | `/tickets*`, `/paywarr/help`, `report`, `/status` | Always |
| **Shop** | Products, options, checkout | `/products*`, `/cart` | Always |

- **Profile** opens from the avatar on desktop and phone. It contains account settings, language and permission-gated
  admin links. Billing and support remain customer destinations.
- **Phone:** the primary destinations are Home, Watch or Shop, Subscriptions and Support. The menu groups the remaining
  destinations and their related pages. Support carries unread replies and current service notices.
- **Addresses stay.** Links in mails, bookmarks and other extensions keep working; places are navigation, not new routes.
- **Ways in** (application, invitation, Buy Access) become one path with visible steps. The rules in `AccessControl/` do
  not change.

| Flow | Change |
| --- | --- |
| Choose a product | Compare plans by what differs; options show their effect on price at once, computed by Paymenter |
| Checkout | One column on a phone, a fixed summary, errors at the field. Gateway views are untouched |
| A service | Opens on "how do I use this" when active and "what is wrong" when not |
| A request | Asked, approved, downloading, ready: only the steps the source really reports |
| Support | "Is it down?" is answered before a ticket is opened |

### For staff

The console's twelve goals stay. They were approved and tested; what changes is the depth in each.

| Goal | Change |
| --- | --- |
| **Dashboard** | One list of what needs a person, fed by checks, failed jobs, integrations and payments. Each item has its action |
| **Customers** | One page for a person: subscriptions, money, access, watching, tickets. No new data, one place |
| **Catalog**, **Access**, **Money**, **Design** | Kept. Guided forms where a plain one is left |
| **Insights** | Business (income, retention, requests) and Watching (servers, streams, titles) with one period filter |
| **Integrations** | Each instance: state, version, what it can do, last good answer, which pages use it |
| **System** | *Media operations* gets health, missing titles and indexers |

### Figures and what they mean

| Figure | Definition |
| --- | --- |
| Received | Successful payments less refunds, by the day of payment; paying with credit is not counted twice |
| Monthly recurring | Active recurring subscriptions, price × number, a year as 12 and a week as 84/365 of a month |
| Outstanding | What remains on unpaid invoices, by how late they are |
| Expected | What active subscriptions without a cancellation renew for in the days ahead; not promised |
| Retention | Of the customers active at the start of a month, the share still active at its end. Starts the day recording starts; the past is not guessed |
| Refunded | Successful refunds by the day of the refund, taken off *Received*. No page shows it on its own yet: Paymenter keeps the amount, not the day |
| Watched | Tracearr's rule: two minutes, or marked as watched |
| Watch time | Time played, not the title's length. Pauses are left out where the source tells them apart |
| Play | One title by one account on one server. Parts of the same play count once, as the source joins them |
| Missing | No answer, or not supported: no value and a gap in the chart. Zero only when the source answered with zero |

**Counted once.** One media server is read through one play source: Tracearr, else Tautulli; Silo from Tracearr when Tracearr
watches it, else from Silo. Two instances that report the same media server count it once.

Never added together: different currencies, or servers that answered with ones that did not. Days follow the shop's time zone
(the customer's own for My stats, if we store one), and the page says which. Every figure from another service shows when it was read.

### My stats

Exists: watch time, plays, streaks, weekdays, parts of the day, genres, devices, series, history with filters. Missing: a
calendar of the year, a free period, comparison with the period before, a filter by server on the page itself, films and
series ranked, picture quality over time. All can come from Tracearr's or Tautulli's history; picture quality only where the
source reports it. A chart is an SVG with a table beside it for screen readers and needs no library.

### Media Operations Center

One staff page that follows a title from request to playable, built on the *Media operations* page (`ArrOperations`), not beside it.

| Stage | Read from | Joined by |
| --- | --- | --- |
| Asked, approved, declined | Seerr's or Paywarr's own requests | The request's ID in its instance |
| Taken by Sonarr or Radarr | Their film or series, monitored and missing | TMDB or TVDB ID, and the instance the request was sent to |
| Downloading | Their queue: size, left, state | The queue's film or episode ID |
| Imported, or failed | Their history and queue messages | The same |
| Playable | Seerr's media status, or the media server itself | TMDB, TVDB or IMDb ID. **Never** the title |
| Needs a person | The above and health of each instance | – |

Filters: instance, stage, kind, customer, age. Actions only where the service offers them and the person may: approve,
decline, try again, search again, open in the service, open the customer. A stage no source reports is **unknown** and is
shown as that; a later stage does not prove an earlier one. Titles, customers, paths and messages here are for staff only.

### What staff can set

| Setting | Rule |
| --- | --- |
| Daily figures: on or off, which ones, how long they are kept | Off means no new rows; shortening the time says what will be removed before it is |
| How often each kind of answer is renewed | With a lowest value for each kind, so a service is not overrun |
| What customers see | The switches in Theme Studio (`media-fields.php`), extended to My stats and Watch. Off means not asked for either |

Paywarr does **not** store plays per person. That needs its own approval.

### Designs

- Prototypes come first: each redesigned page is shown in a browser, large, on computer and phone, and approved before it is built.
- Data and rules once, arrangement for each design. A design that does not draw a page gets the shared one in its own
  colours, type and shapes.
- **Every customer page can be replaced by a design**, Paywarr's own pages as well as Paymenter's. The shared view is what a
  design falls back to, never a limit.
- **Six designs** are supported: the new Paywarr Default, Meridian, Nova, Ember, Jade and Crimson. See
  [the new default and the retired designs](#the-new-default-and-the-retired-designs).
- The six get their own Home, Watch, My stats and Subscription page. That is where the work starts, not where it ends.
  Paywarr Default is drawn first and shows how each shared part is meant to be used.
- Bento, Cinema, Modern Commerce and Premium Portal get no new pages. They were removed 2026-12-26.
- One setting for movement, **Full, Calm, Off**, in place of a different one in each design. Saved choices are carried over.
  The visitor's own "reduce motion" always wins.

### The new default and the retired designs

**Paywarr Default** is a new design with a look of its own, not a new coat on Paymenter's or on today's Paywarr V2:
neutral colours with an accent the shop chooses, light and dark, for a shop, subscriptions, hosting and, when there is
any, media. It is the reference for every shared customer part.

What the code says about the designs it replaces (**Code**):

| Finding | What follows |
| --- | --- |
| `themes/paywarr` is two things: the design *Paywarr V2*, and the ground every other design is built on (`tools/build-theme-packs.sh`, its `data/`, `parts` and compiled CSS) | Only the design is replaced. The ground stays, and is no longer offered as a choice after the change. The new design is a pack of its own, so the present default is not touched before the change |
| Paymenter's `default` theme draws the pages no design has and is where `paywarr:theme-check` goes when a design is missing | Stays |
| `ThemeCheck` already moves a shop from a renamed design to its new name, and **copies** its settings | Extended for the retired designs, not a second mover. The old settings stay, so an older image finds them again |
| Settings → Theme saves every field, also those nobody changed | A value equal to the retired design's own default is not carried over; otherwise every shop would bring Cinema's black or Bento's cobalt along |
| The old designs have one set of colours, the new one two | The accent is carried over to both when it can be read there; backgrounds are not. Texts, logo, pictures, layout, menu and parts shown are carried over where the field exists. What was left out is listed for staff |
| Theme Studio keeps drafts and versions for each design in its own settings | The latest published values follow; drafts and versions of a retired design are kept, not converted |
| A design left behind in a volume, or by `install.sh`, still counts as installed, and then `ThemeCheck` moves nothing | A retired design is moved because it is retired, not because it is missing. A copy the shop has changed itself is named to staff and left alone |
| Customers do not choose a design. The visitor's *stand still* is kept in the browser under each design's name | One name for all six; the old ones are read once |
| No other design, extension or gateway uses a part of the four. The CI tests use Bento and Cinema as examples | The examples change to designs that stay |

## 4. Roadmap

Each step leaves a working shop and is one or a few pull requests. No image between steps; one Dev image at the end of a
set, when asked for.

| Step | What | Needs | Done when |
| --- | --- | --- | --- |
| **N0 Repairs** | F1 to F4 | – | A failing test first for each; a source that is down lists nobody and says so; one monthly income everywhere |
| **N1 Foundation** | One client and play source for each service; stable instance ID; stored abilities; background renewal; the four states | N0 | Same answers as before in the existing tests; two instances with the same user ID stay apart; a server that is down or slow does not delay a page; upgrade and way back tested on SQLite and MariaDB |
| **N2 Views** | Paywarr's own customer pages from PHP strings to shared views, looking the same | – | No visible change in any of the ten designs of today (pictures before and after); rights and forms tested; text overflow checked at 320 px |
| **N3 Navigation and shared parts** | The seven places, phone bar, states, one movement setting, chart parts | N2 | Every old address answers; keyboard and contrast checked; a shop without media shows nothing about media |
| **NP Prototypes** | Paywarr Default first: its look, light and dark, with front page, Home, Watch, My stats and Subscription. Then the last four in the five others, and staff Insights. In a browser with invented data. *All seven approved 2026-12-26. With it: Jade has fewer screws and less heavy metal; Crimson has no large solid red surfaces, red is an accent; Insights has a clearer order, a neutral palette, and is light and dark* | – | Done |
| **ND Paywarr Default** | The new design as a pack beside the present ones: every page in the contract, Paywarr's own pages, light and dark, Theme Studio, movement Full, Calm and Off | N2, N3, NP | Every view in the contract drawn; contrast AA in both modes with the default and with chosen accents; a shop with and without media, with hosting, and closed; 320 px and up; nothing about media in a shop without it. The present default is still the default |
| **NR Retire the old designs** | Shops on Paywarr V2, Bento, Cinema, Modern Commerce and Premium Portal move to Paywarr Default. **Afterwards**, in a pull request of its own, the four are removed with their files, tests and docs | ND | Before removal: the move tested from each of the five with untouched and with changed settings, from a volume with old files, twice in a row, and back to the older image, on SQLite and MariaDB; `docker/upgrade-test.sh` from the latest stable. After it: no reference to a retired design except in the move and the history |
| **N4 Home, Subscriptions, Support** | New pages, shared first, then the five designs | N3, NP | Every action of today is still reachable; one customer can never open another's |
| **N5 Watch** | Jellyfin and Emby resume and next up, Seerr issues, request steps | N1, N3, NP | Each part hidden without its ability; tested with fakes **and** once with a real Jellyfin |
| **N6 My stats** | As above | N1, N3, NP | Figures match the source for the same period; missing is never zero |
| **N7 Shop, checkout, billing, ways in** | Product choice, checkout, invoices, one path in | N3 | All payment and access tests unchanged and green; amounts come from Paymenter only; the open test payments done |
| **N8 Media Operations Center** | The stages above; health and missing from Sonarr and Radarr; Lidarr, Uptime Kuma, then Prowlarr and Bazarr | N1 | A request can be followed to the end or to the exact place it stopped; unknown stages say so; the same title in two instances stays apart; keys and paths never reach a customer page |
| **N9 Figures and insights** | Daily record and its settings, retention, watching, one list of what needs a person | N1, N8 | Definitions above tested, with several currencies, two sources for one server, and gaps in the data |
| **N10 Whole check** | Six designs, both databases, Chromium and WebKit, 320 px and up, speed, access | All | [Release readiness](release-readiness.md); then one Dev image after approval |

**N1, upgrade and rollback, 2026-12-26.** develop, N1, develop, N1 on one database and one cache, on SQLite and on MariaDB
11.4.9, with a simulated Tautulli. The connections, their IDs, names, switches and keys were the same after each change of
version, also after one was renamed, and one was added, in the other version. N1 has no migration. It writes one new record,
`connection-about`, which the older version leaves alone; the stable IDs were the same when N1 came back. Answers kept by one
version were read by the other. 48 pages for customers and staff opened in each of the six steps, with no error logged. **Not
covered:** real services. The upgrade from the 2.28.0 image, and back to it from the backup, passed on SQLite and MariaDB with an image
of #281 at `9faa003` that was not published (2026-12-26, run 51903449094); the image gates run it again for every image.

N2 can run beside N0 and N1. N4 to N7 can change order. N8 does not wait for the customer pages.

### N10, the whole check

| What | Result, 2026-12-26 | Kind |
| --- | --- | --- |
| Paywarr and Stats suites on everything merged together | Passed: 463 and 111 | Simulated services |
| Every design in the built image, sign-in, both databases, critical vulnerabilities | Passed | Real image, simulated services |
| Upgrade from the published 2.28.0 image, its backup opened in 2.28.0 again, and a shop moved from Paywarr V2 with five connections | Passed on SQLite and MariaDB | Real images, simulated services |
| The six supported designs at 320, 375, 390 and 430 px | Nothing covered | WebKit, not an iPhone |
| Time to answer, six pages, a small shop with no service connected | Home 109 to 122 ms, the others within 7 ms of before | Local |

**Not run:** real Plex, Emby, Jellyfin, Silo, Tracearr, Tautulli, Seerr, Sonarr, Radarr, Lidarr, Prowlarr, Bazarr or Uptime Kuma with the new pages; an iPhone; a
screen reader; a shop with many customers; real test payments in the new and changed designs. An upgraded database is not opened in 2.28.0: the way back is
the backup made before the upgrade.

**Faults found on the way**

| Issue | State |
| --- | --- |
| [#266](https://github.com/paywarr/Paywarr/issues/266) | Fixed. `PlaySources::reach()` alone decides whether a list was cut. Totals say from when they count, and staff settle a challenge that was cut. Lists that are not totals (suggestions, mails about new episodes, the first look at a customer's devices) use the newest 20,000 without saying so |
| [#267](https://github.com/paywarr/Paywarr/issues/267) | Fixed. A person is the verified customer, else the server and its own user ID, else the server and the name (`PeopleStats::person()`) |
| [#268](https://github.com/paywarr/Paywarr/issues/268) | Fixed for 2.18.0 and newer; tested against a stand-in written from its source, not a real Tautulli |
| [#269](https://github.com/paywarr/Paywarr/issues/269) | Fixed. *Monthly recurring* is the whole shop; Stats' *Monthly recurring, media* is media subscriptions without trials. One calculation, `DailyFigures::perMonth()` |
| [#270](https://github.com/paywarr/Paywarr/issues/270) | Open. One BTCPay test failure without a known cause; the test now says why when it stops (#272) |

**Removed 2026-12-26**, on the owner's word: Bento, Cinema, Modern Commerce and Premium Portal, with what only they used. A shop still on one is moved
at the next start. Paywarr V2 can still be chosen, and its folder stays: every design is built on it.

Every pull request says which checks were **real**, **simulated** or **not run**.

## 5. Risks

| Risk | How it is held down |
| --- | --- |
| Six designs times many pages: work grows without end | Paywarr Default first, then four pages of their own in the five others; a shared page always works, so the rest can come when wanted |
| A shop opens with another look after an update | The move is in the changelog before it happens, keeps the shop's own texts, pictures and accent, and can be undone with the older image |
| Moving pages out of PHP breaks a form or a right | N2 changes no behaviour and is compared picture by picture before anything is redesigned |
| Watch data reaches the wrong person | Instance ID plus the service's own user ID; tests with the same name and same ID on two servers |
| An administrator key asks for a customer's data | Only for that customer's own linked user, on the server; never an ID from the page |
| Other services change (Silo most of all) | Ask for the ability; hide the part when it is gone |
| New tables | Only added, never needed by checkout or access; upgrade and way back tested |
| Payment or access harmed by new pages | Gateway views and `AccessControl/` rules stay; the tests are not changed to fit |
| Never tried on real servers | Emby, Plex and Silo parts stay off until someone has run them once |

## 6. Decisions

Approved by the owner 2026-12-25.

| # | Decision |
| --- | --- |
| D1 | The customer experience comes before the Service Engine in the [platform roadmap](platform-roadmap.md) |
| D2 | Paywarr may keep daily totals for the shop and each server in its own table, with settings for time kept, interval, which figures and what customers see. **No** plays per person without separate approval |
| D3 | Changed the same day by D11. The four own pages are where the work starts; any design may replace any customer page. The five designs that stay keep their identities |
| D4 | The console stays optional. New staff functions work in both admins |
| D5 | Customers' Plex tokens are not stored for *Continue watching* |
| D6 | SABnzbd and qBittorrent are not connected directly; their queue comes through Sonarr and Radarr |
| D7 | The Stream design ([#219](https://github.com/paywarr/Paywarr/pull/219)) is closed, not merged. What it had alone, the member's running subscriptions with how far each has come on the front page, belongs to Home in N4; the rest is covered. Its branch `feature/theme-stream` is kept |
| D8 | Media operations becomes one center that follows a request to the end |
| D9 | `Connections` stays the only integration framework; every integration is optional and set up on its own |
| D10 | Redesigned pages are approved as browser prototypes before they are built |
| D11 | Six designs instead of ten: Paywarr Default (new), Meridian, Nova, Ember, Jade and Crimson. Bento, Cinema, Modern Commerce and Premium Portal are retired |
| D12 | Paywarr Default gets a look of its own, independent of Paymenter's. The present default stays until the new one is finished and checked |
| D13 | Shops on a retired design are moved with the settings that fit. Files, tests and docs of the old designs are removed only when the move is verified. Paymenter's own fallback stays |
| D14 | Customer navigation prototype approved 2026-12-27. Shared profile and mobile groups apply across the six designs. [Browser prototype](prototypes/customer-navigation/index.html) |
