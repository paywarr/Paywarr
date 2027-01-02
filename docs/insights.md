# Insights

**Insights** (in the console under *Insights*, in the classic admin under *Paywarr: Insights*) shows the shop and its media servers over 30 days, 90 days or 12 months, beside the period before. The heading says how the chosen figure moved, and never why. Press a figure to see it in the large chart: bars for what comes in day by day (weeks over 12 months), a line for what stands. A bar of *Received*, *Hours watched*, *Plays* or *Requests made* opens to show the products or servers it is made of. *As a table* shows the same numbers as text. Every figure leads to the page with its rows. *Export CSV* gives the chosen period day by day, with the figures you may see.

## What each figure means

| Figure | Meaning | Kept each day |
| --- | --- | --- |
| Recurring each month | Active recurring subscriptions, price × number. A year is 12 months; a week is 84/365 of a month. | As it stood at the first count of the day |
| Active subscriptions | Active recurring subscriptions. | The same |
| Received | Successful payments less refunds, by the day of the payment. Paying with credit is not counted twice. | No: always read from the payments |
| Outstanding | What remains on unpaid invoices. | As it stood at the first count of the day |
| Hours watched | Time played, by the day the play began. | When the day is over |
| Plays | Plays of at least two minutes, or marked as watched. | When the day is over |
| Screens at once, highest | The most screens in use, of the times it was looked at. | Through the day |
| Requests made | Titles asked for in Seerr. | When the day is over |

*Who stayed, came and left* compares the customers with an active subscription on the first of a month with those on the next first. It starts with the first whole month after the update; earlier months are not guessed.

*Where the money comes from* shares each payment over its invoice's lines by their price, so the products add up to *Received*. What is no product (credit, a line written by hand) has a row of its own. *Watching much less than before* comes from Paywarr Stats and shows five; the rest are under *Rankings and trends*.

Days are in the shop's time zone. Currencies are never added together.

## Gaps

A day nobody could count is a gap, never a zero. A zero means the service answered zero. If one of several media servers has a gap, so has the sum for that day, because the rest would look like a fall. A period with a gap says how many days it holds and is not compared.

Days missed because Tracearr, Tautulli or Seerr was down are counted later, up to 30 days back. If the source has more than 20,000 plays in the days that are missing, only days that were read whole are kept. What stood on a missed day (income, subscriptions, outstanding, screens) can't be found later.

Watching comes from Tracearr, or Tautulli without it. A Silo server is part of it when Tracearr watches it. A Silo that only Paywarr knows is on *Viewing per server*, not here yet.

## What is kept

One number for each day, figure and currency or media server, in the table `paywarr_daily`. No names, no titles and nothing about who watched what. To count who stayed, the customer numbers of the last first of a month are kept until the next one replaces them.

*What is counted* (needs *Update Settings*) turns the counting or single figures off, sets how often the screens are looked at (5, 15 or 60 minutes) and how long totals are kept (1, 2 or 5 years). A shorter time says first how many days it removes. Turning the counting off removes nothing.

What customers see of their own watching is in Theme Studio.

## Who sees what

| Part | Permission |
| --- | --- |
| Recurring, active, the 90 day forecast, who stayed | View Services |
| Received, outstanding | View Invoice Transactions |
| Watching and requests | View Servers |
| Where the money comes from, how people paid | View Invoice Transactions |
| Watching much less than before | That of Paywarr Stats (*View viewing data* and View Services) |
| Needs a person | That of each page it leads to. In the console a link with their number; the classic admin lists them here |

The busy hours come from the plays of the last 30 days, at most 3,000, and the page says so when there are more. Hours with fewer than five people are hidden.

Charts are made by `Chart::plot()` (`extensions/Servers/Paywarr/Chart.php`) and shown with `Report::part('chart', …)` (`Admin/Report.php`, views in `resources/views/admin/parts`), here and under Viewing. Lines are straight from day to day and broken where a day was not counted. Bars begin at zero; a line that stays high begins just under its lowest value, because a change of 2% can't be seen from zero. Use these parts for every new chart in the admin.

## Explore

**Insights → Explore** shows the same figures together, each as a small chart. Point at a day in one of them, with the
mouse, a finger or the arrow keys, and every chart says what it was that day (12 months: that week). A figure that was
not counted that day says so. Press a figure's name to open it on Insights. Each chart can be read as a table.

Under them are the ten customers whose viewing moved most, those who watch less first (Paywarr Stats, for those who may
see it), when the servers are busy, and **Income by product**: what was received each day, stacked by product. Four
colors at most; from the fifth product the smallest are together as *Other*. The stacks add up to *Received*.

A person sees only the figures whose own page they may open, as on Insights.
