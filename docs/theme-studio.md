# Theme Studio: what Paymenter 1.5.9 already offers

Groundwork for a later plugin. Nothing here is built yet. Read from Paymenter
v1.5.9's source and the bundled designs ([Paywarr Theme](theme.md)).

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

- A preview before saving: a saved value is live at once.
- Drafts, going back to an earlier version, and export or import.
- A contrast check on chosen colors.
- Fields for shape (corners, spacing, type). The designs have variables for
  part of this, but no settings.
- A design per customer. The choice applies to the whole site.

## Recommended architecture

A separate extension, `extensions/Others/PaywarrThemeStudio`, off until it is
enabled. Paywarr works without it, and it knows no design by name.

1. **Fields stay in `theme.php`.** The designs get a few shape fields there
   (corners, spacing, heading type), and their stylesheets read them as
   variables. They then work in Paymenter's own Settings page too. Studio
   builds its form from the same list with `FilamentInput`.
2. **Published values stay in Paymenter's settings**
   (`theme_<directory>_<field>`), saved through the `Setting` model. No second
   store: turning Studio off leaves the design as published.
3. **Studio keeps only what Paymenter lacks:** the draft, the last published
   versions, and export or import as JSON. An import accepts only fields the
   design lists, checked with their own rules.
4. **Preview per staff session.** Middleware puts the draft in `config()` for
   that request only, after the permission check. To preview another design it
   must change both `config('settings.theme')` (settings and assets) and the
   themer's active theme (views). Nothing is written to the shared cache.
5. **Publish** writes the changed settings in one transaction, after a
   contrast check like the one in `docker/theme-test.cjs`.

Do not store Blade, PHP or free CSS in the database, or write files under
`themes/`: that would let a settings permission run code, and an image update
would remove the files.

An override through the `head` hook needs the selector the designs use,
`.wh-v2[data-paywarr-theme="<directory>"]`. Values on `:root` lose to it.

## Order of work

1. Shape fields in `theme.php` and the stylesheets, with the existing design
   test on every page and width.
2. The extension with draft, preview and publish for the active design.
3. Versions, export and import.
4. A design per customer, only if it is still wanted. It needs a choice stored
   on the customer, the same middleware and a list of designs the shop allows.
