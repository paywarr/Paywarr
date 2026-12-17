# Paywarr in Docker

One container with **Paymenter**, **Paywarr**, **Paywarr Stats**,
**[Paywarr Seasons](../docs/seasons.md)**, **[Paywarr Theme and Paywarr Admin
Theme](../docs/theme.md)**. The web
server, the queue and the scheduler all run inside it, and the database is
built in (SQLite) unless you give it your MariaDB.

The existing legacy image remains `ghcr.io/lolles1911/paywarr:latest`. The first official public stable release will use `ghcr.io/paywarr/paywarr:1.0.0`, with matching `:stable` and `:latest` aliases. Do not switch until that image is verified and announced. Keep legacy images for recovery; see [the version reset](../docs/public-version-reset.md).

## Unraid

1. **Add the template** (once). Open the **Terminal** (top right) and paste:

   ```bash
   curl -fsSL https://raw.githubusercontent.com/paywarr/Paywarr/main/docker/paywarr.xml \
     -o /boot/config/plugins/dockerMan/templates-user/my-Paywarr.xml
   ```

2. **Docker → Add Container → Template: Paywarr.** Fill in
   **Address (APP_URL)**, the https address your customers will open (your
   reverse proxy points it at the web port, **8095** by default). Leave
   **MariaDB host** empty to use the built-in database. **Apply.** The first
   start takes a minute.
3. **Make yourself admin.** The container's icon → **Console**, then:

   ```bash
   paywarr-admin
   ```

   It asks for your name, email and password (choose the **Admin** role).

Open the public HTTPS address and sign in. Set your time zone under
**Admin → Settings → General**, then use **Add a media server** on the admin
dashboard. Choose Plex, Jellyfin, Emby or Silo, save the connection and
create a product. See [Setting up Paywarr](../docs/setup.md#set-up-in-paymenter).

## docker compose

```yaml
services:
  paywarr:
    image: ghcr.io/lolles1911/paywarr:latest
    restart: unless-stopped
    ports:
      - "8095:80"
    environment:
      APP_URL: https://shop.example.com   # the address customers open
      SITE_NAME: My shop
    volumes:
      - ./var:/app/var                    # the key, and the database
      - ./public:/app/storage/app/public  # uploads
      - ./logs:/app/storage/logs
```

`docker compose up -d`, then `docker compose exec paywarr paywarr-admin`.

To use MariaDB instead of the built-in database, add `DB_HOST`, `DB_PORT`
(3306), `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`.

## Updating

Stable release images bundle Paywarr Stats and Paywarr Seasons. Development and beta use separately gated channels. A successful upstream compatibility check alone is not approval for an upgrade under the new release policy; the legacy stable workflow remains in effect until the new policy reaches main.
The proposed public stable publisher runs on explicit stable release tags only; the old automatic stable security-refresh schedule is retired when the new workflow reaches main. Security fixes require a new version and full verification. Images with fixable critical vulnerabilities are blocked. A legacy installation must switch registries manually when the new stable is released.

- Unraid: **Docker → Check for Updates → apply update**.
- docker compose: `docker compose pull && docker compose up -d`.

The database is brought up to date when the container starts. Back up first
(below).

Before an image is published, GitHub tests it on a fresh installation and
recreates a container running `latest` with the candidate image. The development candidate upgrade tests cover SQLite and MariaDB, admin login, encrypted values, uploads, mounted custom themes and populated synthetic subscription/invoice/grant records. They restore a pre-upgrade backup with the previous image. This is not a substitute for a recovery drill on your own host.

### Paymenter itself

The Compatibility Engine checks new stable Paymenter releases daily after its workflow reaches main. A passing candidate may be proposed in a separate develop PR, but never changes the stable approval list or automatically promotes a release. See **Paywarr → Updates** and [Paymenter compatibility protection](../docs/paymenter-compatibility.md).

## Moving a Paymenter you already have

Your customers, products and Paywarr's settings are in Paymenter's database;
the key that unlocks saved secrets is `APP_KEY` in Paymenter's `.env`.

1. **Stop** the old Paymenter.
2. **Database**: point the container's MariaDB settings at the database the
   old Paymenter used (or copy it with `mysqldump` to a new one).
3. **The key**: before the first start, put the old key in `var/.env`
   (`/mnt/user/appdata/paywarr/var/.env` on Unraid):

   ```
   APP_KEY=base64:...the line from the old .env...
   ```

   Without the same key, Paywarr's saved keys and tokens can't be read.
4. **Uploads**: copy the old `storage/app/public` into the uploads folder.
5. Start the container. It updates the database by itself; sign in with your
   old admin.

## Backups

For an offline image-and-data checkpoint, see [the recovery guide](../docs/paymenter-compatibility.md#backup-and-rollback). The new helper has automated contract coverage; verify it with a real stopped test container before relying on it.

For SQLite, stop the container and copy the folders mounted at `/app/var`
and `/app/storage/app/public` together. The first folder contains the database
and its encryption key. Also copy any separately mounted theme files and
built assets. For MariaDB, take a database backup in addition to those files.
**Paywarr → Backup** also downloads Paywarr's own data.

To roll back, stop the container. In Unraid's **Repository** field or the
Compose file, select the previous version tag. Restore the matching pre-update
files into fresh appdata folders and point the container's mounts at them.
For MariaDB, restore the pre-update dump into a separate database and point the
container at that database. Start the container and verify the old admin login,
uploads and customer pages before sending traffic to it.

## Your own image

To add more extensions or a theme, build `docker/Dockerfile` with them in
`build/extras/` (as `extensions/…`, `themes/…`, `public/…`);
`.github/workflows/docker.yml` shows how.

Paywarr Theme and Paywarr Admin Theme are built into the image: nothing to
mount or copy. For another theme maintained outside the image, keep the theme files mounted at
`/app/themes/<name>` and its built assets mounted at `/app/public/<name>`
across container updates. Keep the same name in Paymenter's theme setting.

## Notes

- No Redis needed: sessions are kept in the database, so nobody is signed out
  by an update.
- The database password stays in the container's settings; it is never
  written to a file.
- Without IPv6 on the host, the container listens on IPv4 only by itself.


## Development and beta channels

The official development image is `ghcr.io/paywarr/paywarr:dev` (AMD64).
A push or merge to `develop` automatically runs the exact-commit test suite,
Docker smoke/auth checks, SQLite and MariaDB upgrade/rollback, and the critical
vulnerability gate before publishing an immutable version and verifying an
anonymous pull. Only the current develop tip may promote the dev alias; a stale
build must not update it. An explicit matching `dev-<12-character SHA>` tag is
still available as a manual fallback; immutable versions are never overwritten.

The beta channel still requires an explicitly approved matching `beta-vX.Y.Z-beta.N` tag (first planned: `beta-v1.0.0-beta.1`). Stable uses an explicit matching `vX.Y.Z` tag on main and the new registry. The legacy registry is retained for migration and rollback and is not written by the new stable publisher. Use separate appdata and databases for test channels. No automatic
beta/stable promotion occurs after a develop merge. The separate Develop candidate
workflow remains a build-only validation; it does not publish images.
