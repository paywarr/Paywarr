# Christmas calendar, next generation (phases 1 to 3)

Status: prototype on `feature/advent-next`. Nothing here is on unless a shop chooses it: "Calendar page" in Paywarr Seasons
is still the classic page by default, and a door opens the way it did before: the ledger in section 3 is proven, but off until staff turn it on.
Phase 4 and later wait for the owner's approval.

**Update, 2026-12-23.** Two directions were turned down: the Paper Town (flat, childish), and three photorealistic concepts. The
owner asked for a game-like digital calendar instead; section 2 describes it. The Studio's one-place idea and the engine plan in
section 3 are approved in principle, subject to the proof in "Before the engine is switched". Northern Lights is approved as the
look (2026-12-23).

## 1. What there is today

| Part | Verdict | Why |
|---|---|---|
| Draw on the server with `random_int`, gift and record in one transaction with the customer's row locked | Keep | One gift per door and year, also with two tabs. The browser never sees a gift before it is given |
| Draft and publish, opened and passed doors frozen | Keep | Protects what customers already saw |
| Reward library, odds, minimums, budget per plan | Keep | Good base for the Studio's "How generous" start |
| Discount used once, in the invoice's own transaction | Keep | |
| Who may open (paid, trial, free, everyone, products), catch-up | Keep | |
| Shop-wide lock while a door opens | Replace | Every customer waits for the same lock (10 s at most), so midnight is the worst moment |
| Opened doors as JSON on each customer | Improve | Reports and shuffles read every customer; nothing in the database itself stops a double record, and the reason for a draw is not kept |
| Limits | Improve | The budget covers one customer's plan. There is no stock, no limit per customer and no total |
| Gift pool, old pool shuffle and reward library | Consolidate | Two ways to fill doors. The Studio uses the library; the pool stays for Random doors |
| Calendar, Rewards and Winners pages with their dialogs | Consolidate | One Studio in six steps. The old pages stay until it covers everything |
| Customer page (24 equal cards) | Replace | Northern Lights |
| Simulation, total cost | New | Did not exist |

## 2. Direction: Northern Lights

A hall of 24 doors under a living sky. Everything a customer wants to know is on one page: how many doors are open and missed,
the 24 lights coloured by what each door gave, time to the next door, every gift with its rarity, and the odds.

- **Doors.** 24 pictures of their own (five arches, eight colours, 24 emblems), made in Blender as a frame and a leaf, so the
  browser can swing the leaf. Two sizes: a small one for the hall, a large one fetched only when a door is opened (door 24 is
  large from the start). A state is never colour alone: ready glows, stands ajar and says so; opened stands open with its gift;
  missed is chained and says Missed; locked is dark and shows its date.
- **Sky.** One WebGL shader (northern lights, stars, mountains, firs) in three palettes. It answers what happens: it flares with
  a gift's rarity and turns gold on Christmas Eve. Without WebGL there is a plain gradient.
- **Opening.** The door comes forward and glows while the server answers. Only then does the page know the gift, and it gathers
  light for longer the rarer it is, gives way, and the gift comes out on a badge whose shape and stars also tell the rarity.
  Door 24 opens as a double gate, and afterwards every door in the hall answers in turn. Skip and Escape end it at any time.
- **Choice.** Full, Calm or Off; the shop sets the start, the customer can change it, and reduced motion on the device wins. Sound
  is off until the customer turns it on. If the server refuses or the line drops, the door stays shut and the page says why.

It is a page of its own, so nothing Christmassy reaches other pages.

## 3. Engine

`Draw` puts limits around today's draw (`Calendar::pick`): stock, per customer, a budget for the whole calendar, and a promise
("at least Rare at door 20"). Without limits it gives the same answer, draw for draw (tested). `Simulation` runs a December
through the same `Draw` with a fixed draw number and touches nothing. **Real doors use `Draw` only with the ledger on, and nothing
turns it on yet.**

Four ways a gift is decided, to keep apart in the interface:

1. A fixed door: everyone gets the same, known before December.
2. A surprise or Random door: an independent draw per opening, by weight. 5% is not "one in twenty".
3. A limit: the draw is the same, but what has run out leaves it. This changes the real odds, so the odds box must say so.
4. A promise: at one door the draw is narrowed for those who have had nothing as good. Works only on a door that draws.

Not recommended: a predetermined pool of winning tickets. Stock gives the same control and is easier to explain.

### The ledger (`Ledger.php`, off)

- Table `paywarr_calendar_openings`: customer, year, door, gift, amount, rarity, value, reason, time; unique on customer + year +
  door. The database then refuses a second gift even if a lock fails.
- Table `paywarr_calendar_stock`: gift, year, total, left; the limited gifts a door can give are locked in name order before the
  draw and taken in the opening's transaction. The budget is a row of the same kind.
- Table `paywarr_calendar_years`: one row per year, which openings share and publishing takes alone.
- The shop-wide lock becomes the lock on the customer's row (already there) plus that shared row. SQLite keeps the
  shop-wide lock.
- `ChristmasCalendar::open()` draws through `Draw` when `Ledger::on()`. Shops without limits see no difference.
- Staff turn it on in Calendar Studio, under Publish ("Stock and budget"). That makes the tables, copies the opened doors, and
  limits nothing yet: "Use the limits from Test" does, for one year. The image makes no tables, so a shop that never turns it on
  has none. While a year has limits, the odds box tells customers that the odds can change.

### Data

The tables are additive. A copy step reads the opened doors from customer properties, can run again and never deletes.
For one version both places are written, so going back only means installing the older version. Gifts already given, plans,
drafts, rules and rewards keep their format. The switch happens outside December.

### Before the engine is switched

Run on 2026-12-23 and 24 with `tests/seasons/integration/ledger.sh` in two throwaway shops (Paymenter 1.6.1; MariaDB 11.4 and SQLite):
100 made-up customers, 20 PHP processes at the same moment. All lines passed on both.

| Question | Result |
|---|---|
| Transaction | Free days, a code and a discount: an error after every single write in turn leaves nothing behind; the door opens afterwards |
| Twice the same door | 50 openings of one door at once: 1 gift, 49 refused |
| Publishing while doors open | 1000 openings during 554 publishes (SQLite: 49): no opened door changed |
| Stock | 100 openings for 10 pieces: exactly 10, the other 90 a greeting that says so |
| Budget | Spent to the last free day, never past it |
| Earlier years | The copy has every door once, also when it runs again, and leaves the customers' records alone. A record it cannot read is named, and the ledger stays off |
| Going back | With the ledger off, and with develop's older code on the same data (SQLite only): opened doors stay opened and give nothing again. Doors opened meanwhile are copied, and their gifts counted, when the ledger is turned on again |
| Speed | 300 openings: 4.9 s before, 1.4 s with the ledger on MariaDB; no clear difference on SQLite (between twice as fast and half as fast) |

The tests notice a missing lock: without the shared year row, the publishing lock or the locked stock rows they fail.

- **SQLite** opens one door at a time in the whole shop. Under this load 6 to 17 of 1000 openings waited more than 10 seconds, got an
  error and nothing else, and worked when tried again. Today's code does the same (20 of 1000).
- After running an older version, turn the ledger off and on again: that copies the doors opened meanwhile and counts their gifts.

`run.sh` runs `ledger.sh` last, with 40 customers and 8 processes, so CI does it on both databases.

Not tested: real customers and their data, several web servers, the promise with real doors (only in the unit tests), MySQL,
Paymenter 1.5.9.

## 4. Studio

Start, Gifts, Doors, Look, Test, Publish. The simple way is one click ("Generous"), a look, and Publish; everything else is
optional. It works on the existing draft through `ChristmasCalendar`, needs the same permissions as today, and has its place in
Paywarr Console and in the classic admin. "Look" is the real customer page on made-up doors: it has no address to open a door at.

The test shows free time, next-invoice discounts and codes as separate amounts, because they are different things: lost income,
a ceiling (only the biggest discount per customer counts) and a cost only if the code is used. They are estimates.

## 5. Security and performance

- Preview and Studio need `admin.services.view`, changes need `admin.services.update`. Page texts are escaped; links and pictures
  go through the existing checks. The page's own files are found by a
  plain name in one folder, never a path from the address.
- "Everyone with an account" lets one person collect codes with many accounts. The test warns. A minimum account age is proposed.
- The sky is drawn at a reduced size, about 30 times a second (12 in Calm), and sleeps with the tab. At most 150 flakes at the
  normal setting. The hall's pictures are about 1.2 MB, kept a year by the browser; each opening fetches about 0.2 MB more.

## 6. Left for later phases

4. Engine: done, off; the first CI run is left.
5. Studio: pictures, links and gifts edited in place, year templates, the old pages retired when nothing is missing.
6. Following it: per-day figures from the ledger, reasons, export, a warning before something runs out.
7. Finish: other Christmas styles, screen reader check with real users, browser tests in CI, documentation, release.
