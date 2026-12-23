# Paywarr Console: the unified admin (prototype)

Status 2026-12-23: working prototype on `feature/unified-admin`. The owner approved
the hybrid architecture, the navigation, Customer 360, the side pane and the guided
product flow. The first look (Daybook) was not approved; the choice is now between
Nocturne and Bureau. No full build before that. It is not in the image or `install.sh`, so no installation
gets it.

Paywarr Console is one administration for everything Paymenter and Paywarr do,
arranged by what staff want to do. It is an optional module
(`extensions/Others/PaywarrConsole`). Turn it off, or choose **Classic admin** in
your menu, and the admin is exactly as before.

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

How it works: `resources/filament/components/layout/index.blade.php` replaces
Filament's outer layout, and hands over to Filament's own file for the classic
admin. `Map.php` places every page. New pages reuse Paymenter's resources, forms,
tables, policies and saving; `Composer` *is* Paymenter's `CreateProduct`, in another
order. Nothing is stored twice and there are no migrations.

## Two visual directions, one prototype

Both run on the same pages, data and rules; `?look=nocturne` or `?look=bureau`
switches while the choice is open. The other one is deleted afterwards.

- **Nocturne.** An instrument at night: one floating navigation, panels lit from
  above, copper for money received and iris for money on its way. Today is a running
  total against the period before, with the expected renewals after it. A customer is
  a lit card beside their history. Related to the Eclipse customer theme by its light.
  Red Hat Display and Text.
- **Bureau.** Color does the work of borders: areas along the top with the open one
  cut into the page, and flat blocks that each mean one thing: cobalt is money, yellow
  is your turn, coral is trouble. Each day is a column, a customer a full-width band,
  integrations a directory. Archivo, wide and bold.

Both have light and dark, two densities, an own accent color, and still pages for
people who ask for less motion.

## Where everything is

Every place keeps its own access rule. A test fails when a Paywarr page has no
place; pages from other extensions appear under Integrations by themselves.

| Area | Places (existing page) |
| --- | --- |
| Today | Today (new) |
| Customers | Customers (new), Subscriptions (ServiceResource), Cancellations (ServiceCancellationResource), Provisioning (PaywarrCustomers), At risk (PaywarrAtRisk), Free access (PaywarrFree), Moved to paid (PaywarrPaid), Price changes (PaywarrPrices), All accounts (UserResource), Customer fields (CustomPropertyResource) |
| Catalog | Products (ProductResource), New product (new), Categories (CategoryResource), Options (ConfigOptionResource), Service servers (ServerResource), Libraries (PaywarrLibraries), Capacity (PaywarrCapacity), Coupons (CouponResource), Discount codes (PaywarrCodes), Campaigns (PaywarrCampaigns), Referrals (PaywarrReferrals) |
| Money | Overview (new), Invoices (InvoiceResource), Payments (InvoiceTransactionResource), Credit notes (AdjustmentNoteResource), Orders (OrderResource), Payment methods (GatewayResource), Currencies (CurrencyResource), Taxes (TaxRateResource) |
| Access | Ways in (new), Applications and seats (PaywarrShopAccess), Invitations (PaywarrInvitations), Waiting list (PaywarrWaitlist), Server users (PaywarrUsers), Streams and sharing (PaywarrSharing), Plex shares (PaywarrPlex) |
| Engage | Write to customers (PaywarrMessages), Automatic mail (PaywarrMails), Templates (NotificationTemplateResource), Mail design (PaywarrMailDesign), Recipients (PaywarrMailRecipients), Sent (PaywarrMailSent), Movie nights (PaywarrParties), Challenges (PaywarrChallenges), Event cards (SeasonsEventCards), Votes (SeasonsVotes), Effects (SeasonsEffects), Christmas calendar (SeasonsCalendar), Christmas rewards (SeasonsRewards), Christmas winners (SeasonsWinners), Theme Studio (ThemeStudio), What's new (PaywarrWhatsNew) |
| Insights | Monthly reports (PaywarrReports), Satisfaction (PaywarrSatisfaction), Most wanted (PaywarrWishes), Per customer (StatsCustomers), Per server (StatsServers), Rankings and trends (StatsTrends) |
| Support | Tickets (TicketResource), Help page (PaywarrHelp), Status page (PaywarrNotices) |
| Integrations | Integration Center (new) |
| System | Shop settings (new), Membership settings (PaywarrSettings), Team roles (RoleResource), API keys (ApiResource), Sign-in clients (OauthClientResource), Checks (PaywarrChecks), Connections (PaywarrStatus), Media operations (PaywarrMediaOperations), Scheduled jobs (CronStats), Failed jobs (FailedJobResource), Audit log (AuditResource), Mail log (EmailLogResource), Error log (ErrorLogResource), HTTP log (HttpLogResource), Extension records (ExtensionResource), Paywarr updates (PaywarrUpdates), Platform updates (Updates), Backup (PaywarrBackup), About (new) |

Pages without a menu item: the old dashboard (classic admin), Paymenter's Settings
(the same form is under Shop settings), the marketplace (classic admin only) and the
old Paywarr overview.
Paymenter hides Taxes, Credit notes and debug logs until they are in use; so does
the console.

## The Integration Center

It reads Paymenter's own records and Paywarr's settings; there is no new list to
maintain. It is arranged by use: taking payments, delivering what people buy,
connected services, and what is built in. Insights, Seasons and Theme Studio are
built-in abilities with a switch, not plugins. An unknown extension that is already
installed is listed under "Other extensions".

The marketplace is not linked anywhere in the console. Its code, the extension loader
and the installer are untouched, and the classic admin still has it.

"Turned on" means exactly that. Only **Test** says whether a service answers.

## Paymenter's name and links

Paymenter is MIT licensed. That asks for its copyright and licence text to stay with
the software; it does not ask for a line, a logo or sponsor links in the interface.
The console therefore leaves out "Powered by", Sponsor, Star and Documentation, and
**System → About** shows the versions and the full notice. The files keep their
notices, and the classic admin and the shop are unchanged. Paywarr must not suggest
that Paymenter made or endorses the console.

## Checked

On a local copy with Paymenter 1.6.1, invented data and no live connection:

- All 76 places open for an administrator, without overflow or script errors; a
  support role sees 7 and no amounts, and gets 403 on the others.
- 25 interactions in each look, including a product created from start to finish, a
  real (failed) connection test, saving settings, and going to the classic admin and
  back.
- Revenue and monthly income equal the classic dashboard's.
- axe (WCAG 2.2 AA) on the console's own pages, both looks, light and dark: two
  findings left, both in Filament's parts (an empty table link, small remove buttons).
- Pages were ready in 164–289 ms against 236–439 ms in the classic admin; own files
  94 KB against 1.6 MB.

Not checked: see the table at the end, and other browsers and a screen reader.

## Risks

- Filament's layout file and class names can change; every Paymenter upgrade needs
  the console's tests. The classic admin is the fallback.
- `Figures::outstanding()` and `monthly()` read every unpaid invoice and active
  subscription. Fine for hundreds; needs a cache or SQL sums for tens of thousands.
- Expected renewals are an estimate: they leave out cancellations, not failed
  payments or coupons that end.

## Roadmap

Each step is one or more pull requests with the classic admin beside it. The order
is by what blocks the next step.

1. **Look.** The owner chooses; the other look and its files go.
2. **Preferences on the account.** Shortcuts, density, appearance and hidden parts move
   from the browser to the person, through Paymenter's existing properties, without a
   new table. The browser keeps a copy so pages do not flash.
3. **Dashboard Studio.** Today becomes parts that can be added, moved and sized, saved
   per person, with a start chosen by the shop. Carries over the classic dashboard's
   profiles, export and import, growth, status and recent orders.
4. **One flow for creating and editing.** Editing a product in the same steps as
   creating it; then subscriptions, customers, discounts, invitations, access rules
   and payment methods. Always the existing resource underneath.
5. **Languages.** All console texts in one file per language, English and Danish
   complete, and a test that finds a missing one. This is the exception to the
   repository rule against new Danish texts, and only for the console.
6. **Accessibility.** The remaining findings in Filament's tables (empty links, small
   remove buttons), a full keyboard pass and a screen reader pass.
7. **Large shops.** Sums in SQL with a short cache instead of reading every invoice and
   subscription; checked against the amounts of today's code. Budget: a page ready
   within half a second with 20,000 customers.
8. **Packaging.** In the image and `install.sh`, off by default. Then on by default for
   new shops, and the classic look retired only when nothing here is open and the
   owner agrees.

### Before final approval

The prototype has been opened on Paymenter 1.6.1 with SQLite only. All of these must
pass first, in CI where possible:

| Check | How | Now |
| --- | --- | --- |
| Paymenter 1.6.1 | Every page, every interaction | Passed locally on SQLite |
| Paymenter 1.5.9 | The same, on the older supported image | Open |
| MariaDB | The same, and the sums compared with SQLite | Open |
| Extensions | Each bundled one on and off, and an unknown one with its own page | Partly: Theme Studio off and on |
| Permissions | A role per area, by page, by direct address and by Livewire call | Partly: one support role |
| Large data | 20,000 customers, 100,000 invoices | Open |
| Upgrade and way back | Console on, off, Paymenter upgraded, console removed | Open |

Going back is turning the module off. There is no data to convert.
