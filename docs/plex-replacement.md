# Replace a Plex server

Keep the existing Paywarr server record if products or subscriptions depend on it. Do not delete the record to reconnect Plex.

1. Back up Paywarr, including its database.
2. Open Admin → Servers → the existing Plex record. Use **Sign in with Plex**, select a reachable address of the new server, and save. The wizard verifies the Plex identity, owner token and library inventory before changing the form. It does not change subscription records or share access.
3. Review **Libraries per product**, individual customer library overrides, and any additional server selections. Plex library IDs can change or be reused across machines. The match count shown by the wizard is a suggestion from the last saved old library inventory. Use **Review Plex replacement libraries** on each affected primary product to explicitly apply the reviewed selection. The original and approved IDs are retained in the replacement record. If no old inventory exists, choose the intended new libraries manually. Never assume that the same numeric ID means the same library.
4. Review the active subscriptions that used the old machine. Existing Plex accounts need not be recreated, but access to the new server must be shared again. Use **Recover Plex access** under the individual active subscription’s Access menu after product review. Explicitly confirm its replacement library selection. The action creates a new local invitation without revoking an old share; use the existing invitation resend function to email it. Repeating the recovery with a current pending or used invitation does not create another. Existing accepted shares require manual review and linking. Do not use global re-invite as a replacement migration.
5. Check suspended, cancelled and expired customers have no unintended new access. Check additional-server grants individually: the existing connection-change guard may require separate migration.

Old machine shares are excluded from the current user list and cannot be revoked through the new connection. New invitations are bound to their originating Plex machine. Old invitations with a detected machine mismatch are refused.

## Remaining work

- Guided rollback of reviewed library settings (original product selections are recorded).
- Dedicated bulk preview, migration progress dashboard and retry queue; additional-server and multi-seat grants need separate reviewed migration. The primary single-grant recovery action is implemented but awaits verification.
- Real Plex OAuth and customer migration verification. The old server need not be available, but a backup and verified new inventory are needed for safe recovery.

No automatic bulk permission changes are part of the current wizard.
