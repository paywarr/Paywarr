# Replace a Plex server

Keep the existing Paywarr server record if products or subscriptions depend on it. Do not delete the record to reconnect Plex.

1. Back up Paywarr, including its database.
2. Open Admin → Servers → the existing Plex record. Use **Sign in with Plex**, select a reachable address of the new server, and save. The wizard verifies the Plex identity, owner token and library inventory before changing the form. It does not change subscription records or share access.
3. In **Libraries per product**, use **Review Plex replacement libraries** on affected primary products or **Review additional Plex replacement** for an additional server. Confirm every intended new library. Unique old names can suggest a primary mapping; reused numeric IDs are not evidence of a match. If old inventory is unavailable, choose libraries manually. Empty selections are refused, not treated as all libraries. The previous and approved selections are recorded per product and replacement.
4. In **Customers**, enable the **Plex migration** column. Use the existing Server/status filters for primary subscriptions and check the per-grant migration lines for additional servers. Use **Recover Plex access** for an individual primary subscription, or **Recover additional Plex access** for a specific additional grant. Confirm custom primary libraries individually.
5. For bulk recovery, select subscriptions and choose **Recover selected Plex subscriptions**, then select one replacement server and confirm. Only active, unpaused subscriptions with reviewed product libraries are eligible. Primary customer overrides without approval and ambiguous multiple matching seats require individual review. Additional server selections remain scoped to that server.
6. Review the result notification. Failed subscriptions can be selected again. A current pending or used invitation is reused; a matching accepted share requires manual review and linking. No remote share is revoked and no automatic email is sent by the recovery action. Use the existing resend action to email verified links, then verify acceptance in Invitations. The migration column reports local invitation creation, not Plex acceptance.
7. Verify suspended, cancelled and expired subscriptions have no unintended new access. Verify each integration and customer watch URL on the replacement.

Old machine shares are excluded from the current user list and cannot be revoked through the new connection. New invitations are bound to their originating Plex machine. Old invitations on a staged replacement are refused. Use the scoped recovery actions rather than global re-invite.

## Verification and limitations

- Primary and additional product reviews, selected-customer bulk recovery, per-grant status and retries are implemented in PR #95 and need CI/runtime validation.
- Primary extra seats, ambiguous additional grants, existing accepted shares and library mappings without an unambiguous match require manual review; no automatic broad permissions are granted.
- A guided rollback wizard and separate migration job queue are not implemented. Original product selections are recorded; a tested database backup remains required.
- Real Plex OAuth, new-server redemption and acceptance must be verified on a live installation. CI uses stub data and cannot prove external Plex connectivity.

No production customer records have been migrated by the code changes alone.
