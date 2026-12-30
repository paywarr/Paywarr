# Theme Studio

Change a design's fields in a draft, and publish it when it is ready. Theme
Studio is an extension of its own: install it under **Extensions → Install
Extension**, then open **Experience → Theme Studio** in Paywarr Console, or **System → Theme Studio** in the classic admin. Paywarr and the designs work
without it.

The editor fills the window: the design's settings on the left, the page as your
customers will see it on the right.

- It edits any design in `themes/`, from the fields in that design's
  `theme.php`, pictures too. Fields for passwords stay in Settings → Theme.
- **One place.** While it is installed, Settings → Theme shows a button to Theme
  Studio instead of the design's fields. Uninstall it, and the fields are back
  there with the published values.
- **The preview** shows the page with the values in the form, at a phone's, a
  tablet's or a computer's width. You see your own account there. Only you see
  it, and its links and buttons do nothing. **Draft / Published** shows the same
  page with and without your changes.
- **Click to edit.** Point at a headline, a button, a card, the logo or a section
  and click: the panel shows only what can be changed there. Sections can be
  moved and hidden right on the page. Switch it off to look without the frames.
- **Settings** are sorted by page (front page, dashboard, shop, services,
  invoices, checkout) and by what they change on every page: colors, text,
  buttons, cards, background, movement, layout, menu, logo and pictures. "Find a
  setting" searches the names. Everything starts as "The design's own".
- **Sections.** The front page's and the dashboard's parts are a list: drag them,
  or use the arrows, and hide the ones you do not want. "Membership and
  extensions" always stays: it has the notices, the access and other extensions'
  cards. The other pages have a fixed order, because payment and access depend on
  it; their width, background and heading can be changed.
- **Undo and redo** go one step at a time (Ctrl + Z), up to 60 steps while the page
  is open. **Changes** lists what is not as published, with a way back for each.
  "Reset" beside a field, "Reset these" above a group and **More → Reset the whole
  design** give the design's own values back.
- **Pictures** are stored when you choose them, so the preview can show them.
  Customers get the new picture when you publish.
- **Colors** that are hard to read are named, and are not published. The design
  lists the pairs to check in its `theme.php`, under `contrast`.
- **Save draft** keeps the values for staff; customers see no change. If
  someone else saved the same draft meanwhile, yours is refused, not mixed.
- **Publish** writes the values to Paymenter's own settings, the ones Settings →
  Theme shows, and nothing before that reaches the shop. For a design the shop
  does not use, you choose whether it also becomes the shop's design.
- **History** has the last 20 published versions of each design, with your note.
  "Use" puts one in the form as a draft; publish it to go back. The first time you
  publish, what the shop had before is kept too.
- **Export and import** (under More) move the values between shops as a small
  JSON file. Only fields the design has, and only values they accept, are read.
  Pictures are not in the file.
- **Discard draft** goes back to the published values.
- It needs the permission to change settings (`admin.settings.update`).
- Uninstalling it removes the drafts and the versions. What is published stays.

# Storyline

*Storyline*, at the top of Theme Studio, builds pages from parts and lets you decide who sees each of them. It works beside the fields above,
in the six designs of Paywarr, and changes nothing until you publish.

- **Three views of one draft:** *Customer* (one page as one kind of customer), *Pages* (all of them) and *Edit*. Change freely; nothing is lost.
- **Customers:** guest, new, active, several subscriptions, unpaid and expired. Paint the squares under the page to choose who sees a part;
  *Who* also has products, categories and kinds of screen. It decides what is shown, never what somebody may do.
- **Parts:** drag them in from *Widgets*, or press one to place it after the chosen part. The keys do everything dragging does (*Keys* lists them).
  Membership, products, cart, totals, payment, invoices and sign-in cannot be moved or removed.
- **Design:** colors, text, room, corners and shadow for the theme, one page or one part, for all screens or only one. Each value says where it
  comes from and can be given back. *Advanced* adds every value, movement for each part and CSS. CSS is limited to looks: what could hide a price, cover a button or
  fetch something from elsewhere is refused, with the reason.
- **Menu:** a kind for computer, tablet and phone, with groups, own names, icons and links. Home, Billing and Account stay.
- **Themes:** copy a design under your own name, move the copy to another design with your changes kept, and save it to a file.
- **The draft saves itself.** *Publish* first lists what customers will notice and what must be put right. *History* brings an earlier version back to the draft.
  If somebody else published meanwhile, both changes are kept where they do not meet, and you choose where they do.
- **Demo** has the Guest, New, Active, Several, Unpaid and Expired scenarios. It uses sample products, options,
  subscriptions, invoices and media. *Story* can show what a page says when a media server is slow or away. Demo records
  are generated in memory.
- **Live Preview** uses the visible catalogue, available plan prices and customer options. Account widgets use the signed-in
  staff member's own subscriptions and invoices. Media can show existing titles when the public showcase is enabled and its
  cache contains them. The preview does not refresh providers, execute third-party widget callbacks or open checkout.
- **Exit Editor** returns to the selected design in Theme Studio. Choose **Save draft & exit**, **Discard unsaved changes & exit**
  or **Continue editing**. Discard preserves the last completed autosave or manual save. Publishing remains an explicit action.
- Rights for roles: edit, preview, publish, import and restore.

# Audit of Paymenter 1.5.9's theme system

Read from Paymenter v1.5.9's source and the bundled designs
([Paywarr Theme](theme.md)).

## What can be reused

| Need | Already there | Where |
| --- | --- | --- |
| List and choose a design | Settings → Theme lists every directory in `themes/` | `App\Classes\Settings` |
| A design's own fields | `settings` in the design's `theme.php`: color, select, checkbox, text, markdown and more, as Filament fields | `App\Classes\Theme`, `App\Classes\FilamentInput` |
| Saved values per design | Settings named `theme_<directory>_<field>`; `theme('field')` reads those of the active design | `App\Classes\helpers` |
| Validation | `validation` and `required` on a field | `FilamentInput` |
| Back to the default colors | The "Reset Colors" action on the Theme field | `ResetColorsAction` |
| Cache | Saving a `Setting` model clears the settings cache | `FlushCacheListener` |
| Only the changed pages | A page a design does not have comes from `themes/default` | `SettingsProvider` (laravel-themer) |
| Colors | `--color-*` variables, also used by the admin panel of the active design | `layouts/colors.blade.php` |
| Dashboard shape | `--pw-dash-*` variables | [Theme documentation](theme.md#customer-dashboard-styling-for-native-themes) |
| Extra CSS on every customer page | The `head` hook, printed after the design's stylesheets | `layouts/app.blade.php` |
| Content places | Hooks `body`, `footer`, `pages.home`, `pages.dashboard`, `auth.login`; Paywarr's `pages.home.top`, `pages.dashboard.paywarr`, `auth.register`, `paywarr.dashboard.cards` | `App\Helpers\EventHelper` |
| An admin page | Pages in an extension's `Admin/Pages` are found by themselves | `AdminPanelProvider` |
| Permission | `admin.settings.update`, the one Paymenter's own Settings page asks for | `App\Admin\Pages\Settings` |
| Something per request, such as a preview | An extension can add web middleware | `ExtensionHelper::registerMiddleware` |

## What is missing

- A preview before saving: a saved value is live at once (Theme Studio has one).
- Drafts, earlier versions, export and import (Theme Studio has them).
- A contrast check on chosen colors (Theme Studio has one, with the ratio from
  Paymenter's own color library).
- A design per customer. The choice applies to the whole site.

## How Theme Studio uses it

1. **Fields stay in `theme.php`**, so they also work in Paymenter's Settings
   page. The form is built from the same list with `FilamentInput`.
2. **Published values stay in Paymenter's settings**, saved through the
   `Setting` model. There is no second store.
3. **The draft is in the extension's own settings** (`draft_<directory>`), which
   Paymenter never loads with the shop's settings.
4. **The preview is one request.** Middleware puts the form's values in `config()`
   for an address with `?theme-studio=<mark>`, after the permission check. The
   values are kept for a day in the cache, per staff member and mark. The shop's
   settings and their cache are not touched.
5. **No design is named in the code.** Nothing in Paywarr's server extension or
   in Paymenter is changed for it.

It stores no Blade, PHP or free CSS, and writes no files under `themes/`: that
would let a settings permission run code, and an image update would remove the
files.

## Fields of your own

The studio names no design, field or part. Everything it shows comes from:

- the design's `theme.php`: `settings`, `parts`, `contrast`
  ([what each key means](theme-contract.md#what-the-shop-owner-can-change));
- the fields every Paywarr design shares, `themes/paywarr/data/design-fields.php`
  and `look-fields.php`;
- extensions, through the event `paywarr.theme-fields`:

```php
Event::listen('paywarr.theme-fields', fn (string $design) => [[
    'name' => 'my_banner_tone', 'label' => 'Banner', 'type' => 'select', 'default' => 'quiet',
    'options' => ['quiet' => 'Quiet', 'bright' => 'Bright'],
    'group' => 'Banner',            // or 'page' => 'home'
    'selector' => '.my-banner',     // a click there opens this field
]]);
```

The value is drafted, previewed, checked, published, kept in the history and exported
like the design's own. The extension reads it with `theme('my_banner_tone', 'quiet')`
and prints its own CSS, for example from the `head` hook.

## Things to know when building on it

- `config('settings')` is a collection. `config(['settings.x' => …])` replaces
  all of it with an array holding one value. Copy it, change the copy and set
  it whole, as Paymenter's `Saved` event does.
- Paymenter's Settings page shows only the active design's fields. Values of
  the other designs are kept under their own names.
- Laravel's view finder remembers where it found a view. After
  `Theme::set()` in a running request, call `flush()` on it.
- The admin panel has its own middleware list. `registerMiddleware` adds to
  `web`: the customer pages and Livewire's updates, also those of admin pages.
- Anonymous Blade components (`<x-navigation>`, `<x-logo>`) are views, so a
  design replaces one by having a file with the same path.
- A design's assets are in `public/<directory>` with a Vite manifest. The image
  puts its own copies of `themes/` and `extensions/` back on every start.

- A design decides its own layouts and parts: `dashboard_layout` and
  `dashboard_blocks` in `theme.php`, and `dashboard/arranged.blade.php`, which
  includes only the parts on its own list.

## Later

- A design per customer. It needs a choice stored on the customer and a list of
  designs the shop allows.
