# The contract for customer designs

A customer design in `theme-packs/` is a native Paymenter theme with its own
version of every customer page. This page describes what a design brings, what
it shares with the others, and what happens when something is missing.

## Supported designs

Six designs are supported from the [Next Experience](next-experience.md#the-new-default-and-the-retired-designs) on: Paywarr Default, Meridian, Nova, Ember, Jade
and Crimson. Paywarr Default is the reference for how a design uses each shared part. Paywarr V2 is
retired: shops on it [move](theme.md) at the first start, it can still be chosen, and it gets nothing new. Bento, Cinema, Modern Commerce and
Premium Portal are removed.

## Audit of the customer pages

Read from Paymenter v1.5.9's routes, its default theme and Paywarr's extensions.

| Area | Pages | Who renders it | In a design |
| --- | --- | --- | --- |
| Landing | `/` | `home`, hooks `pages.home.top` and `pages.home` | Own view |
| Catalog | `/products/{category}`, `/products/{category}/{product}` | `products/index`, `products/show` | Own views |
| Order | `…/checkout`, `/cart` | `products/checkout`, `cart` | Own views around shared forms |
| Sign-in | `/login`, `/register` | `auth/login`, `auth/register` | Own views around shared forms |
| Sign-in, less used | `/2fa`, `/email/verify` | `theme-packs/common` (`auth/2fa`, `auth/verify-email`) | One view for every design, in its frame |
| A new password | `/password/*` | Paymenter's default theme | Its page in the design's frame |
| Member | `/dashboard`, `/services`, `/services/{id}` | `dashboard/*`, `services/*`, hooks `pages.dashboard.paywarr`, `pages.dashboard`, `paywarr.dashboard.cards` | Own views |
| Another plan | `/services/{id}/upgrade` | `theme-packs/common` (`services/upgrade`) | One view for every design, in its frame |
| Billing | `/invoices`, `/invoices/{id}` | `invoices/*` | Own views around shared payment parts |
| Support | `/tickets`, `/tickets/create`, `/tickets/{id}` | `tickets/*` | Own views around shared forms |
| Account | `/account` | `client/account/index` | Own view around the shared form |
| Account, more | `/account/security`, `credits`, `payment-methods`, `notifications` | `theme-packs/common` (`client/account/*`), built of `.pw-set` | One view for every design, in its frame |
| Closed shop | `/shop-access` and Premium Access | Paywarr (`wizarr::client.*`) | The design's private navigation, shell and styles |
| Extensions | Stats, Christmas calendar, requests, help, What's new, MoneroPay, BTCPay | The extension, in the design's layout | The design's shell, colors and `--pw-dash-*` variables |
| Errors | 404, 500 | Paymenter's default theme | The design's shell and styles |

Before this contract the four designs had their own stylesheet and dashboard
arrangement; every other page was the Paywarr theme's.

## What a design brings

```
theme-packs/paywarr-<name>/
  theme.php         name, its own default colors, and "contract" => 1
  appearance.css    its whole look
  fonts/            optional; next to the stylesheet, so url(name.woff2)
  art/              optional; pictures, in the same place as the fonts
  script.js         optional; light and movement only, see below
  views/            its pages, with the same paths as in a Paymenter theme
```

`theme-packs/contract.php` lists the views a design with `contract` 1 must have
and the parts each must contain. `tests/cases/theme-contract.php` checks it.

A view **arranges**. It may not act, ask the database or decide: no
`wire:click`, no queries, no scripts. Those are in:

- **Parts** (`themes/paywarr/views/parts/`): forms, buttons and payment, with
  their Livewire calls. `@include('parts.checkout.submit')`.
  `parts.shop.compare` belongs at the end of a category, `parts.ticket.first` above the
  ticket form. A design with a bar at the bottom of a phone gives its height as
  `--pw-dock` on `body`, so the running total stays above it.
- **Data** (`themes/paywarr/data/`): a product's price and features, the front
  page's texts, the menu's sections, the rows of a list.
- **Hooks**: the places other extensions fill. A design keeps all of them.

A design may bring one `script.js`. It is served from the shop itself with a
hash in its name, and only when the design is selected. It may move and light
what is on the page, nothing else: no requests, no Livewire calls, no form
fields, no HTML from strings, no decision about payment or access. Every page
must work and read the same without it. It is loaded once and must survive
`wire:navigate`: set a page up on `livewire:navigated`, let go of it on
`livewire:navigating`. It must obey `prefers-reduced-motion`.
`tests/cases/theme-contract.php` checks what a test can.

Only the way a script and its pictures reach the page is shared:
`theme-packs/common/views/layouts/pack-styles.blade.php`,
`tools/build-theme-packs.sh` and the rules above. The light, the movement and
the payment drawing belong to each design, under its own class prefix (`nv-`,
`em-`). A design with a script can therefore be redrawn or left out without
touching another; a test checks that none of them leans on another.

Pictures and fonts need a license that allows them in a public image. Keep the
license text beside them, or the program that made them in `tools/`.

A page starts with an ordinary element, not a condition: Livewire attaches the
page to its first element.

So a fix in payment or access is made once and reaches every design.

## Kept in step with Paymenter

These parts are written from Paymenter's own views. When `PAYMENTER_VERSION` changes, compare them again. Written for 1.6.3; what differs on purpose:

| Ours | Paymenter's | Differs |
| --- | --- | --- |
| `parts/auth/login`, `parts/auth/passkey` | `auth/login` | Discord only: the passkey is under the password way. Script, routes and limits (6 a minute per address) are Paymenter's |
| `parts/ticket/form`, `reply`, `errors` | `tickets/create`, `tickets/show` | The message is under the editor, not under the form, and focus goes to the first wrong field. The service list has no label in parentheses |
| `parts/invoice/totals`, `notes`, `transactions` | `invoices/show` | Nothing |
| `services/cancel` | `services/cancel` | The choice shows the day access ends and what follows, instead of a list. Fields, rules and the question are Paymenter's |
| `components/form/input`, `textarea`, `select`, `checkbox` | the same | What is wrong is tied to its field. A password can be shown, says what it has to be and names itself to a password manager |
| `components/notification` | `components/notification` | As wide as a phone, read aloud, over an open window. It also puts the cursor in the first wrong field of a form that was sent |
| `components/notifications` | `components/notifications` | The bell has a name |
| `components/modal` | `components/modal` | A dialog for keyboard and screen readers; the cross has a name |

`docker/customer-journey-test.cjs` opens them in every design.

## Fallback

A view is looked up in the design, then `theme-packs/common/views`, then
`themes/paywarr/views`, then Paymenter's `themes/default`. The first three are
laid over each other when the image is built or `install.sh` runs; the last is
Paymenter's own. A design that leaves a page out, or a new page in a later
Paymenter, still shows a working page. A design without `contract` in its
`theme.php` is allowed; it is then not checked for completeness.

`themes/paywarr` must be installed next to a design.

## Light and dark

A design has one scheme. The lightness of its "Background - Color" field
decides which, so changing the colors under Settings → Theme or in Theme Studio
changes the form controls, status colors and Paymenter's own pages with it.

A design may be both. Its `theme.php` then has `$theme['modes'] = true;`, a second set of color fields named `dark-*` beside
the `night-*` ones, a field `mode` (`device`, `light` or `dark`: what is shown first) and `mode_visitor` (may visitors switch).
`layouts/colors` prints both sets, `.dark` on `<html>` says which counts, and `<x-theme-toggle />`, already in the shared menu,
shows the switch. The visitor's choice is one word in a cookie, `pw_mode`, on their own device; nothing is stored in the shop.
An empty `dark-primary` is the light accent. The accent, and the text on it, are made light or dark enough to read
when they are printed (`data/readable.php`), so a shop's own accent works in both.

### Chart colors

`layouts/colors` prints `--color-chart-1` to `--color-chart-4` as HSL triplets, like the other colors, from the fields `night-chart-1` to `-4`
(and `dark-chart-*`). A design sets its own defaults for them in `theme.php`. What draws a chart writes `hsl(var(--color-chart-1, var(--color-primary)))`
and never a color of its own:

- One series uses the first color. More take them in this order; the color belongs to the thing it shows, not to its place in a list.
- A color that cannot be seen on a panel (3:1) is made lighter or darker when it is printed (`data/charts.php`), so changing the panels never stops a design from being published.
- A shop that changed its accent gets that as the first color until it chooses another.
- New defaults must be told apart by the color blind side by side. A test checks only that they differ and can be seen.

The admin has the same four as `--pw-chart-1` to `-4`, complete colors, in `console.css`; the classic admin falls back to the panel's own.

## Places in the menu

`data/places.php` sorts every link a customer has, from Paymenter and from extensions, under the few places people look
for: Home, Watch, My stats, Subscriptions, Billing, Support and Shop. A place without a page is not there, so a shop
without media servers has no Watch. An extension can say where its link belongs with `'paywarr_place' => 'support'`; links
no place knows are in `$rest`, and a design puts them under "More". `$dock` has at most four places for a bar on a phone.
Mark the menu with `data-pw-places`. `<x-places-under key="billing" />` shows a place's other pages as tabs, for a design whose menu does not.

A link in `$sections` or `$places` can carry `count`: what waits behind it, now the tickets with an answer the customer has not opened.
Draw it with `<x-navigation.count :link="$link" />`, which says it to a screen reader too and is nothing when there is nothing.

The kind of menu a design draws itself is in its `theme.php`, so Studio can show it and replace it: `$theme['menu']['shape']` gives
`desktop`, `tablet` and `mobile` one of `sidebar`, `collapsible`, `top`, `dock` or `bottom`. When the owner chooses another kind, the shared parts draw it; `own` is then the
selector of the design's own menu, which is hidden, and `reset` the CSS that gives back the room it took.

## Areas for Studio's parts

Studio (Storyline) puts parts in fixed areas of a page; the pages and their areas are in `Layout::pages()` (`data/studio/Layout.php`). A design that draws such a
page itself keeps the shared area markers in its view; an empty area prints nothing. A design without them shows its page as before.

An extension adds widgets, variants, customer details, menu places, movements and ready-made ideas by listening for `paywarr.studio`; the
shape of each is at the top of `data/studio/Extensions.php`. Names start with the extension's own word, and `render` escapes its own HTML. Turned off, its
settings stay in the document and nothing is drawn.

## Shared parts for the new pages

| Part | What it gives |
| --- | --- |
| `data/calendar.php` | The customer's subscriptions on one line of days: used, left, what comes next, when each stops without a payment, and what to pay until a day. Of any trade. Read from Paymenter's own dates and settings |
| `data/words.php` | Paymenter's English words the designs say otherwise (Services is Subscriptions). Replaced only where the text is still Paymenter's own, and only with a Paywarr design |
| `data/timeline.php` | The arithmetic behind it, for any rows with days |
| `data/days.php` | The customer's days with something on them: paid, to be paid again, a new period, ends or stops, from a day to a day. `data/due.php` is the arithmetic behind it |
| `data/product.php` | One product: price, and from its own settings `facts` (access, media server, screens, people, trial, Discord), `points` and `words` (the description's list and text), `watch` (where it is watched). `components/offer` draws a product that is alone in its group; the design gives its card and button classes |
| `data/compare.php` | What differs between the products of a page, drawn by `parts/shop/compare`; empty when nothing does |
| `<x-scrub>` | A drawing that is read point by point, along a line, in rows (`cols`) or in a circle (`round`). One native slider lies over it, so pointer, touch, arrow keys and screen readers all work, and there is a table |
| `<x-state>` | What to say instead of a figure that is not there: loading, empty, old, away, partial, none, unsupported. Never a zero |
| `<x-modal>` | Paymenter's window with the same props, slots and `open`, as a dialog: focus goes in, stays and comes back, Escape presses its cross, and the page behind it is `inert`. What a payment provider adds to the page while it is open stays usable, so it never uses a focus trap |
| `parts/ticket/errors` | What is missing in a ticket or reply, tied to the editor's own field. The form around it has `sent` |
| `data/movement.php` | `full`, `calm` or `off`, from the design's own field or a shared `movement` |

## Media servers

`media/board` and `media/more` are optional. With `media/more` a design draws what a customer sees of their media servers
itself, instead of Paywarr's own cards. The data, the shared parts and the rules are in [Media experience](media-experience.md).

## Versions

`version` in `theme-packs/contract.php` goes up when a design that followed the
earlier version would no longer pass. Adding an optional part does not.

## Pages a design does not draw itself

Help, status, devices, statistics and other extensions' pages have their own markup. `theme-packs/common/common.css`
gives them, the modals and Paymenter's framed pages one structure; a design sets the look in its `appearance.css`:

- `--pw-plain-width`, `--pw-plain-padding`, `--pw-plain-title`: the page and its heading.
- `--pw-modal-radius`: the corners of modals (otherwise the design's own radius).
- `.pw-subtabs`: the links between the account pages, from `<x-navigation.account-tabs />`. Every design shows them,
  in its frame for `kind="account"` and on `client/account/index`.

### Drawing one of them yourself

Each of Paywarr's own customer pages goes through one place (`CustomerPage`, and `customerPage()` in Paywarr Stats).
A design draws a page itself with a view of that name, `views/customer/<page>.blade.php`; without one the shared view
is used. `views/customer/frame.blade.php` changes the heading, notices and width around most of them at once.

The view gets the data in the comment at the top of the shared view (`extensions/Servers/Paywarr/resources/views/customer/`),
with `$title`, `$notice`, `$error`, and `$t()` for texts. Where the shared page is still made in PHP it also gets `$body`, ready
to print, with its look (`extensions/Servers/Paywarr/resources/customer.css`): a design's rule of two classes wins over it. Keep every form's method, fields and `@csrf`. Who may open a page and what an answer does is decided before the
view, never in it.

| Made of | Pages |
| --- | --- |
| Data | `watch` and its later part `watch-more`, `status`, `devices`, `challenge`, `movie-night`, `yearly`, `gift`, `coming-soon`, `catalog`, `score`, `mail-settings`, `message`, `bad-link`, `discord`, `report`, `direct-requests`, `public-invite`, `shop-access`, `shop-buy` |
| Data and `$body` | `requests`, `stats`, `stats-history`, `stats-playback`, `stats-overview` |
| Data (a part of `stats`, with `$t()` and `$duration()`; see the comment at the top of `PaywarrStats/resources/views/period.blade.php`) | `stats-period` |
| `$body` | `help`, `guide`, `whats-new`, `pause`, `invite`, `friend-pass`, `switch-server`, `join`, `maintenance` |

## What the shop owner can change

`themes/paywarr/data/design-fields.php` holds the fields the designs share under Settings → Theme:

- **Layout**: page width, the welcome on the front page, subscriptions beside each other, and which parts the front page has and in what order.
- **Menu**: short (the rest is under "More") or every link, the member links to keep in front, and links to leave out.
- **Pictures**: front page, sign-in and closed shop, behind every page, and for subscriptions without their own.

`themes/paywarr/data/look-fields.php` adds the look, the same for every design: **Text** (headline, body, sizes),
**Buttons** (corners, filling, size), **Cards** (corners, space, shadow, line, hover), **Background** (gradient),
**Movement** (transitions), **Logo**, and per page its width, background and heading. `themes/paywarr/data/look.php` turns
the values into CSS. Everything starts as the design's own, and prints nothing until it is changed.

A design says where its things are, in `theme.php`:

- `parts`: CSS selectors for `headline`, `lead`, `heading`, `button`, `card`, `product` and `logo`. The look fields act on
  them, and Theme Studio opens the right fields when one is clicked. Add yours: `$theme['parts']['button'] .= ', .xx-button';`
- `space`: the design's own px variables that "Space in and between cards" scales.
- On a field: `group`, `page` (`home`, `dashboard`, `shop`, `services`, `invoices` or `checkout`), `part` (one of the
  above, or several), `selector` (a place of its own), `sections` (an ordered list that can be moved and hidden), `keep`
  (sections that cannot be hidden) and `needs` (values other fields get when this one is used).
- `contrast`: pairs of colors to check; a fourth value limits a pair to when some fields have certain values.

A view marks each section with `data-pw-block="<name>"`, the name it has in the list.

`layouts/app.blade.php` prints the choices as `data-pw-*` on `<body>` and `layouts/shape.blade.php` the values as `--pw-*`,
so a design mostly follows them in its stylesheet. An empty field is the design's own look.

## Drawings and motion

Nova brings no pictures: its strands of light and northern light are drawn on a canvas by its own `script.js`, on
the chosen subscription, the front page and a payment under way. Meridian and Ember name no trade: Meridian's ring of light is CSS in its own stylesheet, and Ember's
metal is too (`x-mark`, `x-plate`), with a script for what follows the pointer, the page and a payment. Jade's metal is CSS as well, with one small
grain in `art/`, and its script draws the lock of a payment on one canvas that is painted only when the count changes. Crimson has no picture either: its slabs and light are CSS, and its script moves them and
draws the gate of a payment from plain elements.

Where "Show the selection to visitors" is on, `$posters` from `themes/paywarr/data/storefront.php` holds real posters, which
Paywarr Default and Crimson show on their front page.

The drawings are CSS and small Blade components, without scripts or files from elsewhere. They are hidden from
screen readers and never carry something the page does not also say in text. Everything that moves by itself is inside
`@media (prefers-reduced-motion: no-preference)`.

A design with its own *Stop movement* sets `data-pw-still` on `<html>` and sends `paywarr:still` to the window, as the footers of Crimson, Ember,
Jade and Nova do. Paywarr Seasons then stops its effects too.
