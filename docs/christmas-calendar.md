# Christmas calendar

Customers open a door a day from 1 to 24 December. Behind each door is a small
gift: free days, free requests, a discount on the next invoice, a code for a
friend or for the customer, a surprise, or a greeting. Any door can also show
a picture and a link.

## Turning it on

Seasons → **Christmas calendar** → *Turn the calendar on* (off by default).
It needs Paywarr. The doors are in the admin under **Paywarr: Mail and offers
→ Christmas calendar**. There is a ready plan for all 24 doors, and **Edit**
changes one door of the draft: its gift, its text, a picture and a link
(see the Calendar Builder below). **Who and which
gifts** chooses who may open doors and turns gifts off. The page also shows how
many customers opened each door this year.

### A plan per year

Each year has its own plan. **Year** shows the plan of last year, this year or
the next two; next year's can be made ready while this year's runs. A year
without its own plan uses the newest one from before it (or the ready plan),
so nothing has to be done each year. **Copy a plan** copies another year's
plan into the draft of the year shown, and **Use the ready plan** puts the
ready plan in that draft; **Publish** then makes it the plan. Plans for years that are over can be looked at, not
changed.

### Preview and a customer's gifts

- **Preview**: pick a day in December and see which doors are open then, every
  door's gift, and what one customer can expect by that day (free days, free
  requests, the best discount, codes and greetings), with the surprises'
  weights and the gifts that are off counted in.
- **Customer's gifts**: an ID or email shows which doors that customer opened
  and when, what each gave (the code too) and the text they read, the
  subscription a gift went to, and their discount: waiting, used (with a link
  to the invoice) or expired. It also says where all this is stored.

## Who and when

- By default, only customers with an **active Paywarr subscription that has
  been paid at least once** can open doors. Under **Who and which gifts** you
  can also let in:
  - **customers in a trial**,
  - **customers with free access or a gift card**,
  - **everyone with an account**, also without a subscription. They get the
    greeting instead of free days and free requests (those go onto a
    subscription); discounts, codes, pictures and links work. A discount then
    comes off their first order.
- **Only these products**: when products are chosen, only subscriptions on
  them count. Request top-ups never count.
- Other customers see the calendar, but its doors stay closed.
- Door N opens on **December N**. A missed door can still be opened until
  **December 31**. Turn off **Missed doors can be opened until December 31**
  (under Who and which gifts) and a door opens only on its own day; after that
  it shows as **Missed**, gone for good. Dates follow the shop's time zone.
- Each door opens once per customer and year. Doors open one at a time per
  customer (a lock and a database transaction), so clicking twice doesn't give
  twice, and if something fails while a door opens, neither the gift nor the
  open door is kept: the customer can just try again.
- Customers find it at `/christmas-calendar`, and in December in the menu and as
  a card on the dashboard. While there are doors to open, the card is at the top
  of the dashboard and on the front page, and the menu shows how many. Other
  themes than Paywarr's show the card where the dashboard's cards are.
- Only customers who may open doors see the menu item and the cards.

## The gifts

| Gift | What happens |
|---|---|
| **Extra days** | The subscription that renews first renews N days later (Paywarr's "Give days", without the mail). |
| **Free requests** | N extra requests on the customer's request package, for 30 days (Paywarr 2.13.0 or newer). Without a request limit (or with an older Paywarr), the customer gets one free day instead. |
| **Discount on the next invoice** | N% off the next invoice of a Paywarr subscription, taken off by itself once: **no code**. The door and the calendar page say so, and the invoice line shows "(Christmas calendar: -N%)". It goes only on the line
Paymenter makes for a renewal (or the first order) of that customer's own
Paywarr subscription, and is marked used together with that invoice: an
invoice that is not saved leaves it waiting. It lasts 60 days, or until a week after the next renewal if that is later. Existing shops keep the biggest pending discount by default. Enable **Save invoice rewards in a queue** under **Who and which gifts** to keep every new win. |
| **A code for a friend** | A one-time code `XMAS-XXXX-XXXX` with N% off a Paywarr subscription's first period, valid 60 days. It is listed in Paywarr → Discount codes. |
| **A code for the customer** | The same kind of code, for the customer to use themselves in the checkout (for example a bigger plan). It shows in the opened door. |
| **A surprise** | 2 to 6 of the gifts above, each with a weight; one is drawn each time a customer opens the door (weights 70, 25 and 5 give them 70%, 25% and 5% of the time). |
| **Random** | A gift from the **gift pool**, drawn for each customer when they open the door: customers get different gifts behind the same door. |
| **A greeting** | Only the text. |

The queue applies the largest unexpired reward to an eligible invoice line.
Only one calendar reward can apply to an invoice, including invoices with
multiple eligible items. A rolled-back invoice keeps the reward available.
A saved invoice that is later cancelled retains the applied reward in history
against that invoice. The other queued rewards remain available. **Queued
reward validity in days** can override the standard validity for new wins.
This does not change the odds or the calendar builder's existing budget.
Customers see the next reward and their saved, applied and expired rewards
on the calendar. The administrator's customer gift report shows the history.

The existing single-discount record is read in place. Its format changes on
the first new win or use. Back up these properties before rolling back to a
release that only reads the legacy single-discount format.


## V2: reward library, odds and the Calendar Builder

The admin page (Paywarr: Events → **Christmas calendar**) has four tabs:

- **Overview**: cards for on or off, the year, published or draft, active rewards, planned doors (and how many can still change), participants, doors opened and the plan's value; **Preview** and **Customer's gifts**.
- **Reward Library**: a link to **Christmas rewards**, the library itself (see below).
- **Odds & Rules**: **Edit odds and rules**, the odds as coloured bars with the active rewards of each rarity, and whether the library and the rules can fill a calendar (errors and warnings).
- **Calendar Builder**: the year's 24 doors as a grid (icon, name, rarity, the gift and its value; door 24 is the big Christmas Eve door), the odds next to the calendar as drawn, and **Shuffle**, **Shuffle one door**, **Lock doors**, **Publish**, **Discard draft**, **Copy a plan**, **Use the ready plan**, **Gift pool** and **Edit** per door. There is no separate Save: every change is kept in the draft at once.

**Preview**, **Customer's gifts** and **Year** are at the top of the page, for every tab. Next to the calendar in Paywarr's menu (Events) are **Christmas rewards** (the library) and **Christmas winners**: every door a customer opened, the newest first, with the customer, the door, the reward, its rarity, when, and its status (Given, Given with its code, Greeting, or Not given: no subscription), with search and filters (year, rarity, door, status). It only shows what happened: a door is opened and given once, in one transaction with the customer locked, so nothing can be given twice from there.

### Christmas rewards (the library)

A reward is a gift the calendar already gives: free days, free requests, a discount on the next invoice, a code, a friend code, a surprise or a greeting. It has a name, a description (the text the customer sees), a rarity, an icon (an emoji) or a picture, a category, tags, a value in free days (for the budget; empty: worked out from the gift) and is active or turned off. **New reward**, **Edit**, **Duplicate**, **Turn off**, search and filters (rarity, kind, active). **Install the starter library** adds the 80 starter rewards (40 Common, 18 Uncommon, 12 Rare, 7 Epic, 3 Legendary) that are not there yet; rewards you have, also changed or turned-off ones, stay as they are, so it can be run again.

There are no upload credits, freeleech or bonus points: Paywarr has nothing to give them with. Combined gifts are not offered; a surprise gives one of its gifts.

### Odds and rules

| Rarity | Default odds | Door 24 by default |
|---|---:|---:|
| Common | 53% | 0% |
| Uncommon | 28% | 0% |
| Rare | 13% | 70% |
| Epic | 5% | 25% |
| Legendary | 1% | 5% |

**How the odds work (shuffle weights, not a chance at each door).** The odds are the weights a **Shuffle** uses when it fills the doors. The doors' gifts are then fixed in the plan, the same for every customer, before December; opening a door does not roll the odds again. So the customer's page does not show the configured odds as a chance per opening: **The odds** there is how this calendar's 24 doors are actually shared out by rarity (a surprise or Random door counts with its own weights, since it draws when it is opened), and door 24 gets its own bars when it draws when opened. A locked door shows nothing of its reward, not in the HTML, a script or any other answer to the browser.

Each set must add up to exactly 100% (two decimals at most, none negative); 0% means a shuffle never draws that rarity. The rules: no reward twice in a calendar (on by default), at most N doors of a kind, at least N Rare, Epic and Legendary doors, and a budget (the calendar's value in free days). The odds are the chance per door; a calendar of 24 doors is one draw and seldom matches them exactly, which the Calendar Builder shows. Nothing changes the odds by itself: when a rarity has no reward that fits, that draw goes to another rarity and the builder says so, and a shuffle the rules make impossible is refused with the reason.

### Upgrading, and this year's calendar

Nothing has to be migrated: V2 keeps everything in the same properties as before (no new tables). An existing plan, such as one made for 2026 before V2, keeps working as it is: its doors without a reward from the library show their gift as before, and customers' opened doors keep what they got. A first shuffle installs the starter library if the library is empty. Existing starter libraries with legacy greeting-only entries receive the ten replacement gifts on shuffle; existing entries and published plans are not overwritten. New starter libraries contain 80 real gifts. Greeting-only entries are excluded from shuffle by default; enable Allow greeting-only rewards in Odds & Rules to include them. Shuffle also excludes gifts disabled in Who and which gifts and gifts that need a subscription when everyone can participate. If no eligible combination fits, change the gift settings or add suitable rewards; the published plan stays intact. Existing fixed and manually planned doors are not silently changed. Doors that a customer opened, or whose day has come, can't be changed by a shuffle or a publish.

### The draft and Publish

Everything in the Calendar Builder (Shuffle, Edit, locks, Copy a plan, Use the ready plan) goes into the year's **draft**; customers keep the published plan. **Publish** puts the draft's doors into the plan, but only doors that no customer opened and, in this year's December, whose day has not come; the rest stay as they are. **Discard draft** throws the draft away. Doors keep a copy of their reward (name, icon, gift, value), and a customer's opened door keeps what they got, so editing or turning off a reward later changes neither. The draft is stored as `calendar-draft-<year>`, the library as `calendar-rewards` and the odds and rules as `calendar-shuffle`.

## The gift pool and Random doors

**Gift pool** (Calendar Builder) is one list of 2 to 10 gifts, each with a
weight, like a surprise's. Until you change it, it is: 1 free day (30), 2 free
requests (25), 10% off the next invoice (20), a 20% code for the customer
(10), a 25% friend code (10) and 5 free days (5). A **Random** door (Edit →
Gift: Random) draws one of the pool's gifts each time a customer opens it, so
customers get different gifts behind the same door. Its rarity is the drawn
gift's, and **Door 24 draws only Rare or better** works on it too. Gifts that
are off are never drawn. **Shuffle** now fills doors from the reward library
(above), not from the pool.

## Rarity and the odds

Every gift has a rarity: **Common, Uncommon, Rare, Epic or Legendary**. By
default it follows the gift's size:

| Gift | Common | Uncommon | Rare | Epic | Legendary |
|---|---|---|---|---|---|
| Extra days | 1 | 2-3 | 4-6 | 7-13 | 14+ |
| Free requests | 1-2 | 3-4 | 5-9 | 10-19 | 20+ |
| Discount or code (%) | 1-14 | 15-24 | 25-39 | 40-59 | 60+ |
| A greeting | always | | | | |

**Edit** on a door (or on each gift of a surprise) can choose a rarity
instead. The customer's page shows **The odds**: the chance of each rarity per
door, from the plan, the surprises' weights and the gifts that are off. The
admin page shows the same numbers at the top.

**Door 24 draws only Rare or better** (under Who and which gifts): when door
24 is a surprise, it draws only its Rare, Epic and Legendary gifts (if it has
any).

## The page

The customer's page shows the year, how many doors they opened (with a progress
bar out of 24), how many they missed (and, when missed doors can be caught up,
how many are ready, and how many of those are from earlier days), today's date,
a **Go to today's door** link, then the 24 doors (Today, Opened, Missed and
Locked look different; door 24 is the big Christmas Eve door). An opened door
shows the reward's picture or icon, its name, its rarity and what it is worth
(e.g. "3 free day(s)"); the door just opened gets a short reveal. Beside the
doors on a computer, and under them on a phone: **Next door in** (a live
countdown to midnight in the shop's time zone, which reloads the page at
midnight; before December it says when the calendar opens, after the 24th that
all doors are out), **Your winnings** (how many gifts, the newest door first, in
its own scrolling box so the page stays short; a code has a **Copy code**
button, and the picture and link show) and **The odds** (Common grey, Uncommon
green, Rare blue, Epic purple, Legendary gold).

The customer calendar has its own Christmas palette, illustrated gifts, snowy evergreen decorations and a winter village on door 24, scoped to the calendar page. It uses local SVG artwork and remains readable in both light and dark site themes. The rest of the site keeps its chosen theme.
Animations stop when the browser asks for less motion, and the snow and other
effects stay with Paywarr Seasons' own settings. The texts are in English and
Danish.

**Gifts that are off** (under Who and which gifts) are never given: a door
with one gives its greeting and tells the customer the gift is not part of the
calendar right now, and a surprise or a Random door never draws it.

**Picture and link:** a picture (PNG, JPEG, GIF or WebP, at most 2 MB) is
uploaded to Paymenter's public storage (`seasons-calendar/`), and the link must
start with `http://` or `https://`. Both show under Your winnings once the door
is opened, the link in a new tab.

The door's text is what the customer sees when the door opens. What a customer
got is stored on the customer, in their properties: `seasons_calendar_<year>`
for the opened doors and `seasons_calendar_discount` for the discount (waiting,
or used with its invoice). The plans and the rules are stored in Paymenter's
properties table (`paywarr-seasons`, `calendar-plan-<year>`, `calendar-plan`
from before 1.6.0, and `calendar-rules`).

[← Paywarr Seasons](seasons.md)
