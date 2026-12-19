# Theme Studio

Change a design's fields in a draft, and publish it when it is ready. Theme
Studio is an extension of its own: install it under **Extensions → Install
Extension**, then open **System → Theme Studio**. Paywarr and the designs work
without it.

- It edits any design in `themes/`, from the fields in that design's
  `theme.php`, pictures too. Fields for passwords stay in Settings → Theme.
- **One place.** While it is installed, Settings → Theme shows a button to Theme
  Studio instead of the design's fields. Uninstall it, and the fields are back
  there with the published values.
- **Pictures** are stored when you choose them, so the preview can show them.
  Customers get the new picture when you publish.
- **The preview** shows the page with the values in the form, at a phone's, a
  tablet's or a computer's width. You see your own account there, and nothing
  in it can be clicked. Only you see it.
- **Shape** has the corners, the space in the membership cards and the headline's
  type. Each starts as the design's own.
- **Dashboard** has three layouts besides the design's own: one column, the
  membership with a side column, and two columns of cards. Choose the parts and
  drag them in order. A part you leave out is hidden, except "Membership and
  extensions": it has the notices, the access and other extensions' cards.
- **Colors** that are hard to read are named, and are not published. The design
  lists the pairs to check in its `theme.php`, under `contrast`.
- **Use the defaults** fills in the design's defaults; publish to use them.
- **Save draft** keeps the values for staff; customers see no change. If
  someone else saved the same draft meanwhile, yours is refused, not mixed.
- **Publish** writes the values to Paymenter's own settings, the ones Settings →
  Theme shows. For a design the shop does not use, you choose whether it also
  becomes the shop's design.
- **Discard draft** goes back to the published values.
- It needs the permission to change settings (`admin.settings.update`).
- Uninstalling it removes the drafts. What is published stays.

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
- Drafts (Theme Studio has them), going back to an earlier version, and export
  or import.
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

- Earlier versions, export and import. Until then Paymenter's audit log has the
  old values.
- A design per customer. It needs a choice stored on the customer and a list of
  designs the shop allows.
