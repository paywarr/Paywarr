# Config Options: what they can control

A Config Option (Admin → Config Options) reaches an integration through its technical name, the *environment
variable*. **What it controls** lists the names Paywarr reads, in groups and searchable, and fills in the name, the
type and the upgrade setting. A name of your own can still be typed in the field below it. Once products are chosen,
only the names their integration reads are listed.

In Paywarr Console the same names are cards, each with what it does, and *Add the usual choices* makes the choices
([Catalog Studio](admin-console.md#catalog-studio)). *Something else* is for a name of your own.

| What it controls | Name | A choice's value | Without a choice |
|---|---|---|---|
| Requests and request limits | `requests` (`seerr` before 1.18.1, still read) | `10/30` (requests per days), `unlimited`, `yes`, `no` | The product's own setting |
| Choice of media server | `media_server` | `plex`, `jellyfin`, `emby`, a server's name or ID, several with a comma, or `all` | Every server on the product |
| Extra users | `extra_users` | A whole number; the product's **Extra users: at most** is the limit | None |

A choice's value is checked when it is new or changed. A value saved earlier is left alone, so an old option can still
be renamed or priced.

These are all there are. Streams at once, libraries, free access and Discord are settings on the product, the same for
everyone who buys it; Sonarr and Radarr are connections (Integration Center, or Paywarr Settings in the classic admin). None of them can be sold as an option.

## Names from another extension

An extension adds its own names by listening to `paywarr.option-variables`:

```php
Event::listen('paywarr.option-variables', fn () => [
    'backup_slots' => [
        'label' => 'Backups',                    // required
        'group' => 'Backups',
        'server' => 'Pterodactyl',               // the integration that reads it; leave out for any
        'types' => ['select', 'slider'],         // the first is chosen for a new option
        'about' => 'How many backups the server keeps.',
        'names' => ['0' => 'None', '1' => 'One'],  // what a value is called when the usual choices are made
        'takes' => 'A whole number.',
        'default' => 'Without a choice, none.',
        'values' => ['0', '1', '5'],             // suggested while typing
        'check' => fn (string $value) => ctype_digit($value) ? null : 'Use a whole number.',
    ],
]);
```

Paywarr's own names cannot be replaced this way. The code is `extensions/Servers/Paywarr/Admin/OptionVariables.php`;
`tools/paymenter-config-options.sh` puts it into Paymenter's form, and leaves the form alone if it has changed.

[← Paywarr](../README.md)
