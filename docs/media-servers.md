# Media servers

Create one Paywarr connection per media server. Each connection uses the media
server’s API directly.

## Jellyfin and Emby

Paywarr talks to Jellyfin or Emby itself, and the customer makes their user
**in the client area**: after paying, "Create your user" opens a page in your
shop where they choose a user name and password. There is no link to lose or
expire for anybody else: only that customer, signed in, can open it.

**Setup:** **Admin → Servers → New server**, extension **Paywarr**:

| Field | Value |
|---|---|
| Connection type | **Jellyfin** or **Emby** |
| Internal URL | How Paymenter reaches it, e.g. `http://192.168.1.10:8096` |
| Customer URL | Where customers watch: the "Open" button |
| API key | Jellyfin: **Dashboard → API Keys**; Emby: **Settings → API Keys** |

**Test Connection**, then a product on that server with the libraries it
gives. What happens:

- **Paid:** "Create your user" in the client area and the welcome mail. The
  user gets only the product's libraries (none chosen: every library).
- **Overdue:** the same user is disabled; **paid again:** enabled.
- **Ended:** the user is deleted.
- **Forgot the password:** "Reset password" opens the same page, where they
  choose a new one (the link works once, for a day).
- Administrators on the media server are never changed, and not even listed.

To offer both Jellyfin and Emby, add a separate Paywarr connection for each.

## Plex

In **Admin → Servers → New server**, select the **Paywarr** extension, set
**Connection type** to **Plex**.
Use **Sign in with Plex** next to **Internal URL** to sign in as the Plex
server owner. Return to Paymenter, continue, and choose a reachable address.
Save the new server when the form is filled.

For manual setup, enter the internal Plex server URL, the address customers
use to watch (for example `https://app.plex.tv/`), and the server owner's token
in **Plex token**. The PHP installation must include SimpleXML. Test the
connection and select the libraries on the product.

After payment, the customer opens **Get Plex access** in Paywarr and enters
the email address of their Plex account. They accept the invitation in Plex.
Before acceptance, **Manage Plex invitation** on the subscription shows its
status and lets the customer edit the email, resend or cancel. Paywarr withdraws
the previous Plex share before sending another one for the same seat. The
subscription stays available if Plex rejects the new invitation. Once accepted,
changes to the account still go through support.
Admins can issue the Paywarr link from **Paywarr → Invitations**. Suspension
revokes the Plex share. When payment resumes, Paywarr shares the same libraries
with the same account again. Plex may require the customer to accept again.
Ending the subscription removes its share.

Use **Paywarr → Plex share audit** to compare Plex shares with subscriptions.

**Friends you shared with yourself.** Plex friends that already have this
server shared, outside Paywarr, show under **Paywarr → Media server users**
like Jellyfin and Silo users. Link one to a subscription, keep, disable
(removes the share) or delete them there. A friend linked to a subscription
gets the same libraries again after an unpaid period; when Plex did not say
which libraries they had, they get all of the server's. A friend whose share
you remove in Plex disappears from the list.

**Administrators and owners are never listed** on any media server (the Plex
server owner, a Jellyfin or Emby administrator, a Silo admin or owner), so
Paywarr can never switch them off or delete them.

## Several direct servers on one subscription

Create a Paywarr connection in **Admin → Servers** for each media server.
Assign the main connection to the product, then choose **Additional media
servers** in the product’s server settings. Select libraries under
**Libraries on additional servers**. Each selected server without a library
selection uses its own default libraries. Every customer who buys the
product receives a separate invitation per server. Suspension, resumed payment
and cancellation apply to those servers too. Silo’s paid request packages
use the main connection when it is Silo.

Removing an additional server changes what new customers see under **Included**
and what new subscriptions receive. A provisioning retry or payment resumption
keeps previously granted additional servers, while a paid upgrade still applies
the new subscription options. Watch links use the customer URL of each grant.
Plex can also open at `https://app.plex.tv/` when no customer or product URL is set.

## Silo

[Silo](https://github.com/Silo-Server/silo-server) has invitations and account
management of its own. Paywarr tests its integration against the published
Silo API contract.

**API key.** In Silo: **Admin → API Keys → Create API Key**, label `Paywarr`,
access **Full access**. The key belongs to your admin account. A key with only
the `admin:users` scope is not enough: Silo keeps invitations, password reset
links and the library list outside that scope.

**Server in Paymenter.** **Admin → Servers → New server**, extension **Paywarr**:

| Field | Value |
|---|---|
| Connection type | **Silo** |
| Internal URL | Silo's own address, e.g. `http://192.168.1.10:8090`. Not the Jellyfin-compatible port (8096) |
| Customer URL | Where customers watch, e.g. `https://silo.yourdomain.com`; the "Open" button |
| API key | The key from Silo (starts with `sa_`) |

Silo makes the invitation links itself, from the public address set in Silo,
so check that address there too. Create the product as usual and choose
**Silo** as media server; the libraries are Silo's.

| Happens in Paymenter | In Silo |
|---|---|
| First invoice paid | A one-time link invitation for an ordinary account (never an admin), with the product's libraries |
| Invoice overdue | The account is disabled (same account, same history); an unused link is revoked |
| Paid again | The account is enabled again; a revoked link is replaced by a new one, by mail |
| Cancelled | The account is deleted |
| Forgotten password | "Reset password" opens Silo's own reset link |
| Expired link | "Get a new invitation link" |

Good to know:

- Set invitation expiry in Silo. The product's invitation expiry applies to
  Plex, Jellyfin and Emby links.
- Choose an optional **Silo access group** in the product's Server tab. No selection uses Silo's default; a removed selection prevents the invitation instead of silently assigning a different group. Group IDs are specific to their server.
- Set download and live TV permissions on the Silo access group or account.
- In **stop** mode, a positive product stream limit becomes a native per-account Silo override, even without Tracearr or Tautulli. Removing the managed cap restores the prior account override (including inherited policy). Warn mode does not silently block playback; aggregate limits across multiple accounts/servers still need monitoring.
- **Requests on Silo** are Silo's own, not Seerr: the same `requests` option and
  request packages (see *Request packages*) switch them on per account with
  the package's limit (`5` = 5 requests a week, `10/30`, `unlimited`, `yes` =
  Silo's default limit). Without the option they are switched off, and while
  a subscription is suspended too. Changing package changes the limit. The
  client area shows the package. No Seerr fields are needed for Silo.
- Paywarr Stats shows Silo customers' statistics from Silo itself.
- Paywarr changes an account with Silo's edit guard (`If-Match`), so a change
  made at the same moment in Silo's admin is not overwritten; Paywarr reads the
  account again and retries once.
- Short Silo HTTP 429 responses (a numeric Retry-After of at most five seconds) are honored for reads and ETag-guarded account/quota edits, with at most three total attempts. Longer or invalid delays fail closed for later reconciliation; invitation creation and other actions are never retried on rate limits.

### Silo acceptance testing

`bash tests/silo-real/run.sh` starts a fresh, isolated upstream Silo pinned to commit `117e792bf8784d50f7813f7403e4c92d9a92a422`. The test uses an ephemeral admin key and synthetic account, drives Paywarr's scenario harness through product selection, invitation claim and reconciliation, and reads back the account's native and effective stream policies plus request quota. It never uses existing data or credentials. The separate **Real Silo contract** CI run must pass; this is not a two-client playback test or full Paymenter deployment acceptance.

For final acceptance on a disposable Paywarr/Silo deployment, claim a product invitation with two test clients, check the selected group and 20/30 quota, start a valid local test video with a one-stream cap and confirm a second simultaneous stream is refused; then change/remove the cap and verify the restored group policy. Do not use real subscribers or change production credentials. Record the exact Silo build and Paywarr Dev digest.

## Silo through Tracearr

Tracearr 3.3 and newer can watch a Silo server. Add it in Tracearr, and Paywarr
notices by itself (checked every hour): Silo's users, plays and streams then
come from Tracearr like Jellyfin's, Emby's and Plex's, so stream limits, My
devices, At risk, Continue watching, "Because you watched", challenges, free
access and service status cover Silo users too, and Silo isn't asked for them
separately (nothing is counted twice). Paywarr Stats 1.12.0 does the same.
Without Silo in Tracearr, Paywarr asks Silo itself, as before. Tracearr matches
Silo users by their username, as for the other servers.

## Native Emby live playback

For an active subscription linked to its Emby connection, Watch and My
devices can read the customer's current session directly when the external
playback source has no matching session. Check my playback requests the live
session at the time of the check. Paywarr matches by Emby's account ID on the
recorded connection and reports playback method, progress and stream details
as returned by Emby. The fallback reads sessions without remote control,
history or device history. [Emby session API](https://dev.emby.media/reference/RestAPI/SessionsService/getSessions.html).

## Tautulli instead of Tracearr (Plex)

With Plex and no Tracearr, Tautulli can tell Paywarr what is watched. In
**Paywarr settings → Connections** (in Paywarr Console: **Integration Center**), fill in **Tautulli** (internal URL and the
API key from Tautulli → Settings → Web Interface → API) and set **Watch data**
to **Tautulli (Plex only)**. The choice is yours; Tracearr stays the default.

With Tautulli, these work for Plex users as with Tracearr: stream limits (the
newest stream is stopped with a message on the screen; that needs Plex Pass),
My devices (with stopping a stream), Continue watching, New and Popular,
"Because you watched", New on the server, new episodes of your shows, "Was this
you?" for a new device, At risk, free access, challenges, the monthly report,
the library in numbers, service status and Paywarr Stats (it follows this
choice when it has no Tracearr of its own).

Not with Tautulli: Tracearr's rules (e.g. sharing between places) — the
Sharing page shows stream limits only — Jellyfin, Emby and Silo plays, 4K
counts and library sizes. Tautulli has no start time for a stream: Paywarr
counts from when it first saw it (checked every minute). Posters come through
Tautulli by the title's Plex ID only; Tautulli's key never reaches the browser
or an error message.

[← Paywarr](../README.md)
