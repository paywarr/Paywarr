# Christmas calendar, next generation (phases 1 to 3)

Status: prototype on `feature/advent-next`. Nothing here is on unless a shop chooses it: "Calendar page" in Paywarr Seasons
is still the classic page by default, and opening a door still uses the same code (`ChristmasCalendar::open()`) as before.
Phase 4 and later wait for the owner's approval.

**Update, 2026-12-23.** The owner turned down the Paper Town look (flat, childish). Its page stays in the branch, off, only until
the new direction replaces it; the opening protocol, skip, motion levels and refusals carry over. The Studio's one-place idea and
the engine plan in section 3 are approved in principle, subject to the proof in "Before the engine is switched". Three new
directions are being shown before one is chosen.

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
| Customer page (24 equal cards) | Replace | The Paper Town |
| Simulation, total cost | New | Did not exist |

## 2. Direction

Three were considered: **the Paper Town** (a papercut town lit from behind, one more house each night, from the harbour up to
the star), one tall townhouse with 24 windows, and a brass music box. The Paper Town was chosen: progress is the picture itself,
state is light (dark, glowing, lit), it is rooted in papercut and star craft, and it is drawn in SVG and CSS, so it needs no
images, no 3D library and no theme changes. It is a page of its own, so nothing Christmassy reaches other pages.

Opening: the town zooms to the house, light swells behind the paper cuts while the server answers, the doors swing, the scene
folds up sheet by sheet and the gift arrives in its own way (sun rises, tag swings, key turns, birds meet, candle is lit).
Rarity sets the light, the amount of paper and the length; door 24 has its own scene and a walk through the lit town. Skip and
Escape end it at any time. Full, Calm and Off are the customer's choice; reduced motion on the device always wins. Sound is off
until the customer turns it on. If the server refuses or the line drops, the doors stay shut and the page says why.

## 3. Engine

`Draw` puts limits around today's draw (`Calendar::pick`): stock, per customer, a budget for the whole calendar, and a promise
("at least Rare at door 20"). Without limits it gives the same answer, draw for draw (tested). `Simulation` runs a December
through the same `Draw` with a fixed draw number and touches nothing. **Only the test uses `Draw`; real doors do not.**

Four ways a gift is decided, to keep apart in the interface:

1. A fixed door: everyone gets the same, known before December.
2. A surprise or Random door: an independent draw per opening, by weight. 5% is not "one in twenty".
3. A limit: the draw is the same, but what has run out leaves it. This changes the real odds, so the odds box must say so.
4. A promise: at one door the draw is narrowed for those who have had nothing as good. Works only on a door that draws.

Not recommended: a predetermined pool of winning tickets. Stock gives the same control and is easier to explain.

### Phase 4 proposal (needs approval)

- Table `paywarr_calendar_openings`: customer, year, door, gift, amount, rarity, value, reason, time; unique on customer + year +
  door. The database then refuses a second gift even if a lock fails.
- Table `paywarr_calendar_stock`: gift, year, left; taken with one `UPDATE … WHERE left > 0` in the opening's transaction.
  The budget is a row of the same kind.
- The shop-wide lock becomes the lock on the customer's row (already there) plus a shared check against publishing.
- `ChristmasCalendar::open()` draws through `Draw`. Shops without limits see no difference.

### Data

The tables are additive. A copy step reads the opened doors from customer properties, can run again and never deletes.
For one version both places are written, so going back only means installing the older version. Gifts already given, plans,
drafts, rules and rewards keep their format. The switch happens outside December.

### Before the engine is switched

Read in the code so far; none of it is proven by a test under load yet. Each line must be, on MariaDB and SQLite, before approval.

| Question | Today | What the new engine must do, and the proof |
|---|---|---|
| Transaction | Gift, code and record are one transaction; the customer's row is locked first | Same transaction also writes the ledger row and takes the stock. Proof: an error thrown after each step leaves nothing behind |
| Twice the same door | The record is read again after the lock | The unique key refuses it too. Proof: 50 requests at once for one door give one gift |
| Publishing while doors open | One shop-wide cache lock, which lapses after 30 s even if the work has not finished | A row for the calendar year: an opening reads it with a shared lock, publishing with an exclusive one, so openings no longer wait for each other. SQLite has one writer, so there the present lock stays. Proof: publish during 200 openings; no opened door changes |
| Stock | None | One `UPDATE ... SET left = left - 1 WHERE left > 0`; no row changed means the gift has run out and the draw is made again without it. Fixed order (customer, year, stock) so two openings cannot block each other for good. Proof: 100 openings for 10 pieces give exactly 10 |
| Budget | None | A stock row counted in value, same statement. The budget may never go below zero; it may stop short of it |
| Earlier years | JSON on the customer | Copied, never deleted; the copy can run twice. Proof: counts and content equal for every customer, and a door that cannot be read is reported, not skipped |
| Going back | - | Both places are written for one version. Proof: install the older version after new openings; they still show as opened and give nothing again |

## 4. Studio

Start, Gifts, Doors, Look, Test, Publish. The simple way is one click ("Generous"), a look, and Publish; everything else is
optional. It works on the existing draft through `ChristmasCalendar`, needs the same permissions as today, and has its place in
Paywarr Console and in the classic admin. "Look" is the real customer page on made-up doors: it has no address to open a door at.

The test shows free time, next-invoice discounts and codes as separate amounts, because they are different things: lost income,
a ceiling (only the biggest discount per customer counts) and a cost only if the code is used. They are estimates.

## 5. Security and performance

- Preview and Studio need `admin.services.view`, changes need `admin.services.update`. Page texts are escaped; links and pictures
  go through the existing checks. The town's files are a fixed list, not a path from the address.
- "Everyone with an account" lets one person collect codes with many accounts. The test warns. A minimum account age is proposed.
- The town is about 120 kB before compression, fonts included. One canvas for snow, asleep when the tab is hidden, at most
  150 flakes at the normal setting.

## 6. Left for later phases

4. Engine: tables, stock, budget and promise for real doors, concurrency tests, copy step.
5. Studio: pictures, links and gifts edited in place, year templates, the old pages retired when nothing is missing.
6. Following it: per-day figures from the ledger, reasons, export, a warning before something runs out.
7. Finish: other Christmas styles, screen reader check with real users, browser tests in CI, documentation, release.
