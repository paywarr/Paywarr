# Media experience

What a customer design may show of the customer's media servers, where the data comes from and how the designs share it.
Paywarr stays a shop for anything: without a media server every part here is empty, and a design draws nothing for it.

## One layer, many designs

```
Plex, Jellyfin, Emby, Silo · Tracearr or Tautulli · Seerr · Sonarr and Radarr · Paywarr Stats
                    │
        extensions/Servers/Paywarr/Concerns/MediaExperience.php   (reads, checks whose it is, keeps)
          │                                   │
   app('wizarr.media')                 mediaMore($user)
   with the page, nothing asked        after the page, GET /paywarr/dashboard/more
          │                                   │
 themes/paywarr/data/media.php         views/media/more.blade.php of the design
          │                                   (without one: Paywarr's own cards)
 views/media/board.blade.php and any other view
```

A design never asks a server, reads a connection or decides who may see something. It gets arrays and arranges them.

### With the page

`(require base_path('themes/paywarr/data/media.php'))()` gives the same keys in every shop:

| Key | What |
| --- | --- |
| `sells` | Whether the shop sells access to media servers at all |
| `services` | The customer's subscriptions: `name`, `status`, `ends`, `extra`, `streams` (at the same time), `seats`, and `servers` with `name`, `type`, `users`, `open`, `create`, `up`, `uptime` |
| `actions`, `checklist`, `notices`, `planned` | What needs doing, the first steps, messages and planned maintenance |
| `links` | `requests`, `stats`, `devices`, `help`, `report`, `discord`: each `[label, address]`, only where it works |
| `community` | Invitations, gifts, challenges and the like |
| `started` | Whether the customer has something to go on with: true, false, or null when that is not known yet. For what stands there until the second part is in |
| `later` | The address of the second part, or null when there is nothing to wait for |

`up` is null when the monitor has not looked lately. Say nothing then; it does not mean "running".
`themes/paywarr/data/subscriptions.php` joins the subscriptions with every other service the customer has, in the order
to show them; `themes/paywarr/data/talk.php` gives the latest conversation with support.

### After the page

Put `@include('parts.media.later', ['url' => $media['later']])` where the rest should
come, and bring `views/media/more.blade.php`, which gets `$media`:

| Key | What | Needs |
| --- | --- | --- |
| `playing` | What plays on the customer's own users: title, episode, device, how far, `id` to stop it (empty for what Silo itself reports: Paywarr cannot stop that) | Tracearr, Tautulli or Silo |
| `streams` | How many may play at the same time, when one subscription says so; else 0 | Nothing |
| `servers` | Name and type of each media server, as in `services` | Nothing |
| `shelves` | `continue`, `next` (the next episode of each series, from Jellyfin itself), `seen` (the last week, with the time in `at`), `because`, `new`, `popular`, each with posters | Tracearr, Tautulli or Silo; `continue` and `next` also from a Jellyfin (10.9 or newer) that Paywarr keeps the users on |
| `episodes` | New episodes of series the customer follows | Same |
| `requests` | Their own requests, the step each is at (1 asked, 2 on its way, 3 ready, 0 neither), its `steps` and what is left; `unread` when a service did not answer | Seerr |
| `library`, `libraries` | What is in the libraries the subscription gives access to | Tracearr |
| `coming`, `comingUrl` | What comes out soon | Sonarr or Radarr |
| `stats` | The last 30 days, day by day, series and streak | Paywarr Stats |
| `states` | How far `playing`, `plays` (the shelves) and `coming` can be trusted: see below | Nothing |

`steps` (`RequestSteps`) are asked, approved, handled, download, import and ready, each with `name`, `state` (`done`, `now`,
`todo`, `failed` or `unknown`), `text` and `percent`. They come from Seerr, which reads the queue of Sonarr and Radarr when
that is switched on there. A step nobody reported is `unknown`: draw it as that, never as done or as not begun.

`/paywarr/watch` shows all of this on one page; a design may draw it itself (`customer/watch` and `customer/watch-more`,
see [the contract](theme-contract.md#drawing-one-of-them-yourself)).

Each of `states` has `state` and `at` (a time, or null):

| State | Means | Say |
| --- | --- | --- |
| `ready` | A fresh answer | Nothing |
| `old` | The service does not answer now; this is its last good answer, from `at` | From when it is |
| `away` | It does not answer and nothing is kept, or one of several is missing | Not known right now. Never "nothing" or 0 |
| `none` | No service is connected for it | Leave the part out |
| null | Not asked yet | Nothing |

A part that belongs higher up on the page carries `data-place="ID"`: it takes over what the element with that ID holds.
Put something there with the page that is true without it, such as the next renewal, so nothing jumps and nothing is empty.

Stopping a stream is `@include('parts.media.stop', ['stream' => $row])`. It posts to *My devices*, which checks again
whose stream it is.

A design with `media/more` gets nothing from Paywarr's own dashboard hook, so nothing is shown twice. It must still
print the hook. A design without it keeps the classic cards, and nothing changes for it.

## Whose data it is

- A play belongs to a customer when both the user name **and** the server match a subscription of theirs. Two customers
  called "anna" on two servers never see each other's plays.
- A server is known by its **ID in Tracearr** (`playServers()`), so a new name in Paywarr or in Tracearr changes nothing.
  Paywarr finds the ID once, when exactly one server of the same type has the same name on both sides, and keeps it. An
  admin can choose it instead: *This server in Tracearr*, on the server under Connection. That choice comes first.
- Nothing is guessed. Two servers on one ID, one name for two servers, two servers that changed names with each other, or a
  chosen server that is gone: not certain, so its customers see nothing here, and the health check says which server to
  choose. "The only Jellyfin in Tracearr" is no proof either. A server with another address is a new server.
- A play that has a server ID is matched by that alone. The name counts only for a play without an ID, and for a server
  that is not linked (`serverMarks()`, `rowMarks()`).
- Tracearr's public API does not give the media server's own machine ID. That is why the link is Tracearr's ID.
- My stats also finds a customer by the media server's own user ID, which Paywarr keeps. Not for Silo: every Silo numbers
  its accounts from 1, so its ID counts together with the server only.
- Silo is asked itself, by its own account number, for every customer whose Silo the play source does not watch or cannot
  answer for (`siloUsers()`). Silo renamed fields on 19 November 2026; `SiloClient` gives both versions the new names.
- Tautulli watches one Plex server, and Plex user names are unique: there the name is enough.
- Mails about new episodes and new devices, challenges and "Watch something" follow the same rule
  (`deviceAccounts()` and `playOwners()` in `Concerns/Devices.php`). Use them; never compare user names yourself.
- A stream limit counts the customer's own server. Only when that server is not linked to one in Tracearr does the
  user name decide, because the limit would otherwise stop working. The customer is not told what was playing.
- Shelves show titles only from libraries the subscription gives access to.
- Paused and ended subscriptions give no way in.

## Pictures

Every picture comes through Paywarr (`/paywarr/poster/{key}`), so no address, key or title of a server reaches the page.

- **Who may fetch it.** Only the signed-in customer it was shown to (`givePictures()`), checked before what is kept, and
  answered with `Cache-Control: private`. The selection for visitors is public while that setting is on.
- **Kept a day** by Paywarr and by the browser. A picture a server did not have is not asked for again that day.
- **Wide pictures** are on `shelves.continue` only: `backdrop` and `backdropSet` (720 and 1440 wide, for `srcset`), or
  null. The media server makes them that size. Tracearr passes on posters only, so they come from the media server itself
  (Plex, Jellyfin, Emby) or through Tautulli. Silo has none: it does not say where they are.
- A design draws without: `backdrop` null means the poster, and a picture that fails leaves the design's own surface.
  Give each `<img>` its size, `loading="lazy"` and `sizes`, and the words outside the picture.

## Switches

Each part has a switch in Theme Studio, under **Dashboard → Media servers** (`themes/paywarr/data/media-fields.php`), the
same in every design. A part that is off is not asked for. A design does nothing for it: the part is empty.

## How often a server is asked

| What | Asked |
| --- | --- |
| Everything with the page | Never: only what Paywarr has kept |
| Everyone's plays of the last 30 days | Once in 5 minutes for all customers together |
| New and popular titles | Once an hour |
| What comes out soon | Once in 30 minutes for each Sonarr and Radarr |
| What plays now | Once in 15 seconds for all customers together |
| Which servers the play source watches | Once in 5 minutes |
| What a customer started and what comes next, from Jellyfin | Once in 10 minutes for each customer who looks |
| A customer's requests | Once in 5 minutes for each customer who looks |

These answers are shared (`Shared.php`). An answer that got old is shown at once and asked for again after the page is
sent, so a slow service does not delay a page that has something to show. When a service does not answer, its last good
answer stays for a day (what plays now: a minute) and the service is left alone for a minute. What customers used within
a day is also renewed every hour. A new address or source drops what the old one said. The very first question, with
nothing kept, is asked while the customer waits for the second part of the page. Whose a row is, is checked each time it
is read, never when it is kept.

A part that fails or takes too long is left out and logged; the others are shown. Several Tautulli count as one: when one
of them is down, all keep the last good answer.

Plex progress comes from the configured Tracearr or Tautulli source. A Plex connection alone gives customers a way into
Plex. Jellyfin 10.9 or newer also reads resume progress directly for the linked Jellyfin user. Resume and Next Up are
independent. Continue watching shows known progress even if a title's artwork is unavailable.

Watch checks configured direct Jellyfin connections through Jellyfin's authenticated system endpoint, independently of
playback monitoring. A refused API key leaves the connection status unknown. The check is per configured connection,
including additional servers on a subscription, and does not create outage announcements. Active Jellyfin playback and
position for the linked user can also come from native sessions when a connected playback monitor does not cover that
server. Native sessions are read-only and do not supply historical playback events.

### Tracearr account mapping

Tracearr's public v2 `streams` endpoint serves the connected media servers. Its `username` is an
identity display label and may differ from the actual media username. Paywarr resolves it through
`users` on the same Tracearr server ID. Ambiguous labels are left out. History uses the per-server
account ID that Tracearr returns with each play. Where Paywarr has the media account's own ID and a
linked Tracearr server, it uses those IDs to retain access after a rename and reject namesakes on
another server. Older grants can still use the uniquely matched account name on their server.

If Watch, My devices or Check my playback has no matched live Jellyfin session, a direct Jellyfin
connection can supply the linked account's session. A connection with a matched external session
is read from the external source only. This fallback does not add plays to My stats. Direct Play,
transcoding, resolution and bitrate are shown where the source reports them.

In Integration Center, run **Test** on Tracearr for a timestamped sample of the live feed and the
account directory. Zero active streams, an unavailable endpoint, denied access, and unresolved
accounts are distinct results. The sample contains counts only. Check **This server in Tracearr**
on the media connection if its automatic server link is missing.

### How fresh playback and history are

- **Check my playback** reads Tracearr or Tautulli, native Silo, and any needed native Jellyfin
  sessions on each request. Responses are private and non-cacheable. The route allows 20 requests
  per minute. A missing or failed live read does not wait for a scheduled synchronization job.
- **Watch** shares a live sample for 15 seconds and can keep the last answer for up to 60 seconds.
  Continue watching keeps its per-customer shelves for 10 minutes (one minute after a failed read).
  Its shared playback history is fresh for five minutes and is also refreshed by the hourly job
  when it has recently been used. Native Jellyfin Resume and Next Up are independent of Tracearr.
- **My stats** and normal history refresh on a visit after the 10-minute TTL, or after one minute for
  empty or incomplete statistics. The explicit full history can be kept for one hour. My stats
  reads Tracearr's counted playback history and aggregates. Native Jellyfin Resume can show a title
  before Tracearr has counted it, and does not add a play to those totals.
- In the [upstream Tracearr revision verified for this integration](https://github.com/connorgallopo/tracearr/blob/99efdb9a628258d0db1afb245edcdd889d081e9b/packages/shared/src/constants.ts#L516),
  the live poller uses three seconds when active and ten seconds when idle. Tracearr initializes
  duration on stop and counts segments with at least two minutes of measured playback or a watched
  flag. Its daily-play aggregate has a 15-minute materialization policy and can also read recent
  unmaterialized data. Those figures describe upstream defaults, not a measured delay on a shop.

## What the servers cannot do

| Wish | Plex | Jellyfin | Emby | Silo |
| --- | --- | --- | --- | --- |
| Way in to the server | Yes | Yes | Yes | Yes |
| Straight to the title | Opens Plex | Yes | Opens Emby | Yes |
| Start at the minute they stopped | The app does it | The app does it | The app does it | The app does it |

Paywarr does not keep Plex's machine identifier or Emby's server ID, which their addresses to a title need. An item says
`direct` when its address leads to the title. Write "Continue in …" only then, and "Open …" otherwise.
Playing itself always happens in the media server's own app.

## Which designs draw it themselves

| Design | Media parts |
| --- | --- |
| Crimson | Its own, all of them: a cinema with the started title across the screen, and a wall of the others |
| Paywarr Default | Its own, all of them |
| Meridian | Its own, all of them: started titles as discs in shadow as far as they are seen, requests that cross a line for each step, and moons |
| Nova | Its own, all of them: what was seen and what comes stand on their days in one river of days, and a request is a channel with a lock for each step |
| Ember | Its own, all of them: started titles as tickets with what is left on the stub, a stamp for each step of a request, and four weeks as coals |
| Jade | Its own, all of them: one deck for the started titles, a lamp for each step of a request, and the servers in their subscription's unit |
| Every other design | Paywarr's classic cards, from the same data |

## Plan for the other designs

Meridian is the design called Eclipse in planning. Each of the four gets its own idea of a media server,
from what the design already is. None gets Crimson's rack, shelf, cells or dock.

| | Meridian ("Eclipse") | Nova | Ember | Jade |
| --- | --- | --- | --- | --- |
| The idea | The days ahead are a night sky | Time is a place you scroll through | What you have is what you carry | Your services are instruments in a rack |
| Services and servers | A ring for each service in one dial | A stream for each, narrower the less is left | A card in a wallet, punched for each day used | A unit with a gauge, its servers and the ways in |
| Keep watching | Discs in shadow as far as they are seen | One title with its strand; what was seen stands on its evening | A ticket each, with what is left on the stub | One deck |
| Requests | A line that crosses a meridian for each step | A channel with a lock for each step | A stamp for each step | A lamp for each step |
| History | The last 30 evenings as moons | The last week in the river | Four weeks as coals | Gauges |
| Stays | Top menu, champagne, rings | Deck, northern light, strands | Rail and page finder, copper | Plates, seams, silver |

### Phases

1. **Crimson and this layer**: done. The data is proven in one design before others depend on it.
2. **Meridian**: done.
3. **Nova**: done.
4. **Ember**, then **Jade**: done.
5. **Clean-up**: when all four draw it themselves, decide whether the classic cards stay for the remaining designs.

One design is one pull request, with pictures for the owner to approve before the code. Each is done when:

- the shop without media servers looks as before, in pictures and in `docker/theme-test.cjs`;
- every part is gone when its data is, with no empty frame;
- the design adds no request to a server and no code that decides who sees what;
- what is new can be set in Theme Studio, and movement has Full, Calm and Off;
- it holds at 320 to 1920 px in Chromium, Firefox and WebKit, and on a real iPhone;
- the words of the trade are only in `views/media/`.
