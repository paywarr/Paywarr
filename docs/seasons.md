# Paywarr Seasons

A second extension in this repo (`extensions/Others/PaywarrSeasons`) that adds
seasonal effects to every page of the shop, and a Christmas calendar for
subscribers. It works with any theme.

## Turning it on

It is in the Docker image, and `install.sh` copies it into Paymenter. Then:

1. Admin → Extensions → **Install Extension** → Paywarr Seasons → **Install**.
2. Open it, turn on **Enabled** and save.
3. Everything else is on one page, **Seasons**: Paywarr Console →
   Experiences → Seasons, or *Settings* on Seasons in the Integration Center.
   In the classic admin: Paywarr: Mail and offers → Seasons.

## The page Seasons

| Tab | |
|---|---|
| **Overview** | What shows in the shop now, what decides it, what comes next, and the way to the Christmas calendar, rewards, event cards and votes |
| **Effects** | The usual effect: *Automatic* by date, *One effect*, or *Off*; and every effect to look at |
| **Schedule** | Planned effects, and the next twelve months with the effect of each day |
| **Settings** | Intensity, pages, what settles, the waffle, and the visitors' own button |

**What decides:** a planned effect comes before the usual one, also when that is
Off. When two planned effects overlap, the one that started last shows, and the
list says which one waits. Visitors who turned effects off, or ask their device
for less motion, never see any of them.

**The preview** beside the tabs is the shop's own front page with the effect,
on a phone or a computer. It follows every change before it is saved. Nothing
in it can be clicked, and only staff can open it. For an admin who asks for less
motion it waits for *Play*.

Changing the settings needs the same permission as changing an extension;
planned effects need the one for changing services, as before.

## The effects

| Effect | Automatic |
|---|---|
| ❄️ **Winter**: snow | 2 January to the end of February |
| 💖 **Valentine's Day**: hearts | 7 to 14 February |
| 🐣 **Easter**: eggs and chicks | Palm Sunday to Easter Monday |
| 🌸 **Spring**: blossom petals | March to May |
| 🦋 **Summer**: butterflies | June to August |
| 🍂 **Autumn**: falling leaves | September to November |
| 🎃 **Halloween**: bats, ghosts and pumpkins | 24 to 31 October |
| 🎄 **Christmas**: snow and stars | 1 to 30 December |
| 🎆 **New Year**: confetti and fireworks | 31 December and 1 January |

Dates follow the shop's time zone (Paymenter's own setting).

- **Light:** one transparent canvas over the page, with the device's own
  emoji. Nothing to download, and it pauses when the tab isn't visible.
- **Depth:** near flakes and leaves are bigger and faster, and move more when
  the page scrolls.
- **It settles:** snow drifts at the bottom of the screen, and leaves, petals,
  eggs, pumpkins and confetti land and stay.
- **A waffle sweeps up:** when enough has settled, a little waffle walks by
  with a broom, dressed for the season (and sets off a rocket at New Year).
- **Out of the way:** clicks go straight through, there are fewer particles on
  a phone, and visitors who ask their device for less motion never see it.
  A small button in the bottom left corner (on a phone or tablet: in the footer) turns it off for that browser.
  The script is a file of its own that the browser keeps (its address
  changes with each new version), and it stops when Paymenter moves to a page
  where the effect doesn't show.

## Settings

| Setting | |
|---|---|
| **The usual effect** (tab Effects) | *Automatic*, *One effect* all year round, or *Off* |
| **Intensity** | Calm, Normal or Lots |
| **Pages** | *Every page* (default), *Every page except paying* (cart, checkout, invoices, credit, payment methods, upgrades), or *The front page only* |
| **Let it settle at the bottom** | Snow drifts and things that land and stay (on by default) |
| **A waffle sweeps it up** | The waffle with the broom (on by default) |
| **Let visitors turn it off** | The button in the bottom left corner, or in the footer on a phone or tablet (on by default) |

They are the extension's own settings, as before 1.9.0: an update changes
nothing. Paymenter's page for the extension keeps the switch for the whole
module and a link to Seasons. The Christmas calendar is turned on and off on
[its own page](christmas-calendar.md).

## Event cards

Seasons → **Event cards**: a card with a title, a few
words, an emoji and an optional button (a page in the shop such as
`/paywarr/help`, or an `https://` address, which opens in a new tab). Choose
**where** it shows: the shop (right under the top of the front page in
Paywarr's theme; where other themes show the front page's extras), the
customer's dashboard (where the Christmas calendar's card is), or both. It
shows from **Starts** to **Ends** in the shop's time zone and goes away by
itself. When several overlap, the one that started last shows. An event card
is for now; for news customers can find again, use Paywarr → What's new.

The list says whether each is *Planned*, *Showing now* or *Over*. **Copy**
makes the same card for another time (next year by default).

## Planned effects

Seasons → **Schedule** → *New planned effect*, or *Plan this effect* under the
preview: an effect for a period, e.g. confetti on your birthday or snow for a
weekend, on the pages you choose (or the pages from the settings). While it
runs it comes before the usual effect; afterwards that is back by itself.
**Copy** makes the same for next year.

## Votes

Seasons → **Votes**: a question with 2 to 6 answers, e.g. "Which costume
should the waffle wear?". While it runs it is on the dashboard of signed-in
customers; with **Only customers with an active subscription** only those
subscription can answer. Each customer votes once (also with several clicks
at the same moment) and sees what they voted. The result shows when the vote
has closed, for as many days as you choose (14 by default). The list shows the
votes so far; once someone has voted, only the times can be changed.

## Moving from the separate Paywarr Seasons repo

Nothing to do: the extension has the same folder and name, so its settings and
the calendar's doors are kept. Its version goes on from 1.3.0. Paywarr Seasons
is only made here now: 1.6.0 (in Paywarr 2.25.0) and later have everything from the
separate repo and more, so that repo and its image are no longer needed. A
calendar plan from before stays and is used for every year until a year gets
its own.

[← Paywarr](../README.md)
