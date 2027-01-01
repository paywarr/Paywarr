# Paywarr Stats

**Every customer's own watch statistics, on a page in the Paymenter client area.**

![The "My stats" page](../screenshots/stats.png)

Paywarr Stats is a Paymenter extension that comes with Paywarr (in this
repository, and in the Docker image). It adds **My stats** to the client
area. [Tracearr](https://github.com/connorgallopo/tracearr) (or Tautulli for
Plex) collects what is watched on your Plex, Jellyfin and Emby servers, and
[Silo](https://github.com/Silo-Server/silo-server) records it itself; Paywarr
Stats shows each customer their own part of it:

- **A period**: 7, 30 or 90 days, or 12 months, beside the one before it; one server or all. First its watch time, the
  title watched most and the longest day. Then every play at the time it was on, a column for each day (12 months: bars
  for each week), series and movies apart. Each day can be read with the pointer, a finger or the arrow keys, and as a
  table. The titles are posters as large as the time they got; pressing one leaves only its plays lit
- Under it: genres, devices, how much plays as it is or is converted, the hours of the week, the title that filled each
  of the last twelve months, and a year day by day. Every day, title and device opens the plays behind it.
  A part the source gives no figures for is left out. Days that were not read are left open, never counted as nothing,
  and such a period is not compared. In Theme Studio (**My stats**) you choose the parts and their order; movies and
  series are always the posters, before the other parts
- Watch time of all time, with movies and episodes watched, their current and longest streak, and the show they have
  nearly seen all of
- Their shows, with posters and how far they are ("14 of 18 episodes")
- What they watched recently, with posters: each show or movie once, with
  episode, date and how much of it
- **See all**: every play they made, with search, period or dates, server and
  movies or episodes, 25 to a page
- **Check my playback**: for what they play right now, whether it plays
  directly or is converted, why, and what to do about it
- In December and January, their year in review (also by mail in the first
  week of December)

For you, in Paymenter's admin: a **Stats overview** of everyone together, and
pages **per customer** (what they watch, when, on which apps and devices,
what they paid, requests, Discord and tickets), **per media server**, and
**rankings and trends** (who watches less than before and may be about to
stop). See [the admin pages](stats-admin.md).

Customers log in to Paymenter as usual and need no Tracearr or Silo admin
account. Paywarr knows which media server users belong to which customer;
Paywarr Stats reads that, so it only works next to Paywarr.

## Playback diagnostics and overview cards

On **Stats overview**, **Streaming now** shows the playback method and details
reported by Tracearr or Silo. Tracearr can also report live buffering. When it
reports transcode speed below real time during buffering, the card highlights
that measurement. In **Viewing per customer**, a device estimate uses 60 days
of plays and appears after at least five measured sessions on the same app
and device.

Use **Edit widgets** on the staff overview to drag its summary cards or move
them with the arrow buttons. Card width and order are saved for the current
staff account in the browser.

## What it needs

| | |
|---|---|
| **Paywarr** | Installed and set up ([Setting up Paywarr](setup.md)) |
| **[Tracearr](https://github.com/connorgallopo/tracearr)** | For Plex, Jellyfin and Emby: running and connected to your media servers, reachable from Paymenter (it can stay on your own network). For Plex, Tautulli works instead |
| **[Silo](https://github.com/Silo-Server/silo-server)** | For Silo: nothing extra, Silo records plays itself. Paymenter needs to reach Silo and an API key |

You need Tracearr, Silo or both, depending on what your customers use.

## Setting it up

Paywarr's `install.sh` copies Paywarr Stats into Paymenter together with
Paywarr, and the Docker image has it already.

1. **Make the keys:**
   - Tracearr: Settings → Data & API → API → **Generate key**. It starts with
     `trr_pub_` and can only read.
   - Silo: Admin → API Keys → **Create API Key** on your admin account. **Full
     access** gives everything; a key with only `admin:monitor:read` gives the
     numbers and history but no posters or genres. The key Paywarr uses for
     Silo works too.
2. **Install it in Paymenter:** Admin → Extensions → **Available Extensions** →
   Paywarr Stats → **Install**.
3. **Connect the source in Paywarr, not here:** Tracearr or Tautulli as a
   connection (Paywarr → Settings → Connections, or the Integration Center), and
   each Silo server under Servers. Paywarr Stats reads them all, several Silo
   servers included. Then open Paywarr Stats, turn on **Enabled** and save.

**From before:** a shop that filled in an address and key for Tracearr or Silo
in Paywarr Stats itself keeps them, and they still win. Health → Checks has
**Move Paywarr Stats' addresses**: it says what changes first, and can be put
back for 30 days. What is exactly the same as in the shop is removed by itself.
A Silo is only moved when the shop has a Silo server with a key.

**My stats** then appears in the client area menu and in the top bar, next to
Home and Shop, for customers with a Paywarr subscription.

If Watch shows a Jellyfin title but My stats does not, check whether Tracearr
has the title in its playback history after stopping the session. Watch can
use Jellyfin's resume point before a play appears in Tracearr. When Stats uses
its own API key for the same Tracearr URL, it can reuse the linked server ID
and still reads the history with its own key for Plex, Jellyfin, Emby and Silo
when they are connected through Tracearr. If Stats uses a different
Tracearr URL, check which server and account that instance reports.

## Updating

Paywarr Stats updates with Paywarr: `git pull` and `bash install.sh` in the
Paywarr folder, or a new Docker image ([Docker and Unraid](../docker/README.md)).

**Coming from the separate Paywarr Stats repository** (`/opt/paywarr-stats`)?
Nothing to move: Paywarr's `install.sh` puts Paywarr Stats in the same place,
and its settings stay. The old folder `/opt/paywarr-stats` is no longer used
and can be deleted.

## More

| | |
|---|---|
| [Stats overview, admin pages and reminders](stats-admin.md) | The year in review, the staff overview, the admin pages per customer, per server and trends, and reminding customers who watch nothing |
| [How it works](stats-how-it-works.md) | Where the numbers come from, and troubleshooting |
| [Changelog until 1.28.0](stats-changelog.md) | What changed while Paywarr Stats had its own repository |

[← Paywarr](../README.md)
