# Paywarr 3.0 beta — test installation (draft)

**Not a release announcement.** Use these instructions only after a public beta digest has been confirmed.

## Isolated installation
Use a new container called Paywarr-Beta, port 8096 (change if occupied), and dedicated appdata. Never mount the stable container's var, uploads or logs, reuse its APP_KEY, or connect to its database. Use test media accounts and payment sandbox credentials only.

### Unraid
Once the beta image is publicly available, download docker/paywarr-beta.xml from the verified beta release commit into /boot/config/plugins/dockerMan/templates-user/my-Paywarr-Beta.xml. Select the template in Docker → Add Container and check all paths. Set APP_URL to the beta's actual URL (a separate hostname if using a reverse proxy). Use SQLite by default, or a separately created MariaDB database and restricted user paywarr_beta. Start and run paywarr-admin from the container console. Use a unique admin password.

### Compose
```yaml
services:
  paywarr-beta:
    image: ghcr.io/paywarr/paywarr:beta
    container_name: Paywarr-Beta
    restart: unless-stopped
    ports:
      - "8096:80"
    environment:
      APP_URL: http://YOUR-TEST-HOST:8096
      SITE_NAME: Paywarr Beta
    volumes:
      - ./paywarr-beta/var:/app/var
      - ./paywarr-beta/public:/app/storage/app/public
      - ./paywarr-beta/logs:/app/storage/logs
```
For remote access, configure HTTPS and restrict access to testers. Pin the verified digest instead of the alias for repeatable testing. For MariaDB, create a separate database/user and supply DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD via a protected environment file.

## Upgrade/rollback
For a fresh beta, start with empty isolated volumes. To test an upgrade, stop the test application and preserve the matching APP_KEY, database, uploads and custom theme files together. For SQLite copy while stopped; for MariaDB use a consistent logical dump while application writers are stopped. Verify the backup can be restored to an independent test instance. Keep the prior image digest. Roll back by restoring the pre-upgrade backup into fresh volumes and a separate database with the prior image, never by starting the old image on a newer schema. Verify login, encrypted settings, accounts, subscriptions, invoices, uploads and custom theme. Do not restore production data to the beta container.

## Testing checklist
- Admin and customer login, authorization and session isolation.
- Plex, Jellyfin, Emby and Silo isolated account provisioning, invites, suspension/reactivation and revocation.
- Native Silo and Tracearr mixed live streams, correct identity, no duplicate playback, provider outage recovery.
- Requests, mobile layout, accessibility, theme settings, Seasons, backup/restore.
- Payment flows only in sandbox; externally initiated provider refunds and disputes remain manual until verified.
- Report browser, app version/digest, Paymenter version, DB type, steps, expected/actual and redacted logs via GitHub issues. Never include API keys, passwords, session cookies or customer data.

## Release status
Pending final exact-commit CI, both DB upgrade/rollback, isolated integration validation, registry visibility, digest verification and owner approval. AMD64 only until ARM64 is validated. Existing stable/latest and legacy package remain unchanged.

## Separate developer container

The development template `docker/paywarr-dev.xml` targets `ghcr.io/paywarr/paywarr:dev` with container Paywarr-Dev, port 8097, and /mnt/user/appdata/paywarr-dev/{var,public,logs}. Optional MariaDB uses database and user paywarr_dev. Do not repurpose the old Paywarr template or use stable or beta appdata. The image must be published and anonymously pullable before installation; until then this is only a staged template.
