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

<p align="center"><img src="screenshots/front-page.jpg" alt="A shop's front page with the Paywarr theme" width="880"></p>

Paywarr is a shop built on [Paymenter](https://paymenter.org). Paywarr connects directly to your media server. It invites a customer when they pay, pauses access when a payment is late, and removes it when the subscription ends.

## How it works

1. **The customer picks a subscription** in your shop and pays.
2. **Paywarr sends an invitation** to your media server by email.
3. **The customer presses Open** on their dashboard and starts watching.
4. **Access follows the payment.** Late: paused. Ended: removed.

## Install

You need a media server and a reverse proxy with HTTPS for the shop's address.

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

Then sign in, choose **Add a media server** on the dashboard and create your first product. The [setup guide](docs/setup.md) walks you through it.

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

## What you get

| | |
|---|---|
| 🔑 **Access that follows payment** | Invitations per server, paused when unpaid, removed when ended, retried when a server is away. |
| 🛒 **A shop that sells** | Price cards, trials, gift cards, refunds and invite-a-friend codes. Eight [designs](docs/theme.md) to choose from, each set up in Theme Studio. |
| 🙋 **A dashboard for customers** | Open buttons, help per device, a new link or password on their own, pausing instead of cancelling. |
| 🎬 **Requests** | Through Seerr, Silo or Sonarr/Radarr, with optional request packages. |
| 💬 **Discord** | Sign in with Discord, roles that follow the subscription, commands. |
| 📊 **Stats** | "My stats" for customers and a viewing overview for you. |
| 🎄 **Seasons** | Snow, leaves and fireworks through the year, and a Christmas calendar. |
| 🧭 **An admin that helps** | Customers, invitations, mails, reports, checks and updates in one place. Or all of the shop in one admin with the optional [Paywarr Console](docs/admin-console.md), off until you install it. |

<details>
<summary><b>Screenshots</b></summary>

| Price cards | Customer dashboard |
|---|---|
| [![Price cards](screenshots/price-cards.jpg)](screenshots/price-cards.jpg) | [![Customer dashboard](screenshots/dashboard.jpg)](screenshots/dashboard.jpg) |
| **Admin Control Center** | **Customers in the admin** |
| [![Control Center](screenshots/admin.jpg)](screenshots/admin.jpg) | [![Customers](screenshots/admin-customers.jpg)](screenshots/admin-customers.jpg) |

A demo shop with made-up customers.
</details>

## Updating

- **Unraid:** Docker → **Check for Updates** → **Apply Update**.
- **Compose:** `docker compose pull && docker compose up -d`
- **Without Docker:** `cd /opt/paywarr && git pull && bash install.sh /opt/paymenter`

Back up `/app/var` first: it holds your key and the SQLite database.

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
