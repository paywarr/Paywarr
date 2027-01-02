# Paywarr Console: the unified admin

Status 2026-12-23: design and architecture approved by the owner; complete on
`feature/unified-admin`, to be tested on the Dev image. It is in the image and
`install.sh`, and does nothing until it is installed under **Extensions**.

Paywarr Console is one administration for everything Paymenter and Paywarr do,
arranged by what staff want to do. It is an optional module
(`extensions/Others/PaywarrConsole`). Turn it off, or choose **Classic admin** in
your menu, and the admin is exactly as before.

## Turning it on and off

- **New shop or update:** the files come with the image or `install.sh`. Nothing changes:
  the module is off until someone installs it. An update never turns it on.
- **On:** Extensions → Install Extension → **Paywarr Console** → **Install**, turn on **Enabled** and
  save. The next page you open in the admin is the console. There is nothing to migrate.
- **For yourself, back and forth:** your menu → **Classic admin**, and in the classic admin your
  menu → **Paywarr Console**. You stay on the same page where both have it, and the choice is kept on your account.
- **For everyone, classic first:** Extensions → Paywarr Console → *Staff start in* → The classic admin. It counts for
  those who have not chosen themselves.
- **Off:** disable or uninstall it under Extensions. The classic admin is back at once.
  Dashboards and preferences stay with each account, for if you turn it on again.
- **If the console itself does not open:** `/admin?shell=classic`.

## Using it

- **Today** is your dashboard. **Arrange** opens Dashboard Studio: add, move (drag or
  buttons), widen and remove parts, name dashboards, copy, export and import them.
  Parts are Paywarr's thirteen and any widget another module gives the admin. A
  dashboard file only names parts; it holds no data, and what you may not see is left out.
- **Creating and editing** works the same way for products, customers, subscriptions,
  invoices, orders, coupons, categories, options, payment methods, servers, templates
  and new tickets: steps when you create, the same sections when you edit. Add
  `?plain` to an address for Paymenter's own page.
- **Setting up the shop** starts in two places. The [Integration Center](#the-integration-center) has every service,
  media server and payment method; [Catalog Studio](#catalog-studio) has what customers buy. What is missing on the way
  (a category, a media server, an option) is added beside the page, and nothing you typed is lost.
- **Simple and Advanced** on those pages: Simple asks for what every shop needs, Advanced shows the rest. A setting
  that is already in use shows in both.
- **Search** (Ctrl or Cmd + K) finds pages by many words, and customers and records.
- **Your menu** has light or dark, density, light and motion or calm, an accent color and
  English or Danish. The accent colors main buttons, icons, links and charts; text gets a
  lighter or darker shade of it where it would not read well. They, your shortcuts and your dashboards are kept on your account.
- **Extensions → Paywarr Console** sets the start for everyone: accent, density, first
  dashboard, and whether staff start in the console.

## The decision: one panel, a replaceable shell

| | A. Restyle Filament | B. Separate frontend | C. Hybrid (chosen) |
| --- | --- | --- | --- |
| Creative freedom | Limited by Filament's layout | Full | Full for the shell and new pages; existing pages follow the design system |
| Existing functions | All | Must be rebuilt | All, from the first day |
| Permissions | Unchanged | A second enforcement layer | Unchanged |
| Extensions | Work | Need a new contract each | Work, also unknown ones |
| Paymenter upgrades | Overrides to check | API gaps to follow | One layout file and public classes to check |
| Way back | Reinstall files | Two systems to run | A switch, per person or for the shop |

What the code showed:

- **B is not realistic now.** Paymenter's admin API covers 8 of its 27 resources and
  none of Paywarr's pages. Settings of servers, gateways and products are built in
  PHP while the page runs, from each extension. A separate frontend would rebuild
  some 75 screens and their rules.
- **A second Filament panel would break access control.** `BasePolicy` and
  `User::canAccessPanel()` check for the panel `admin`, and so do event listeners in
  bundled extensions. The console therefore stays inside that panel.
- **A alone keeps the split.** The present look replaces or adds 14 PHP files inside Paymenter
  and loads 1.6 MB, and the menu still follows the two code bases.

C leaves the road to B open: sums, the queue and the integration list are separate
read-only classes (`Figures`, `Queue`, `Directory`) that an API could serve later.

How it works:

| File | Does |
| --- | --- |
| `resources/filament/` | The page layout and heading, put before Filament's own only while the console is open |
| `Map.php` | One place for every page, with the page's own access rule |
| `Guide.php`, `Guided/` | The steps. Each class *is* Paymenter's page (`extends CreateProduct`): its fields, checks, permissions and saving. Fields are placed by name; a new one lands in the last step |
| `Board.php`, `Figures.php`, `Queue.php`, `Directory.php` | Dashboards, sums, what waits, integrations. Read-only, from each resource's own query |
| `Prefs.php` | One row per person in Paymenter's `properties`, checked when written and when read |
| `Words.php`, `lang/da.json` | Languages |

There are no migrations, and nothing of the shop is stored twice.

## The look: Nocturne

An instrument at night: one floating navigation, panels lit from above, copper for money
received and iris for money on its way. It is related to the Eclipse customer theme by its
light. Red Hat Display and Text. All of it is in `public/paywarr-console/console.css`, from
tokens at the top; Filament's fields, tables, dialogs and greys use the same tokens, so
existing pages and those of other modules belong. *Calm* takes away light, shadow and
motion; people who ask their device for less motion get still pages in either.

## On a phone and a tablet

One set of rules at the end of `public/paywarr-console/console.css` ("Small screens") serves every page, also
Paymenter's own and those of other extensions. A page needs none of its own.

| | |
| --- | --- |
| The phone's edges | The page may reach them (`viewport-fit=cover`); `--c-safe-t`, `-r`, `-b` and `-l` keep what matters off the notch and the home bar. The header stays, and nothing shows under the status bar |
| The bar at the bottom | Ends the page instead of floating over it, and goes away while someone types. Its height is `--c-dock`, 0 where there is none: something of your own at the bottom goes at `bottom: var(--c-dock)` |
| Lists | A card for each record, up to 639 px (`Worded\Table::isStackedOnMobile()`). On a tablet a table scrolls and fades where it goes on |
| Filters, columns, dialogs | Sheets from the bottom; a dialog's title and buttons stay in view |
| Forms | What saves stays in reach. Fields are 16 px, or an iPhone zooms in, and buttons 44 px |
| Small things | A link, switch or checkbox that is small to look at is still 44 px to hit |
| Long texts | An explanation shows three lines and *Read more*. A chosen value too long for its field is written out under it |

`tests/console/browser.cjs` opens every place at 390 and 320 px and measures this.

## One list of how it is doing

`Admin\Standing` in the Paywarr extension is the only place that says how something is doing. The dashboard, Needs action, Health → Checks and the
Integration Center read it, and none of them works out a state of its own.

| State | When |
| --- | --- |
| Works | The last answer was good and is under two hours old |
| Look | It works, but something in the setup should be seen to |
| Fix | It does not work |
| Unknown | Never asked, cannot be asked, the test could not finish, or the answer is over two hours old |

- Unknown is grey. It is never counted as working, sends no alert, and is not in the number in the menu.
- Reading the list asks no service. The hourly run and opening Checks look at the media servers and the setup (`Standing::look()`); connections are asked
  hourly and by *Test*.
- `Admin\Probes` asks the payment methods and the mail server hourly and by *Test*. It signs in and reads; it makes, changes and sends nothing. Stripe, PayPal,
  Mollie, MoneroPay, BTCPay Server and Paywarr's crypto gateway are asked. Another extension's payment method is asked only by *Test*, and PayPal IPN cannot be
  asked, so those are unknown otherwise. A key for tests is *Look*, not *Works*. An answer says nothing any more once the settings it was given with change.
- Mail, terms, new customers, products, staff without two-step sign-in and the age of Paywarr's own backup are rows too. Whether mail arrives and whether the database
  is backed up stay unknown: nothing Paywarr can read knows. A webhook at Discord is looked up without posting; another one, and the heartbeat, say how the last
  sending went.
- *Ready to sell*, at the top of Checks, is `Standing::ready()`: six steps made from the same rows. Unknown does not count as confirmed.
- *Put off* in Needs action hides one thing until six the next morning, for that person only. It comes back at once when its state, number or text changes. Health and
  colleagues still see it.
- *Don't remind me* hides a *Look* for good, for that person only, until they take it back or its text changes. Something to *Fix* can only be put off.
- A passkey is no second step: Paymenter still signs that person in with the password alone, so the staff row says so and stays *Look*.
- A row belongs to a page, and only people who may open that page see it.
- A new check is a row in one of `Standing`'s sources, or a finding of `Paywarr::adminHealth()` with its `part`, never code on a page.
  `tests/console/standing.php` checks every state, and that all places agree.

## A customer's page

- *Paid so far* and *Paid, month by month* are the payments themselves (`Figures::paidBy()`), counted as *Received*: refunds off, account credit not counted twice, by the day of the payment.
- *Story so far* (`Person::story()`) is put together from what is stored already: subscriptions, invoices, payments, cancellations, tickets, the audit log and Paywarr's log for the
  customer (its newest 40 lines). Each source needs the right to its own page. The audit log gives the names of the fields that were changed, never their values, except a subscription's
  status. Discord keeps no log of its own, so it is there only where Paywarr's log mentions it.

## Where everything is

Ten areas, each with a few menu items. An item with several pages shows them as tabs above the page. The menu is a
view of what is there: every page keeps its class, its address, its saving and its own access rule.

- **Rights:** an item opens the first of its pages this person may open. A tab, an item or an area is there only when there
  is such a page. The number at an item is that of its pages together, in the color of the most urgent.
- **Another extension's pages** come under Settings → Extensions as tabs, by themselves.
- **On a phone** the bar has the first four areas a person has, from: Overview, Customers, Money, Media, then the rest.
  *All* lists every item, and search finds every page, also by its older words.

| Area | Items, and their tabs |
| --- | --- |
| Overview | **Dashboard** (Today). **Needs action** (Waiting): everything that waits, where the dashboard shows the first five |
| Customers | **Customers:** Customers, All accounts (UserResource), At risk. **Subscriptions:** Subscriptions (ServiceResource), Cancellations. **Access:** Access methods, Applications and seats (PaywarrShopAccess), Invitations, Waiting list. **Free access:** Free access, Moved to paid. **Support** (TicketResource) |
| Sales | **Catalog:** Catalog Studio, Products, Categories, Options. **Discount codes:** Coupons, Discount codes. **Campaigns. Referrals. Price changes** |
| Money | **Overview. Invoices. Payments. Orders. Credit notes** |
| Media | **Servers:** Server status, All servers (ServerResource), Capacity, Libraries. **Accounts:** Account setup (PaywarrCustomers), Server users, Plex shares. **Streams and sharing. Media operations. Most wanted** |
| Communication | **Messages:** Write to customers, Sent, Recipients. **Email templates:** Automatic mail, Notification texts, Mail design. **What's new. Status page. Help page** |
| Experience | **Theme Studio. Seasons. Christmas calendar:** Calendar, Rewards, Winners. **Movie nights. Challenges. Cards and votes:** Event cards, Votes |
| Insights | **The shop** (PaywarrInsights). **Explore** (PaywarrExplore). **Monthly reports. Viewing:** per customer, per server, Rankings and trends. **Satisfaction** |
| Settings | **All settings:** [one page](#all-settings), Payment methods, Currencies, Taxes. **Integrations. Team** (staff, roles). **API and sign-in:** API keys, Sign-in clients. **Customer fields. Extensions** |
| System | **Health:** Checks, Scheduled jobs, Failed jobs. **Logs:** Audit, Mail, Error, HTTP. **Updates. Backup. About** |

A new page goes in `Map::GOALS`, in an item that exists if one fits. `tests/cases/admin-console.php` fails when a Paywarr page has no
place. `tests/console/rights.php` signs in with each permission alone and compares the menu with what every page answers itself.
Sizes of text, corners and the menu's colors are tokens at the top of `console.css` (`--c-t1` to `--c-t8`, `--c-r`, `--c-r-l`, `--c-round`,
`--n-rail`, `--n-places`, `--n-nav-*`); a new rule uses them, and a test refuses the written-out values.

Pages without a menu item: the old dashboard (classic admin), Paymenter's Settings
and Membership settings (both are in [All settings](#all-settings)), the marketplace (classic admin only) and the
old Paywarr overview.
Paymenter hides Taxes, Credit notes and debug logs until they are in use; so does
the console.

## All settings

Paymenter's settings and Paywarr's are on one page, in thirteen groups. The names are plain, and the search also knows the
name a setting had before, its key and other words (`smtp`, `vat`). A hit opens the group and puts the cursor in the field;
the console's own search (Ctrl K) finds settings too. `/admin/setup?setting=mail_host` opens a field and
`/admin/setup?group=mail` a group. Membership settings leads here. The classic admin keeps its two pages.

- **One Save, and only what was changed.** A bar counts the changes that are not saved, in every group. A field nobody touched
  is not written, so two people can work at once, and an empty field elsewhere does not stop another change. If one field is
  refused, the other form is saved all the same and the page opens the field.
- **Rights are as before.** Paymenter's settings need `admin.settings.view` to be seen and `admin.settings.update` to be changed.
  Paywarr's need `admin.servers.update` or `admin.settings.update`. A person sees only the part they may open.
- **A saved password** is never sent to the browser. The field says that there is one; empty keeps it, and *Remove saved value* removes it.
- Within a group Paymenter's fields come first, then Paywarr's: they are two forms with two permissions.
- With Theme Studio on, the group Design leads there, as Paymenter's own page does.
- A setting this page does not know (from a newer Paymenter) is under Advanced with its own name. The groups are in `SettingGroups.php`.

## Getting started

`/admin/start` (a tab of *All settings*) lists what a new shop needs, in order: the basics, a media server, the first product,
payment, mail and, if wanted, Discord. The dashboard shows the same list until everything is there or the shop has its first
subscription. Nothing is ticked off by hand: each line is read from what exists (`FirstStart.php`), a line that is set up but
does not work says why in the words of [the one list](#one-list-of-how-it-is-doing), and a person sees only what they may set up.

- **One frame for every guide** (`Steps.php`): steps, *Back*, and everything on one page before the last button. The media server,
  the product, a connection, the shop and mail all use it, and each saves the way its page always has.
- **The shop and mail guides** (`/admin/start/shop`, `/admin/start/mail`) are the settings page with another face: its fields, its
  rights and its Save, so only what was changed is written. They can be used again at any time from *All settings*.
- **Mail is tried before it is saved.** The guide signs in to the server with what is typed and can send one test mail. A refused
  password, an unreachable server and a failed secure connection are told apart; the server's own words are not repeated. A saved
  password goes only to the server it was saved for.
- **A guide that is left** can be kept as a draft, seen only by the person who made it. Keys and passwords are not kept.
- A new Discord connection also asks for its rules (who may enter, what happens when somebody leaves). Afterwards they are in *All settings*.
- Payment opens Paymenter's own page for a new payment method; there is no guide for it yet.
- Until the first media server exists, Paymenter does not load the media server extension's pages. The console leaves out what leads to them.

## A payment method, tried before customers see it

*New payment method* asks for the provider, its own settings, who can pay with it, and then shows everything on one page. The fields come from the gateway itself, so a
gateway Paywarr has never heard of has the same guide.

- Stripe, PayPal, Mollie and other gateways with a test of their own are tried with what is typed, before anything is saved. BTCPay Server and Monero are tested once saved.
- **Customers, at once** is the default, as in Paymenter. **Only staff** shows it to people who may change payment methods, and to nobody else, until *Open to customers* is
  pressed. A purchase made that way is an ordinary one: the product is delivered.
- A key for tests is never offered to customers by the guide, and *Open to customers* refuses it, and a key the provider refuses.
- *Only staff* on a method customers already use is refused while somebody has saved a card or an agreement with it.
- Checks shows a method for staff only as *Look*, and can open it, also in the classic admin and with the console turned off.
- `StaffGateways` keeps which ones; `tools/paymenter-gateway-options.sh` makes both of Paymenter's lists ask it. If the list cannot be read the page fails rather than
  showing a test to customers. It is not part of a Paywarr backup. The classic admin's own form, and changing the key of a method that is open, work as before; the
  console warns when that puts a key for tests in front of customers.

## A customer's access, and who can sign in

- **The customer page** shows each media server the customer has access to: the user there, or how the invitation is doing. A new invitation and a link to choose a new
  password are sent from there, by who may change subscriptions, and are written in the customer's log. The rest (libraries, moving server, resetting a user) stays in
  Account setup, one link away. It shows what the shop has stored; it does not ask the media server, so when somebody was last seen there is not shown.
- **Settings, Team, Staff** lists everyone with a role, when they last used the shop, and whether they sign in with a password only. It holds names and mail
  addresses, so it needs both the right to see roles and the right to see accounts. Each person turns two-step sign-in on themselves.

## The Integration Center

It reads Paymenter's own records and Paywarr's settings; there is no new list to
maintain. It is arranged by use: taking payments, delivering what people buy,
connected services, and what is built in. Insights, Seasons and Theme Studio are
built-in abilities with a switch, not plugins. An unknown extension that is already
installed is listed under "Other extensions".

**Add integration** opens a gallery of every type there is. Each one is then set up the same way: where it is and its
key, a test, what the test found to choose from, what uses it, and a summary. A wrong key stops at the first step and says
what is wrong; a tick lets you go on without a test, for a service that is down.

**Several of the same.** Seerr, Sonarr, Radarr, Lidarr, Prowlarr, Bazarr, Tracearr, Tautulli and Uptime Kuma can each be connected more than once, such as a
Sonarr for 1080p and one for 4K. Each connection has its own name, address, key, settings, test, health and switch, can
be duplicated, and is deleted only after what uses it is named. One is the default; a media server or a product can use
another. Discord, staff alerts and the uptime monitor are one per shop. The Plex share audit reads the Plex media servers; it has a connection of
its own only for a Plex behind Wizarr.

**Media servers** are set up in one go: type, connection, libraries, accounts, limits, requests, products, summary. Only
what the chosen type can do is shown, and libraries and groups come from the server. What is chosen there is what new
products on it start with; each product keeps its own settings. *Update products* gives chosen products the server's
settings, also for their current customers, and says so first. With the server down its page still opens and saves.

**One place.** With the console on, these connections are not among [All settings](#all-settings), which has the rules for the whole
shop. The classic admin has no Integration Center, so there they stay in Membership settings → Connections.

### How connections are kept

`extensions/Servers/Paywarr/Connections.php`. There is no migration. The first connection of a type keeps the settings it
always had (`sonarr_url`), so an existing shop changes nothing and an older Paywarr still reads it. More are numbered
(`sonarr2_url`), as Seerr 2 and 3 always were. Names, extra connections and "turned off" are kept beside the settings, and
keys are encrypted. A connection that is off is not among the settings Paywarr reads, so everything sees a service that
is not set up. A saved key never goes to the browser: the field says that it is saved, and empty keeps it.
It goes only to the address it was saved for: a new machine or port asks for the key again, for a test and for saving, also
in the classic admin. For another extension's type that holds for a needed field whose name ends in `url`, `host` or `address`.

**What a connection is and can** is kept beside it (`connection-about`): `Connections::about($id)` has a `uid`, the version
and the abilities the last answered test saw. The number in `sonarr:2` is used again after a connection is deleted; the
`uid` never is, so anything kept about a connection is kept by that. `Connections::can($id, 'history')` is true, false or
null, and null means not known: show a part only on true, and say "cannot" only on false. A service that is down keeps
what is known; a new machine or port forgets it. Shops from before get a `uid` at the hourly check. An older Paywarr does
not read any of this.

**Another extension** adds a type of its own; it gets the gallery, the steps, the test and several connections with no
page of its own. It cannot replace Paywarr's:

```php
Event::listen('paywarr.connection-types', fn () => [
    'printer' => [
        'name' => 'Card printer', 'icon' => 'ri-printer-line', 'about' => 'Prints gift cards.',
        'several' => true,                          // more than one makes sense
        'needs' => ['printer_url', 'printer_key'],  // what must be filled in
        'fields' => [                               // Paymenter's format for settings
            ['name' => 'printer_url', 'label' => 'Address', 'type' => 'text'],
            ['name' => 'printer_key', 'label' => 'Key', 'type' => 'password', 'encrypted' => true],
        ],
        // Says what it found, or throws what is wrong. "options" become lists to choose from.
        // "version" and "can" are kept, and may be left out: name only abilities the test has seen (true) or was refused (false).
        'test' => fn (array $values): array => ['text' => 'The printer answers.', 'version' => '2.1', 'can' => ['colour' => true]],
    ],
]);
```

The marketplace is not linked anywhere in the console. Its code, the extension loader
and the installer are untouched, and the classic admin still has it.

"Turned on" means exactly that. Only **Test** says whether a service answers.

## Catalog Studio

Categories, products and options on one page, with a picture of what customers see beside it.

- **Order**: drag a category or product by its handle, also into another category, or use *Move up*, *Move down* and
  *Move to…* in its menu (a keyboard and a screen reader need no dragging). The eye shows or hides a product.
- **A product** is made in ten steps, and only the ones its type needs: basics, category and type, prices, servers and
  integrations, terms, access and limits, options, appearance, availability, summary. The type (membership, extra
  requests, gift card, free trial, free access, or something you deliver yourself) fills in what usually goes with it.
- **An option** starts with what it controls, chosen from what the integrations really read ([list](config-options.md)).
  *Add the usual choices* makes the choices, with a price to fill in for each period the products are sold in. A choice
  without a price for a period is pointed out: customers would get it for nothing there.
- **A set** is a name for options that go together. A product gets all of them at once.
- **A draft** is kept on your own account, up to ten. Pictures and keys are not kept in it.

Limits that are Paymenter's: customers see a category only when there is something to buy in it, so a category has no
switch, no icon and no access rule of its own (who may buy is set on the product, or for the whole shop); and a
category cannot be inside itself, which is refused.

Code: `Admin/Pages/Catalog.php`, `Shelves.php` (order), `OptionSets.php`, `Drafts.php` and `Guided/ProductSteps.php`,
`OptionSteps.php`, `CategorySteps.php`. Every guided page extends Paymenter's page and saves the way that does.
`Servers/Paywarr/ProductKinds.php` and `MediaServers.php` know what a product and a server can do.

## Paymenter's name and links

Paymenter is MIT licensed. That asks for its copyright and licence text to stay with
the software; it does not ask for a line, a logo or sponsor links in the interface.
The console therefore leaves out "Powered by", Sponsor, Star and Documentation, and
**System → About** shows the versions and the full notice. The files keep their
notices, and the classic admin and the shop are unchanged. Paywarr must not suggest
that Paymenter made or endorses the console.

## Languages

English and Danish; each person chooses in their own menu. The console's own words, and the
labels, buttons, columns, help texts, choices, status words, empty states, notices and dialogs of
Paymenter's and Paywarr's existing pages, all go through one list, `lang/da.json`. What Filament
itself has in English only is filled in from the same list. The shop never loads it.

A sentence with a number or a quoted name has one line with `#` for each, in the same order:
`"Server # needs a connection"`. A test fails when a word of the console is missing in Danish, or
when a line loses a placeholder.

**Stays as written:** what people typed (product names, custom fields, mail texts, the Christmas
calendar's greetings), names of services, API and log contents, and a few lines in Paymenter's own
update page.

## Checked

On local copies with invented data, without Docker and without any live connection. Paymenter 1.5.9 was
dropped on 2026-12-25, after these checks; CI opens the console in the pinned version only.

| Check | Result |
| --- | --- |
| Paymenter 1.5.9 and 1.6.1, each on SQLite and MariaDB 11.4 | All places open, 40 interactions in each, no errors in the log |
| Amounts | Open, monthly and received sums equal Paymenter's own models in all four, also in the large shop |
| Permissions | Six accounts on every page and form, on 1.5.9/SQLite and 1.6.1/MariaDB: the console answers as the classic admin does. Switching and testing integrations is refused without permission |
| Extensions | Five combinations on both versions, with Affiliates, Announcements, Discord notifications and an unknown module with its own page |
| Upgrade | A 1.5.9 database with a personal dashboard, opened on 1.6.1: dashboard kept, sums right |
| Way back | Module off, files removed while on, classic admin chosen: the classic admin works each time |
| Large shop | 20,000 customers, 18,000 subscriptions, 100,000 invoices, see below |
| Browsers | Chromium, Firefox 132 and WebKit 18.2 (Safari's engine): the 40 interactions, and every place at 1440, 768 and 375 without overflow |
| Keyboard | In all three: skip link, every stop visible with a ring, menus and search open, close with Escape and give the focus back, a page change moves the focus to the new page |
| Screen reader | The accessibility tree: one main heading and landmarks, names on every control, figures and charts as text. Not listened to with a real screen reader |
| Accessibility | axe (WCAG 2.2 AA), light and dark, on the console's pages, forms and a sample of existing ones; widths 1440, 1100, 768 and 375 |
| Static analysis | PHPStan level 5, no findings in the console |

**Large shop**, time until the page is ready: Today 0.24–0.26 s, Customers 0.32–0.50 s, a
customer 0.16–0.21 s, Money 0.23–0.34 s. The badge for
*Streams and sharing*, read every five minutes, takes 0.02–0.19 s (it was 1.8–2.7 s) with the same
result. Sums over the whole shop may be up to 30 seconds old.

`tests/console/` repeats the core of this in CI on both versions and databases, and
`tests/cases/admin-console.php` guards places, steps, dashboards and Danish. `tests/console/setup.cjs` sets a shop up
from nothing: two Sonarrs, a media server, a product with what it lacks, an option, the order of the shop and a set.

Phones, 2026-12-25: every place at 320, 375, 390, 430, 768 and 1440 px in Chromium without overflow, and
the phone rules, Theme Studio, Seasons and the switch between the two admins also in WebKit. Every place opens in WebKit
as a phone in under a second. Before, the product page, categories and Paywarr's settings froze there: something hidden in
them was wider than the screen, and WebKit laid the page out again and again. `.c-main` clips its sides on small screens
for that; keep it.

Not checked: a real screen reader, Safari on a real Mac or iPhone, and real staff in a real shop.

## Risks

- Filament's layout, heading and class names can change. Every new Paymenter version needs
  the console tests before it is approved; the classic admin is the fallback.
- A guided page inherits Paymenter's page. Should a version not have it, that kind of record
  is created and edited on Paymenter's own page again.
- Expected renewals are an estimate: each subscription as often as it falls due in the period, at today's price. They leave out cancellations, not failed payments or
  coupons that end.

## Roadmap

1. Done: look, preferences on the account, Dashboard Studio, creating and editing, Danish,
   accessibility, large shops, packaging (switched off).
2. A test shop on the Dev image.
3. On by default for new shops. The classic look is retired only when the owner agrees.

Going back is turning the module off. There is no data to convert; the preferences stay in
`properties` under `paywarr-console` until the person is deleted.
