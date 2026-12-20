# Bitcoin with BTCPay Server

An optional payment gateway beside MoneroPay. Customers pay an invoice with Bitcoin on-chain and, if you turn it on, Lightning. The money goes straight to the wallet of your own [BTCPay Server](https://btcpayserver.org/); Paywarr cannot spend or refund it.

It is off until you add it and choose a network. Testnet and mainnet each have their own server, store, API key and webhook secret.

## Development and release status

The behavior below describes the develop implementation from PR #183, not a stable-release claim. The existing on-chain, optional Lightning, signed webhook and automatic invoice-credit paths have simulated-provider coverage. Real BTCPay Server 2.x testnet verification and the owner-operated mainnet smoke are still required. Refund initiation, payout reconciliation and opt-in automation are planned, not currently available in Paywarr; use BTCPay Server for refunds today. See the [six-phase completion plan](platform-roadmap.md#bitcoin-gateway--completion-plan-2026-12-20).

## Set it up

You need BTCPay Server 2.x with its own HTTPS address, which the Paywarr container can reach. Start with testnet.

1. In BTCPay Server, create a store and connect a **native SegWit** Bitcoin wallet (addresses start with `bc1q`, on testnet `tb1q`). Other address types are refused. Leave other coins out of the store's checkout.
2. Under **Account → API keys**, generate a key limited to this store with only these permissions: `btcpay.store.canviewstoresettings`, `btcpay.store.canviewinvoices` and `btcpay.store.cancreateinvoice`.
3. In Paywarr's admin area, open **Gateways**, add **PaywarrBTCPay** and fill in the server address, store ID and API key for the network.
4. Under the store's **Settings → Webhooks** in BTCPay Server, add the address shown on the gateway and copy the webhook's secret back to the gateway:
   - Mainnet: `https://your-shop.example/btcpay/webhook/live`
   - Testnet: `https://your-shop.example/btcpay/webhook/test`
5. Open **Bitcoin payments** in the menu and press **Test connection**.
6. Set **Network** to testnet. Open one of your own unpaid invoices, choose the gateway and pay with testnet coins. Only staff who manage gateways are offered testnet, and a test payment never pays an invoice.
7. Keep customer mainnet disabled until all real testnet, security and exact-candidate gates in the roadmap have passed. Only then may the owner explicitly authorize and perform the isolated small mainnet smoke; do not advertise the gateway before approval.

Without a webhook secret payments are still found, up to a minute later, by Paymenter's scheduler.

**Lightning** needs a Lightning node connected to the same store. Turn on **Also offer Lightning** afterwards. The customer sees both and pays one of them.

## Docker and Unraid

The official image contains the gateway and runs its database change when it starts. There are no new variables, ports or volumes: everything is set in the admin area.

- BTCPay Server is a separate installation. Follow [its own Docker guide](https://docs.btcpayserver.org/Docker/); it needs a Bitcoin node and its own disk space and backup. Do not put it in the Paywarr container.
- On Unraid, run BTCPay Server in a virtual machine or on another machine: its installer manages its own Docker containers. Put it behind your existing reverse proxy with a valid certificate. A self-signed certificate or a plain `http://` address is refused.
- The Paywarr container must reach BTCPay Server's address, and BTCPay Server must reach `/btcpay/webhook/…` on your shop. If a proxy such as Cloudflare Access or Authelia protects the shop, let that path through: the gateway checks BTCPay's signature itself.
- Back up the database and `APP_KEY` as usual. Without the key, the saved API keys and secrets cannot be read.
- Back up the database before you update. Going back to an earlier version with Bitcoin payments in the database needs that backup.

Without Docker, `install.sh` copies the gateway and prints the command that runs the database change.

## What happens to a payment

| What arrives | What Paywarr does |
| --- | --- |
| The full amount, in time | Pays the invoice once BTCPay reports it settled (six confirmations on-chain) |
| Part of it | Shows the customer the rest to pay and the new address for it |
| Part of it when time runs out | Waits for staff. The customer cannot start another Bitcoin payment for the invoice |
| More than the amount | Pays the invoice its own price and shows the excess to the customer and staff. Refund it from BTCPay Server |
| The full amount, too late | Waits for staff to approve, because the rate may have changed |
| A second payment for a paid invoice | Never recorded. Shown as **Needs attention** |
| A transaction already used, here or in another crypto gateway | Never recorded. Shown as **Needs attention** |
| Nothing | Expires, and the customer can start again. BTCPay is still checked for three days |
| An invoice marked as settled by hand in BTCPay Server | Waits for staff |

If the gateway is turned off while a payment is on its way, the payment waits for staff to approve it, or for the gateway to be turned on again.

An invoice on which a Monero payment was started cannot be paid with Bitcoin, and the other way round. This keeps two crypto gateways from taking money for the same invoice; contact with staff is needed to change method.

## Security

- A webhook must carry a valid `BTCPay-Sig` signature, and still only tells Paywarr which invoice to look at. Paywarr then reads the invoice from BTCPay Server with its own key. The customer's browser is never evidence of payment.
- Store, reference, price, currency, network, address, amount and every payment must match what the customer was shown.
- Recording is one database transaction with one row per invoice and a claim on each transaction, shared with the other crypto gateways. Repeated webhooks and simultaneous checks cannot record a payment twice.
- An address of the wrong network is never shown.
- API keys and webhook secrets are stored encrypted. Redirects are not followed, so a key is only sent to the address you entered.
- Paywarr trusts your BTCPay Server about confirmations. Unlike MoneroPay there is no second, independent wallet check, so protect the server accordingly.

## For developers

`GreenfieldClient` talks to the API, `InvoicePolicy` decides (no database, no network), `Runtime` stores and records, `CheckoutPages` is the customer's page and the webhook, `Pages` is for staff. Rows are in `paywarr_btcpay_attempts`.

`tests/crypto/btcpay.php` covers the decisions and `tests/crypto/integration/btcpay.php` the whole way through real routes, models and database on SQLite and MariaDB. BTCPay Server itself is simulated there.

API: <https://docs.btcpayserver.org/API/Greenfield/v1/>
