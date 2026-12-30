# Admin redesign: clickable prototype

Waiting for the owner's approval. Nothing here runs in a shop, and no page of the admin has been changed.

Open `index.html` in a browser. The data is invented, every connection test is simulated, and choices stay in that browser. The button
**Prototype** switches between a shop in use and an empty one, and between four roles, and between a shop whose hourly checks run and
one where they have stopped. [QA.md](QA.md) is the technical review: what is ready, what must be built, risks and stages.

## What it proposes

Ten areas, 48 menu items instead of 82. One page can hold several of today's pages as tabs. The page **Gammel side, ny plads** lists every page of
today with its address and its new place.

| Rule | Why |
|---|---|
| Health, the waiting list, the dashboard and Integrations read one source | A broken connection cannot be red in one place and missing in another |
| What cannot be seen from here, was never tested or was checked too long ago is "Ukendt" | It never counts as working |
| A connection is saved once; pages say which one they use | Nobody types a second key for Tracearr, Silo, Plex or Jellyfin |
| Menu items follow the real permissions in `real.js`, read from a running shop | A joined page opens the first tab the person may open |
| Every setting has one place, and search finds single settings, old page names and old addresses | Nobody has to know which module owns a setting |
| All guides share one shape: choose, connect, test, use what the test found, look it over, turn on | The product and media server guides are the model; a guide does not go on before its test has passed |
| A key is never shown or kept in a draft | It is only stored when the guide is finished |

## How the real one would be built

- The console's map changes (`Map::GOALS`, `Map::ELSEWHERE`); the pages stay the classes they are, so their addresses and `canAccess()` stay too. Joined pages
  become tabs that open the existing page. The menu hides what a person may not open, and the page itself still says no.
- Guides extend `Guide::THINGS` and `Guided/`; connections stay types in `Connections`. Settings are still saved by Paymenter's and Paywarr's own forms.
- An unknown extension's page goes to Udvidelser until it names an area. A new function is a tab or an item in one of the ten areas, not an eleventh area.
- The classic admin is not touched and works without the console.

New, and so in need of building: the checks marked **Ny kontrol** (payment, mail, terms, two-step sign-in for staff, age of the backup), a method only
staff can see for gateways without a test network, "Udsæt" in the waiting list, alerts by mail, and media access on the customer page.

## Look

`index.html` loads the console's own `console.css`, unchanged. `proto.css` may only use its tokens (`--c-*`, `--n-*`), so light, dark, density, calm motion and
the shop's own accent work without more. No colour, size of text, corner or time is written
outside its first lines, which move into `console.css`; the check looks.

## Check

```
node check.cjs             # every page in Map.php and every setting has exactly one place
node check.cjs --browser   # also opens every place at six widths, and runs the guides, search, every field, old addresses, saving and roles
```

The second needs Playwright, and `CHROME` set to a browser. It says nothing about a real iPhone, a screen reader or a real shop's data.
