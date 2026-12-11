# Media access sandbox checks

Use disposable Paywarr services, a local test mail sink and isolated servers with authorized test media. Disable payment gateways and outbound notifications. Record versions, commit, UTC time, role, expected and actual outcomes. Remove tokens, personal links and identifying data from evidence. Stop if a target is shared with production.

1. For each row, provision customer A and unrelated customer B. Give A one library, leave another private. Redeem once, replay the event and retry after a simulated lost response. Verify one grant, no second invitation or account, and no access from B to A's links, playback or devices.
2. Suspend A. Verify denial of a fresh playback and record what happens to an existing session. Resume twice and verify only the original library returns. Revoke, retry the job, try the old invite and a fresh login, then check B is unchanged. Check the provider directly after each step.
3. Disconnect the provider during a transition. Confirm pending/error state, restore connectivity and run the retry. Check desired state, audit and grant count. Dispose of test users, shares, keys and fixtures.

| Provider | Additional assertions |
| --- | --- |
| Plex | Use permitted noncommercial test shares only. Verify the selected server and libraries. Preserve unrelated shares and friendships. |
| Jellyfin | Compare user IDs and library policy before and after resume. Test a namesake on a second server. |
| Emby | Check disabled state and folder restrictions independently of Jellyfin. Verify other devices and unrelated users remain unchanged. |
| Silo | Compare account and profile IDs, invitation expiry, stream and profile limits. Check scoped monitor keys separately from provisioning. |

## Live statistics

Compare native only, Tracearr only and both with simultaneous non-Silo playback. Count each session once. Check pause, poster, page two (>200 sessions), missing identity, outage and recovery. Verify unchanged historical totals. Repeat with two Silo instances reusing an account ID and username. Treat any cross-instance attribution or dropped unrelated stream as a blocker. For mixed installations, set **Native Silo server name for live playback** in Paywarr Stats to the unique name of the native endpoint as recorded on subscriptions and in Tracearr. Use different names on every instance. Only the mapped server uses native sessions. Other servers use Tracearr. Without this setting the single-server default suppresses all Tracearr Silo streams. This setting does not change history or support multiple native endpoints.

Contract references are Silo [API v2](https://github.com/Silo-Server/silo-server/blob/HEAD/contracts/api/v2/openapi.json) (sessions use opaque cursors and media_item_id) and Tracearr [public v2](https://github.com/connorgallopo/tracearr/blob/9c2277bbbf062f1bc7947800f666e08aa41dd861/apps/server/src/routes/publicV2.openapi.ts) (streams carry server ID, type, name and a display username). A display name alone cannot establish ownership across servers.
