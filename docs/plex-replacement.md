# Replace a Plex server

Keep the existing Paywarr server record if products or subscriptions depend on it. Do not delete the record to reconnect Plex. The logical Paywarr server, products, prices, subscription IDs and billing records stay unchanged.

## Recommended workflow

1. Back up Paywarr, including its database and key. Before replacement, refresh the media-server inventory so Paywarr records the old machine and library names.
2. Open Admin → Servers → the existing Plex record. Use **Sign in with Plex**, select a reachable address of the new server, and save. Same-machine reconnects do not start a new migration. The wizard verifies identity, owner token and library inventory before changing the form. It does not change subscription records or share access until saved and confirmed.
3. Open **Customers** or **Libraries per product** and choose **Migrate Plex server**. Select the saved replacement. The preview lists every affected product mapping (up to 30) and active subscription count. The administrator chooses whether to migrate product libraries, recover active subscriptions, and map individual overrides. Confirm once.
4. Paywarr checks the saved machine, inventory, and product selections again. It maps complete explicit library selections only when every old name has one unique new match. Numeric IDs are not portable. Unmatched, ambiguous, empty/default selections and altered approvals remain for manual review. Primary and additional product selections are scoped separately.
5. The same operation creates fresh single-use invitations for eligible active subscriptions with reviewed libraries; inherited defaults remain inherited and explicit customer overrides remain explicit. Extra seats and matching existing accepted shares need manual review. It processes at most 50 subscriptions per interactive action; use selected-customer recovery for remaining or failed subscriptions.
6. Review the result notification. Use existing resend actions to email verified links, then verify Plex acceptance in Invitations. No automatic email or old share revocation occurs. A local invitation is not proof of accepted remote access.

## If you already changed the address/token manually

Paywarr remembers the verified machine and inventory by logical server ID. A later successful inventory refresh or new invitation attempt can detect a different machine and stage a replacement, preserving old names. A first observation cannot know the previous machine if no old inventory was recorded. Same-machine address changes are not replacements.

If **Migrate Plex server** does not show the replacement, choose **Prepare Plex migration** on Customers or Libraries per product. Select the saved new connection and optionally enter the previous internal address to retrieve its *locally saved* old inventory. No request goes to the old address. If old inventory is unavailable, leave the address blank and confirm manual preparation. Review product libraries explicitly. The fallback never changes a connection or grants access by itself.

## Manual exceptions and recovery

- In **Libraries per product**, choose **Review Plex replacement libraries** or **Review additional Plex replacement**. Confirm intended new library IDs by name. Empty is not permitted.
- In **Customers**, enable the **Plex migration** column. Use **Recover Plex access** for an individual primary subscription, or **Recover additional Plex access** for a specific additional grant. Confirm custom primary libraries individually when automatic matching is not safe.
- For bulk recovery of specific subscriptions, use **Recover selected Plex subscriptions** and select the target replacement. Only active unpaused subscriptions with reviewed product libraries are eligible. Multiple matching seats, missing grants and unreviewed overrides require individual review.
- A subsequent physical replacement while previous review records exist requires explicit mapping: IDs may be from different machines.
- Retry after verifying the connection; existing current pending or used invitations are reused. Existing accepted shares are left for manual linking. Old machine shares remain untouched and cannot be revoked through the new connection. Old invites are bound to their originating machine.
- Verify cancelled, suspended and expired subscriptions have no unintended new access.

## Verification and limitations

Migration is a confirmed server-scoped operation, not a fully autonomous remote access transfer. No background migration queue, automated accepted-share reconciliation, guided rollback, or cross-provider migration exists yet. The product preview is capped at 30 mappings (500 Paywarr products scanned) and customer recovery at 50 subscriptions; remaining records need the existing scoped actions. CI covers pure matching, identity detection and stub invitation recovery. Live OAuth, external Plex acceptance and the actual admin interaction need owner verification. A tested database backup remains required.
