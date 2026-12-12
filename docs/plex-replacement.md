# Replace a Plex server

Keep the existing Paywarr server record if products or subscriptions depend on it. Do not delete the record to reconnect Plex.

1. Back up Paywarr, including its database.
2. Open Admin → Servers → the existing Plex record. Use **Sign in with Plex**, select a reachable address of the new server, and save. The wizard verifies the Plex identity, owner token and library inventory before changing the form. It does not change subscription records or share access.
3. Review **Libraries per product**, individual customer library overrides, and any additional server selections. Plex library IDs can change or be reused across machines. The match count shown by the wizard is a suggestion from the last saved old library inventory, not an applied mapping. If no old inventory exists, choose the intended new libraries manually. Never assume that the same numeric ID means the same library.
4. Review the active subscriptions that used the old machine. Existing Plex accounts need not be recreated, but access to the new server must be shared again. Use the existing customer sync or **Re-invite missing users** only after library settings have been verified, starting with one active subscription. Verify the invitation and accepted share on the new machine before using the bulk action.
5. Check suspended, cancelled and expired customers have no unintended new access. Check additional-server grants individually: the existing connection-change guard may require separate migration.

Old machine shares are excluded from the current user list and cannot be revoked through the new connection. New invitations are bound to their originating Plex machine. Old invitations with a detected machine mismatch are refused.

## Remaining work

- Persistent reviewed product/customer library mapping with explicit application and rollback.
- A scoped, idempotent replacement workflow for additional-server grants, active customer preview, re-invitation and per-customer retry.
- Real Plex OAuth and customer migration verification. The old server need not be available, but a backup and verified new inventory are needed for safe recovery.

No automatic bulk permission changes are part of the current wizard.
