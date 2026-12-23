# Paywarr Console: the unified admin (prototype)

Status 2026-12-23: working prototype on `feature/unified-admin`, waiting for the
owner's decision. It is not in the image or `install.sh`, so no installation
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

## Three visual directions

- **Control room:** dark, dense, three panes, every action a key. Fast for
  specialists, hard for a shop owner who visits twice a week.
- **Map:** the business as connected objects. Memorable, but slow for daily work and
  weak on a phone.
- **Daybook (built):** opens with a sentence about the day, a line of money received
  and money on its way, and what waits for a person. Deep green, mint and apricot;
  Schibsted Grotesk. Light and dark, roomy and compact, own accent color.

It borrows the best of the others: keys and search from the first, the side pane
that keeps your place from the second.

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
| Integrations | Integration Center (new), Module settings (ExtensionResource) |
| System | Shop settings (new), Membership settings (PaywarrSettings), Team roles (RoleResource), API keys (ApiResource), Sign-in clients (OauthClientResource), Checks (PaywarrChecks), Connections (PaywarrStatus), Media operations (PaywarrMediaOperations), Scheduled jobs (CronStats), Failed jobs (FailedJobResource), Audit log (AuditResource), Mail log (EmailLogResource), Error log (ErrorLogResource), HTTP log (HttpLogResource), Paywarr updates (PaywarrUpdates), Platform updates (Updates), Backup (PaywarrBackup) |

Pages without a menu item: the old dashboard (classic admin), Paymenter's Settings
(the same form is under Shop settings), the marketplace (linked at the bottom of the
Integration Center, so its installer stays reachable) and the old Paywarr overview.
Paymenter hides Taxes, Credit notes and debug logs until they are in use; so does
the console.

### Not in the console yet

These work in the classic admin and must be rebuilt or deliberately dropped before
it can become the only one:

- Dashboard Studio: moving widgets, profiles, export and import, and the charts for
  growth, status and recent orders. Today can hide parts, per browser.
- Shortcuts, density and hidden parts are kept in the browser, not on the account.
- One flow for customers, subscriptions, discounts, invitations and payment methods,
  as for products. Editing a product still uses the old form.
- Danish and other translations of the console's own words.

## The Integration Center

It reads Paymenter's own records and Paywarr's settings; there is no new list to
maintain. Payments, delivery, connections and modules get the same card: what it
does, its state, a test where the integration has one, its settings, and a switch
for modules. Third-party extensions are listed and marked as such. The marketplace
is out of sight in the console only: its code, loader and installer are untouched,
and a future Paywarr catalog could feed the same page.

## Checked

On a local copy with Paymenter 1.6.1, invented data and no live connection:

- All 75 places open for an administrator, without overflow or script errors; a
  support role sees 7 and no amounts, and gets 403 on the others.
- 23 interactions, including a product created from start to finish, a real (failed)
  connection test, saving settings, and going to the classic admin and back.
- Revenue and monthly income equal the classic dashboard's.
- axe (WCAG 2.2 AA) at 1440 px: nothing from the console itself; 7 findings in
  Filament's tables and existing pages.
- Pages were ready in 164–289 ms against 236–439 ms in the classic admin; own files
  94 KB against 1.6 MB.

Not checked: Paymenter 1.5.9, MariaDB, large shops, other browsers, a screen reader.

## Risks

- Filament's layout file and class names can change; every Paymenter upgrade needs
  the console's tests. The classic admin is the fallback.
- `Figures::outstanding()` and `monthly()` read every unpaid invoice and active
  subscription. Fine for hundreds; needs a cache or SQL sums for tens of thousands.
- Expected renewals are an estimate: they leave out cancellations, not failed
  payments or coupons that end.

## Bringing it in

1. Off by default in the image; the owner turns it on in a test shop.
2. Fill the gaps above, one area at a time, with the classic admin beside it.
3. On by default for new shops; existing shops choose.
4. Retire the old look only when nothing is listed under "Not in the console yet"
   and the owner agrees.

Going back is turning the module off. There is no data to convert.
