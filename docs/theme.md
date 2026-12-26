# Paywarr Theme and Paywarr Admin Theme

The Docker image includes **Paywarr Theme** and nine optional customer designs
for the shop and client area, plus **Paywarr Admin Theme** for staff. Nothing is
mounted or installed by hand, and both stay through restarts and image
updates. `install.sh` installs them too, for an install without Docker.

## Choose a customer design

Open **Admin → Settings → Theme**, choose the directory name below and save.
Reopen the Theme tab to configure that design's colors, logo display and home
page options. Paymenter keeps those settings per theme. The choice applies to
the entire storefront and member area.

**Retired:** Paywarr V2, Premium Portal, Cinema, Bento and Modern Commerce. A shop on one of them gets Paywarr Default at
the first start with this version. Its texts, logo, pictures, layout, menu, parts and accent come along, and it opens in
dark as before; its other colors do not, because the new design has a light and a dark set. If the shop had already set up
Paywarr Default, that is used as it is. Nothing of the old design is deleted: choose it again and it looks as it did, and
the shop is not moved a second time. A later version removes the five; a shop that still uses one is then moved for good.
An older image does not have Paywarr Default if it is from before that design: it shows Paymenter's own theme until you
choose the old one again.

| Design | Directory in the selector | Dashboard layout |
| --- | --- | --- |
| Paywarr Default (new) | `paywarr-default` | Every subscription on one calendar, whatever it is; with media servers also what to go on watching, servers, requests and the last 30 days; then billing and support |
| Paywarr V2 | `paywarr` | Member activity followed by the account overview |
| Premium Portal | `paywarr-premium-portal` | Membership activity with an account rail on wide screens |
| Cinema | `paywarr-cinema` | Wide media shelves, larger artwork and a separate account section |
| Bento | `paywarr-bento` | Compact summary tiles and a responsive board of member tasks |
| Modern Commerce | `paywarr-modern-commerce` | Billing and services first, followed by member activity |
| Meridian | `paywarr-meridian` | A dial of the days ahead with a ring for each service, then member activity, billing and the latest conversation |
| Nova | `paywarr-nova` | A river with a column for each day, each service as a stream that runs dry until it is paid again, payments month by month, billing and support |
| Ember | `paywarr-ember` | A wallet with a card for each service, punched for each day used, then member activity, billing and support |
| Jade | `paywarr-jade` | A rack with a unit for each service: a gauge for the days left, its servers and the ways in, then billing and support |
| Crimson | `paywarr-crimson` | The chosen subscription in front of a rack of the others, with its servers and ways in, then what to continue watching, the month, requests and what comes soon; an ordinary shop has its renewals, payments and support there |

Paywarr Default is for any trade: hosting, game servers, mail, memberships, media or ordinary goods. It is neutral, with one
accent you choose, in light and in dark. **Light or dark** sets what is shown first, and visitors can switch unless you turn
that off. **Member's Home** shows, hides and orders its parts. A shop without media servers sees nothing about media.
**Movement** is *Full*, *Calm* or *Off*. It does not replace the design a shop uses now.

Meridian is for any kind of membership or subscription shop: its own texts and
drawings name no trade (texts from extensions stay theirs). Its signature is a
ring of light, used only on the dashboard's renewal dial, the front page, the
closed shop's welcome and the crypto payment's status. **Light and eclipse
effects** sets how much of it is shown: *Full*, *Calm* (no rings behind pages, no
grain) or *Off* (plain surfaces). Colors, logo, pictures, layout and the shared
motion switch work as in the other designs, and a light background color gives a
light design. Movement stops for visitors who ask their device for less motion.

On Home the ring is a dial of the days ahead, with an arc for each service that ends at its renewal; the pointer or the
arrow keys read it day by day. A service's own page shows its paid period the same way. In a shop with media servers the
started titles stand under it as discs, in shadow as far as they are seen, requests cross a line for each step, and the
last 30 evenings are moons.

Nova is slate blue with ice blue, turquoise and northern light, and always dark:
its background colors must stay below 41 % lightness. It names no trade and
brings no pictures; pictures the shop uploads are still shown. Time runs from
left to right everywhere: Home is a river of days, from last week to four weeks ahead, and
what was paid, renews, ends or stops stands on its day. Each service is a stream as wide as there is time left of what is
paid; on its own page the stream is read day by day. It only reads the shop's own dates and changes nothing. On the shop
pages the chosen subscription opens beside the others.

In a shop with media servers what was seen and what comes stand on their days in the river too. The title to go on with has
its strand as long as it is seen, and a request is a channel with a lock for each step.

Members have the *deck* at the bottom of the screen: their pages, everything
else under **More**, and the next step, such as an unpaid invoice or the next
renewal. On a phone the page ends above it, it gives a row back while the
visitor scrolls down, and it is gone while something is being typed.

On the Bitcoin and Monero pages a strand of light is lit as the confirmations
come in, and northern light rises when the payment is recorded. It draws the
status and count on the page and has none of its own. The group **Light and
movement** has:

| Field | Values |
| --- | --- |
| Movement | *Full*, *Calm* (short, and the light stands still) or *Off* |
| Amount of northern light | *None*, *A little*, *Normal* or *A lot* |
| Light behind the pages, line between pages, light under the pointer, moving strands | Each on or off by itself |

Visitors can stop the movement themselves with **Stop movement** at the bottom of
every page, and nothing moves for those who ask their device for less motion.
Without JavaScript the same pages stand still. The Christmas calendar keeps its
own look in Nova.

Ember is warm charcoal lit from above, and always dark like Nova. It names no
trade, needs no pictures and has none of its own: a product without a picture
gets its first letter on one of four metals, the same one everywhere. Champagne
marks what a customer can do or has chosen, copper what is under way; both are
the shop's own colors under **Colors**. Members have the main pages in a rail
(a dock on phones), the rest under **More** and in the menu, and **Find a page**
with Ctrl + K or Cmd + K.

Home is a wallet with a card for each service. The open one has a hole punched for each day used and a ring for each that
is left; on the service's own page the days are read one by one. In a shop with media servers each started title is a
ticket with what is left of it on the stub, a request gets a stamp for each step, and four weeks glow as coals, each
evening as hot as much was watched.

The group **Light and movement** has:

| Field | Values |
| --- | --- |
| Movement | *Full*, *Calm* (short fades, still light) or *Off* |
| Amount of light behind the pages | *None*, *A little* or *Warm* |
| Light of the pointer, sliding pages, the payment's finish | Each on or off by itself |

In a shop without media plans the questions on the front page are neutral ones.
Without JavaScript every page, plan, invoice and payment address can still be
read, and links work; signing in, ordering, paying and writing need it, as in
any Paymenter theme.

On a Bitcoin or Monero payment Ember draws a block for each confirmation the
page reports, and a metal pass when the page says that the payment is recorded.
It only draws what the gateway's own page shows; without JavaScript the
gateway's own status and progress bar stand there. Visitors can stop the
movement with **Stop movement**, as in Nova.

Jade is graphite and coal grey, with little metal and a thin green light, and always
dark: its background colors must stay at or below 30 % lightness. Green marks only what is
chosen, pressed or running. It names no trade and has no pictures of its own;
pictures the shop uploads are still shown. Home is a rack with a unit for each service: a gauge for the days that are
left, its servers and the ways in. On its own page a slider reads each day of the period. Subscriptions stand as blades
in one rack, and the chosen one slides out. Streams and extra users are measured only where the shop sells them.

In a shop with media servers the started titles have one deck, and a request is a row of lamps, one for each step.

The group **Metal and movement** has:

| Field | Values |
| --- | --- |
| Movement | *Full*, *Calm* (short fades) or *Off* |
| Surface of the metal | *Brushed*, *Smooth* or *Flat* |
| Green light in the seams, light on the edges, moving plates between pages, the payment's finish | Each on or off by itself |

On a Bitcoin or Monero payment Jade draws a lock with one bolt for each
confirmation the gateway asks for: one, two, six, ten or another number. Both
numbers are read from the gateway's own page, which gets them from the server. If
the page gives no count, the lock has no number. When the page says that the
payment is recorded, the lock opens once across the window; a click, Escape or
six seconds close it. Without JavaScript the gateway's own status and progress
bar stand there. Visitors can stop the movement with **Stop movement**.

Crimson is graphite and white with one red, and always dark: its background colors must stay at or below 30 % lightness.
It is made for media servers: the subscription in front shows its servers, how many can watch at once and the way in, and
what comes after the page is what to continue, what plays, the month, series, requests and what comes soon. Each part
is there only when the shop's integrations give it ([Media experience](media-experience.md)); a shop
that sells something else has a complete dashboard without them. White is what the customer has, red what is under way.
Red is never text, so another accent keeps every word readable. The group **Light and movement** has:

| Field | Values |
| --- | --- |
| Movement | *Full*, *Calm* (short fades) or *Off* |
| Depth | *Layers of slabs*, *One layer* or *Flat* |
| Strength of the light | *None*, *Soft*, *Normal* or *Strong* |
| Width of headings | *Narrow*, *Normal* or *Wide* |
| Light on the edges, pages coming forward, the gate opening at a payment | Each on or off by itself |

On a Bitcoin or Monero payment Crimson draws a gate with one door for each confirmation the gateway asks for. Both
numbers are read from the gateway's own page. If the page gives no count, the gate stands ajar without a number. When the page
says that the payment is recorded, the gate opens once across the window; a click, Escape or six seconds close it.
Without JavaScript the gateway's own status and progress bar stand there.

Each design starts with the site's Paywarr color defaults and uses the same
native screens for checkout, account access and support. Calendar content and
media cards continue to come from enabled extensions. Select the previous
theme in the same dropdown to switch back.

Docker and `install.sh` assemble bundled packs from `theme-packs/`. Each pack
owns its pages, stylesheet and Paymenter metadata, as described in
[the contract for customer designs](theme-contract.md). The packaging step lays
them over the common Paywarr views and writes a real manifest for the
content-hashed stylesheet and, where a design has one, its script. All packs use the installed `paywarr`
base assets and settings schema. Keep that base alongside a pack when moving
it to another installation.

[Theme Studio](theme-studio.md) is an optional extension for changing a
design's fields in a draft.

## Paywarr Theme (the shop)

A dark theme with a graphite and blue look (`themes/paywarr`, with its built
files in `public/paywarr`). Select it under **Admin → Settings → Theme →
`paywarr` → Save**.

It builds on Paymenter's default theme: a page that is not in
`themes/paywarr/views` comes from the default theme, with the Paywarr look
from the stylesheet. The theme's own pages:

- **Front page:** the headline with moving light, a card for signing in (or
  Open and the dashboard, for customers), "How to get started", the
  subscriptions as price cards (price, media servers, screens, requests,
  extra users, trial, Most popular; from Paywarr), "Watch anywhere" with the
  apps, and short answers. Cards tilt and light up under the pointer and the
  sections slide in; nothing moves when the device asks for less motion.
- **Shop:** the category page, the product page, the checkout and the cart.
- **Client area:** the dashboard (Paywarr's customer home on top, the
  account compact below; the logo opens it for signed-in customers), services, invoices, tickets and the account page, with the
  member card in the side menu.
- **Sign-in pages:** sign in and register. The register page has the
  `auth.register` hook for "Create an account with Discord", and the front
  page hides the subscriptions while the shop is closed to non-members.
- **Font:** Space Grotesk, served from your own server.
- **Logo:** a neutral play mark until you upload your own under
  **Settings → General**.

### Settings

Under **Admin → Settings → Theme**, with Paywarr selected:

- **Front page texts:** label, headline, text (Markdown) and button. Empty =
  the default text in the visitor's language. The shop's name in the headline
  gets the accent gradient.
- **"How to get started"** can be turned off.
- **Moving light in the background** can be turned off.
- **Colours:** the accent, text, borders and backgrounds. The default is
  graphite with a blue accent.

### Colours from an earlier version

Earlier versions had a violet-to-pink accent. When the container starts (or
`php artisan paywarr:theme-check` runs), a saved colour that is exactly one
of those old defaults is removed, so the new default shows. A colour you chose
yourself is kept.

### Moving from WaffleHub

A shop that chose the WaffleHub theme is switched to the Paywarr theme when
the container starts, with its texts and colours. Upload a logo under
Settings → General.

### Customer dashboard styling for native themes

Paywarr does not need a second theme engine. Continue selecting the active
theme under Paymenter's **Settings → Theme**; each theme owns its own
`theme.php`, views and assets. Keep the existing Paymenter routes, Livewire
components, access guards and Paywarr hooks, especially
`pages.dashboard.paywarr` / `pages.dashboard` and `paywarr.dashboard.cards`.
The last hook lets extensions such as Paywarr Stats add their own cards.
Keep the existing lazy loading of the customer-only dashboard data.

The dashboard extension supplies a small neutral layout with CSS custom
properties. A native theme can set these in its own stylesheet or colors
view, without copying business logic or modifying Paymenter core:

| Variables | Purpose |
| --- | --- |
| `--pw-dash-grid-template`, `--pw-dash-grid-gap` | Responsive dashboard grid, including lazily loaded cards |
| `--pw-dash-card-radius`, `--pw-dash-card-padding`, `--pw-dash-card-border`, `--pw-dash-card-gap`, `--pw-dash-card-title-size` | Paywarr customer cards |
| `--pw-dash-watch-background` | Watch-card background |
| `--pw-dash-shortcut-template`, `--pw-dash-shortcut-gap`, `--pw-dash-shortcut-radius`, `--pw-dash-shortcut-padding` | Quick links |
| `--pw-dash-shortcut-border`, `--pw-dash-shortcut-transition`, `--pw-dash-shortcut-hover-border`, `--pw-dash-shortcut-hover-transform` | Quick-link decoration (motion is disabled for reduced-motion users) |
| `--pw-dash-action-radius`, `--pw-dash-action-padding` | Customer action notices |

Paymenter's existing `--color-*` tokens supply semantic status and accent
colors. No theme-specific palettes are needed in the dashboard PHP. Paywarr
V2 declares its existing card shape and hover decoration in
`themes/paywarr/views/layouts/colors.blade.php`; other themes inherit the
neutral defaults. CSS variables are a presentation contract, not a way to
change membership, payment or media-server access.

## Paywarr Admin Theme

The admin's dashboard becomes a **Control Center** with Dashboard Studio:
widgets you can move and resize (Gridstack), charts (ECharts), motion and
icons, the business figures and, for staff who may see services, the
Paywarr cards. The lists of invoices, orders, products, services, tickets
and users get tabs. Permissions are Paymenter's own: a widget or tab shows
only what the signed-in staff member may see. The admin is always dark with
the theme (the light/dark switch is hidden), so dialogs and pages match.

What is in the image:

| Path | What it is |
| --- | --- |
| `public/paywarr-admin/` | The admin stylesheet and scripts, and `vendor/` with the libraries (Gridstack 11.3.0, Motion 12.23.24, ECharts 5.6.0, Lucide 0.468.0), their licences and `SHA256SUMS` |
| `admin-theme/overrides/` | The Paymenter files the admin theme replaces: the dashboard page, its overview widget and view, and the list pages with tabs |
| `admin-theme/originals.sha256` | The SHA-256 of each of those files in Paymenter v1.5.9 |
| `tools/paywarr-admin-theme.sh` | Installs the above into Paymenter |
| `extensions/Servers/Paywarr/Admin/AdminTheme.php` | Puts the stylesheet and scripts in the admin's `<head>` |

`tools/paywarr-admin-theme.sh` checks the libraries against `SHA256SUMS`, and
replaces a Paymenter file only when it is Paymenter's own v1.5.9 file or
already the admin theme's. A file that was changed some other way is kept,
and the image build stops, so a newer Paymenter is never overwritten
blindly. It also adds one line to Paymenter's admin panel that loads the
files, also before the first Paywarr server exists.

The files are loaded with `?v=` and the first 12 characters of their SHA-256,
so a browser fetches them again only when their content changed.

## Changing the stylesheet

The theme's stylesheets (`css/app.css` and `css/v2.css`) are prebuilt against
Paymenter **v1.5.9**, with a content hash in their names. After a change,
rebuild them in a Paymenter checkout with the theme in `themes/paywarr`
(Node 22):

```bash
npm ci && npm run build paywarr
```

and copy `public/paywarr` back. The theme uses the default theme's JavaScript
(`public/default`), which a normal install has.

[← Paywarr](../README.md)
