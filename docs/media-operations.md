# Media operations

One staff page that follows a request from asked for to ready, under System → Media operations. It needs at least one of
Seerr, Sonarr and Radarr under Connections; each adds what it knows, and any number of each can be connected.

## What each part comes from

| Shown | Read from | Joined by |
| --- | --- | --- |
| Asked for, approved, declined, failed, ready, removed | Seerr, or the shop's own record for products that ask Sonarr and Radarr themselves | The request's ID on that very Seerr |
| Sent on, not monitored, not released, episodes there | The film or series in Sonarr or Radarr | TMDB or TVDB ID |
| Downloading, blocked, stalled | Their queue, else what Seerr last saw in it | TMDB or TVDB ID and season; an own episode by its number in that Sonarr |
| The last download failed | Their history since the request | The same |
| Customer | The Seerr account Paywarr made for a subscription | The account and the Seerr. Never the name |

## The services around them

| Connected | Shown | Read from |
| --- | --- | --- |
| Lidarr | Blocked, failed and stalled downloads, and room on the disks, as for Sonarr and Radarr. It takes no part in requests, Coming soon or the quality editor | Its queue and disks (API v1) |
| Prowlarr | How many indexers can be used, which ones are left alone after a failure and until when, and its own warnings | Indexers, their status and health (API v1) |
| Bazarr | Missing subtitles, providers it does not use now and why, and its own warnings | Status, badges, providers and health |
| Uptime Kuma | How many monitors are up, and which are down or being tried again. Planned maintenance is no problem; groups are not counted | `/metrics`, with an API key. Newer versions have to turn on the Prometheus API |

Each is connected under Connections, as many as you have, and is only read. No address of a monitor and no setting of an
indexer is shown or kept: they can hold keys. Uptime Kuma's API key gives read access to its numbers only. The *Uptime
monitor* connection is the other way round: there Paywarr tells a monitor that it is alive.

## How titles are joined

Titles are never compared. A step no service reports says *Not reported*, and a later step does not prove an earlier one.
A file in Sonarr or Radarr reads *Added to the library*; only Seerr says *Ready*. With several Radarr servers that have the
title, such as one for 4K, it is there when all of them have the file.

## What needs a person

- A request that waits for approval, or that Seerr could not send on.
- A failed or blocked download, or one without progress across two hours of checks.
- A title that Sonarr or Radarr has but does not monitor.
- A released, monitored title asked for at least seven days ago with nothing downloading. This is said only when the whole queue was read.

## Limits

- Of each Seerr: the newest 100 open and the newest 100 failed requests, and the newest 30 of all. When there are more, the page says how many.
- Of each Sonarr and Radarr: 500 downloads and the newest 250 events. When the queue is longer, the page says so.
- Answers are kept for a minute, titles for ten. When Seerr does not answer, its last good answer is shown with its age.
- Prowlarr, Bazarr and Uptime Kuma: at most 20 problems each; the rest are counted. Their answers were checked against their source code, not against a running service.
- Requests made in Silo itself are not shown.

## Who may do what

The page needs `admin.servers.view`. Approve, decline, send again and search again need `admin.servers.update` and are
written to the log with who did it. Who asked is shown only to staff with `admin.users.viewAny`. The state of a request is read
again before it is changed, so two people can't answer the same one twice.
