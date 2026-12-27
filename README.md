<p align="center"><img src="assets/banner.png" alt="Paywarr" width="760"></p>

<p align="center">
  <b>Subscriptions for your media server.</b><br>
  A customer pays, and gets access to your Plex, Jellyfin, Emby or Silo server. Automatically.
</p>

<p align="center">
  <a href="https://github.com/paywarr/Paywarr/actions/workflows/tests.yml"><img src="https://github.com/paywarr/Paywarr/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="https://github.com/paywarr/Paywarr/releases"><img src="https://img.shields.io/github/v/release/paywarr/Paywarr?label=release" alt="Latest release"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" alt="MIT license"></a>
</p>

<p align="center"><img src="screenshots/dashboard.jpg" alt="A customer's home page: the subscription, when it is paid until, and what to go on watching" width="880"></p>

## How it works

1. **The customer picks a plan** in your shop and pays.
2. **Paywarr sends an invitation** to your media server.
3. **The customer presses Open** and starts watching.
4. **Access follows the payment.** Paid late: paused. Ended: removed.

You do nothing by hand. Paywarr is built on [Paymenter](https://paymenter.org), which takes care of plans, invoices and payments.

## See it

**Your shop.** Visitors see your plans and prices.

<img src="screenshots/front-page.jpg" alt="The front page of a shop with three plans" width="880">

**Your admin.** Money, renewals and what waits for you, on one page. This is the optional [Paywarr Console](docs/admin-console.md).

<img src="screenshots/admin.jpg" alt="The admin's dashboard: money received, what is expected, and who waits for an answer" width="880">

**On a phone.** Everything works there too.

<img src="screenshots/phone.jpg" alt="The customer's home page on a phone, in two designs" width="520">

**Six designs.** Choose one and make it yours in [Theme Studio](docs/theme-studio.md): colors, logo, pictures and texts, and which customers see what.

<img src="screenshots/designs.jpg" alt="The same home page in Paywarr Default, Meridian, Nova, Ember, Jade and Crimson" width="880">

<sub>Row by row: Paywarr Default, Meridian, Nova, Ember, Jade, Crimson. A demo shop with made-up customers. Film pictures: Blender Studio's open films, CC BY.</sub>

## What you get

- 🔑 **Automatic access** to Plex, Jellyfin, Emby and Silo
- 🛒 **A shop** with trials, gift cards, refunds and invite-a-friend codes
- 🙋 **A page for each customer** with their subscription, invoices, help and a new link or password
- 🎬 **Requests** for movies and shows, through Seerr, Silo, Sonarr or Radarr
- 📊 **Stats** for the customer and for you
- 💬 **Discord** sign-in and roles
- 🎄 **Seasons** with snow, leaves and a Christmas calendar

## Install

You need two things: a media server, and an address with HTTPS for your shop (a reverse proxy).

### Unraid

> Paywarr is on its way to Community Applications. Until it is listed, add the template by hand:

1. Open the Unraid **Terminal** and run:

   ```bash
   curl -fsSL https://raw.githubusercontent.com/paywarr/Paywarr/main/docker/paywarr.xml \
     -o /boot/config/plugins/dockerMan/templates-user/my-Paywarr.xml
   ```

2. Go to **Docker → Add Container** and choose **Paywarr**.
3. Set **Address (APP_URL)** to your shop's address, e.g. `https://shop.example.com`, and press **Apply**.
4. Open the container's **Console** and type `paywarr-admin` to make your admin account.
5. Sign in, choose **Add a media server** and make your first product.

Stuck? The [setup guide](docs/setup.md) shows every step.

### Docker Compose

```yaml
services:
  paywarr:
    image: ghcr.io/paywarr/paywarr:stable
    ports: ["8095:80"]
    environment:
      APP_URL: https://shop.example.com
    volumes:
      - ./var:/app/var
      - ./public:/app/storage/app/public
    restart: unless-stopped
```

SQLite is built in; MariaDB is optional. More in [docker/README.md](docker/README.md).

### An existing Paymenter

```bash
git clone https://github.com/paywarr/Paywarr.git /opt/paywarr
bash /opt/paywarr/install.sh /opt/paymenter
```

## Updating

- **Unraid:** Docker → **Check for Updates** → **Apply Update**.
- **Compose:** `docker compose pull && docker compose up -d`
- **Without Docker:** `cd /opt/paywarr && git pull && bash install.sh /opt/paymenter`

Back up `/app/var` and your uploads first (and MariaDB, if you use it): the way back to an earlier version is that backup.

**From 2.29.0 or earlier with MariaDB or without Docker:** 2.30.0 does not start before you confirm the backup. Read [Before you update](CHANGELOG.md#before-you-update).

## Versions

| Channel | Image | For |
|---|---|---|
| **Stable** | `ghcr.io/paywarr/paywarr:stable` | Your shop |
| Dev | `ghcr.io/paywarr/paywarr:dev` | Testing new things, on a separate test shop |

Never share a database or appdata between a stable and a test container. What changed: [CHANGELOG](CHANGELOG.md).

## Documentation

- [Setting up Paywarr](docs/setup.md): from install to the first customer
- [How it works](docs/how-it-works.md): what happens when a customer pays, is late or cancels
- [Running it for real](docs/running.md): backups, alerts and mail that arrives
- [Media servers](docs/media-servers.md) · [Discord](docs/discord.md) · [Requests](docs/requests.md) · [Config Options](docs/config-options.md) · [Stats](docs/stats.md) · [Seasons](docs/seasons.md)
- [Themes](docs/theme.md) · [Theme Studio](docs/theme-studio.md) · [Admin pages](docs/admin.md) · [Paywarr Console](docs/admin-console.md)
- [Crypto payments (BTCPay, Monero)](docs/btcpay-gateway.md): optional, test networks first
- [For developers](docs/development.md)

## A fair-use note

Paywarr is made for sharing the cost of a server with family, friends or a club, or for content you have the rights to share. It automates who has access; what you offer, and to whom, is up to you. Check your media server's terms too: Plex, for example, does not allow charging for access.

## Support

Found a bug or have an idea? Open an [issue](https://github.com/paywarr/Paywarr/issues) with your version, channel and redacted logs. Never post passwords, keys or customer data. Security reports: see [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE). Paymenter is a separate project with its own license.
