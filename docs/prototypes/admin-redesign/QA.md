# Technical review before implementation (2026-12-30)

Checked against the code of this branch running in a separate test shop (Paymenter 1.6.2, SQLite, no real services). No production page was changed.
**Real** = asked of the running shop. **Prototype** = shown in the prototype, with invented data. **Read** = found in the code, not run.

## 1. Mapping

| Check | Result |
|---|---|
| 82 pages, one new place each | Real list equals `Map::GOALS`; none missing, none twice |
| Addresses | All 82 are the panel's real routes. Pages keep class and address, so **no redirects are needed**; only new tabs get addresses |
| Console | 81 of 82 answer 200. `/admin/tax-rates` answers 403 until tax is turned on, as today |
| Classic admin | Every classic page answers 200, with the console installed and with it turned off. The console's own 8 pages lead to `/admin` (404 with the module off) |
| Pages outside the 82 | Classic dashboard, Paymenter's settings, extension marketplace, Paymenter's updates, Paywarr overview. They stay in the classic admin; the marketplace is also behind "Installer" under Udvidelser |
| Extensions we do not know | Announcements and Affiliates turn up by themselves in today's "Added by modules". The same mechanism must point at Udvidelser |
| 114 settings | All 98 of Paymenter's (21 of them belong to the chosen design) and all of Paywarr's are accounted for. Design fields go to Theme Studio, connection fields to Integrationer |

Conflicts found:

1. **Joined pages mix permissions.** 14 menu items hold pages with different permissions (Kunder, Abonnementer, Adgang, Katalog, Rabatkoder, Servere, Konti, Beskeder, Mails og tekster, Alle
   indstillinger, API og login, Sundhed, Logs, Personale). An item must open the first tab the person may open and hide only when there is none. The prototype now
   works from the real permissions (`real.js`), with four roles.
2. **Settings are not one permission.** Paymenter's need `settings.view`/`settings.update`, Paywarr's `servers.update` or `settings.update`, currencies and tax rates their own. Someone with
   only currencies must still find them there.
3. **`services.view` opens about 30 pages**, from campaigns to seasons and mail texts. That is today's rule and stays, but the new menu makes it visible. A finer
   permission is a separate decision.
4. `Map.php` knows today's groups by name and position: `isFromCenter()`, `current()` and "Added by modules" use `goals['integrations'][''][0]`; the phone bar names four goals. These change with the map.
5. Shortcuts are saved as addresses, so they survive.

## 2. Connections

| Service | Today | Needed |
|---|---|---|
| Tracearr, Tautulli | Shared; streams, statistics and My stats read them | Paywarr Stats has a second address and key that win silently when filled in. Move them into Connections, then remove the fields |
| Silo | A media server; Stats finds it by itself | Only the **first** Silo server is read. Read all of them; same leftover fields as above |
| Plex | A media server | The share check demands **its own address and token**. Use the Plex server's. Its token must be the owner's: test on a real Plex server |
| Jellyfin, Emby | One place | Nothing |
| Discord | Bot and roles in Connections; shop sign-in in Paymenter's settings; Paymenter's DiscordNotifications has a webhook | The guide fills in both sign-ins from one form. DiscordNotifications stays its own module |

The prototype has no separate Plex share connection any more, shows what uses each connection, names the source on the pages that read one, and says so before a second key is typed.

## 3. Theme engine

- Theme Studio is one place for the customer designs; its tokens, designs and parts are untouched. The admin is dressed by the console's own tokens (light, dark, accent, density, calm motion).
- The prototype loads the console's stylesheet unchanged. Found and removed: 34 styles written in the script, and sizes, corners and a duration written in the CSS. `check.cjs` now refuses them.
- `console.css` has no tokens for text sizes or large corners. The ten `--p-*` values in `proto.css` move there first, so no page writes its own.
- A customer design does not restyle the admin. That is today's rule.

## 4. Health

Today there are three sources that can disagree. Read in the code:

| Problem | Effect |
|---|---|
| `PaywarrInventory::downCount()` is 0 when its cache of one hour has run out | "Not asked" looks like "all well" |
| `Directory::needsLook()` ignores a connection that was never tested | Missing from what needs a look |
| `Connections::test()` answers "ok" for types without a test (alerts, heartbeat) | Green without a check |
| The last answer never gets too old | A stopped hourly run leaves everything green |
| `adminHealth()` swallows its exceptions; an empty list says "Everything looks right" | A failed check looks like a good one |
| The queue stops at three tickets and three invoices | The number on the menu is too low |

Rule, now in the prototype: one list of `{area, state, says, checked at}`, states good / look / error / unknown. Never tested, not testable, failed to run or older than two hours is **unknown**, and
unknown never counts as good, also not in the total. Dashboard, Kræver handling, Sundhed and Integrationer read that list. "Prototype → Paywarrs timekørsel → Er stoppet" shows it.

Checks that do not exist and must be built: a key check for Stripe, PayPal, Mollie and MoneroPay; mail login; terms; staff without two-step sign-in; age of our backup; the answer of the heartbeat and the alert webhook.
`adminHealth()`'s present findings (missing design, pages answering 500, two accounts with one mail address, paid without access and the rest) must all move over, with "Setup guide", "Check again" and the retry history.
Two states stay unknown on purpose: the database backup, and delivery of a mail (only "sent" is known).

## 5. Settings

- Every one of the 114 is found by its new and its present name, and its address opens and focuses that very field, at 1440 and 375 wide (prototype).
- Both present saving functions stay. One "Gem" must save **per form**: if one refuses, the other's changes are kept and the refused field is shown. The prototype does this.
- The form must keep sending what it does not show (`Hidden`), or Paymenter empties it. Saved secrets are never sent to the browser; empty means keep.
- Two people saving at the same time: Paymenter's form can put back an old value. Save changed fields only, compared with what was loaded.
- Tax rates can be edited only after tax is turned on and saved.

## 6. Screens

104 places at 320, 375, 768, 812x375, 1024 and 1440, light and dark: nothing wider than the screen, nothing cut, targets of 44 px on touch, text contrast 4.5. Chromium, Firefox and
WebKit. Fixed: square corners, low buttons, guide steps out of line, a hidden button text, status words cut at 320, a message on top of the save bar.
In Firefox the keyboard search was checked on its own; with several windows typing at once it fails in the test, not in the page.
Not checked: a real iPhone or iPad, a screen reader. The white initials in the console's portraits are below 4.5 in contrast; they are decoration beside the name.

## 7. Verdict

**Ready:** the structure, the 82 places, addresses, role rules, look, guides' shape, settings search.

**Needs technical work first:** map and tabs by permission; one status source; Plex, Silo and Stats reuse; saving per form; the missing checks; size tokens.

**Missing functions (new, not lost):** postponing an item (kept per person; there is no "done", an item goes when it is solved), trying a payment method on staff only, alerts by mail or through the bot (only a webhook today),
staff list with two-step status, media access on the customer page, first start.

**Risks**

| Risk | Guard |
|---|---|
| A person loses a page, or sees one too many | Test per permission over all 82, old map against new; pages keep `canAccess()` |
| Settings emptied by a split form | Save each group and compare the whole settings table before and after, on SQLite and MariaDB |
| Red floods after the honest health rule | Unknown is grey, does not alert, and is not counted in the menu |
| Plex token without the owner's rights | Keep today's own token as fallback until a real server is tested |
| Payment test mode hides or shows a method wrongly | Built last, with its own review; default unchanged |
| Paymenter update moves a form | Tests compare the setting names with the running version |

**Stages.** Each leaves a working admin, is one draft PR, and can be undone alone. The classic admin is tested in every one.

| # | Stage | Needs |
|---|---|---|
| 1 | Size tokens; map of ten areas; tabs by permission; phone bar; permission test | – |
| 2 | One status source, read by Dashboard, Kræver handling, Sundhed, Integrationer | 1 |
| 3 | Reuse: Plex share check, all Silo servers, Stats' leftover fields | 2 (its state is shown there) |
| 4 | Settings: groups, search to the field, saving per form | 1 |
| 5 | Shared guide engine: mail, media server, integration, Discord; first start | 2, 3, 4 |
| 6 | New checks and postponing | 2 |
| 7 | Payment guide with a staff-only try | 5, 6 |
| 8 | Customer page, staff list, clean-up of the old map, Danish texts, documentation | 1–6 |

1 and 2 come first; 3 and 4 can then go in either order. Release 2.30.0 should be finished before stage 1 is merged, so that it does not carry half a redesign.
