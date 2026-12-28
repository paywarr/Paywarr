# Bitcoin with BTCPay Server

An optional payment gateway beside MoneroPay. Customers pay an invoice with Bitcoin on-chain and, if you turn it on, Lightning. The money goes straight to the wallet of your own [BTCPay Server](https://btcpayserver.org/); Paywarr cannot spend or refund it.

It is off until you add it and choose a network. Testnet and mainnet each have their own server, store, API key and webhook secret.

## Development and release status

The behavior below describes develop, not stable. The existing on-chain, optional Lightning, signed webhook and automatic invoice-credit paths have simulated-provider coverage. Real BTCPay Server 2.5.1 private-chain tests are green, and the owner observed a public testnet sandbox payment reach paid with 1/1 confirmations retained. This is not a real Lightning test, independent proof of all payment cases, or mainnet approval. Actual Lightning verification and remaining candidate checks are tracked in #191/#193; the owner-operated mainnet smoke requires separate approval. Refund initiation, payout reconciliation and opt-in automation are planned, not currently available in Paywarr; use BTCPay Server for refunds today. See the [six-phase completion plan](platform-roadmap.md#bitcoin-gateway--completion-plan-2026-12-20).

## Set it up

You need BTCPay Server 2.x with its own HTTPS address, which the Paywarr container can reach. Start with testnet.

1. In BTCPay Server, create a store and connect a **native SegWit** Bitcoin wallet (addresses start with `bc1q`, on testnet `tb1q`). Other address types are refused. Leave other coins out of the store's checkout.
2. Under **Account → API keys**, generate a key limited to this store with only these permissions: `btcpay.store.canviewstoresettings`, `btcpay.store.canviewinvoices` and `btcpay.store.cancreateinvoice`. For the default block counter, also grant `btcpay.store.canviewwallet` for the same store.
3. In Paywarr's admin area, open **Gateways**, add **PaywarrBTCPay** and fill in the server address, store ID and API key for the network.
4. Under the store's **Settings → Webhooks** in BTCPay Server, add the address shown on the gateway and copy the webhook's secret back to the gateway:
   - Mainnet: `https://your-shop.example/btcpay/webhook/live`
   - Testnet: `https://your-shop.example/btcpay/webhook/test`
5. Open **Bitcoin payments** in the menu and press **Test connection**.
6. Run the test-network connection check in the Bitcoin payments page. A stored diagnostic Testnet setting leaves the gateway unavailable on invoices. Its test store settings and existing diagnostic attempts are kept.
7. To try everything from the order to the active service, use **Sandbox** (below).
8. Keep customer mainnet disabled until all real testnet, security and exact-candidate gates in the roadmap have passed. Only then may the owner explicitly authorize and perform the isolated small mainnet smoke; do not advertise the gateway before approval. Mainnet also requires the explicit deployment environment variable `PAYWARR_BTCPAY_LIVE_ENABLED=1`; leave it unset or `0` until approval. Existing receipts can still be reconciled while disabled.

### Sandbox: from order to active service

Sandbox uses the testnet server and test coins, but the payment pays the invoice and activates the service, exactly like a real one. Use it on a separate test installation, never in a shop with real customers: test coins are free.

1. Set the environment variable `PAYWARR_BTCPAY_SANDBOX_ENABLED=1` on the test container and leave `PAYWARR_BTCPAY_LIVE_ENABLED` out. With both on, neither works.
2. Set **Network** to Sandbox on the gateway.
3. Sign in as staff who manage gateways, order a product, choose the gateway on the invoice and pay with test coins. Customers are never offered Sandbox.
4. The page follows the payment by itself. After the chosen number of confirmations the invoice is paid and the service is active.

The native payment selector identifies Bitcoin and the effective network/mode separately from the administrator's chosen gateway name, with the invoice effect stated explicitly. Sandbox payments are marked as such on the payment page and in the records. A payment made in plain Testnet can never pay an invoice afterwards.

**Confirmations.** Choose 1, 2 or 6 block confirmations for each network; 6 is the default. A change applies to new payments. BTCPay Server decides when they are reached.

**Block confirmation counter (on by default):** add the read-only permission `btcpay.store.canviewwallet` to the API key for the same store. Existing gateways with the counter explicitly disabled must enable it in the gateway settings. Staff can see the counter setting and a safe diagnostic on pending payments; customers see an unavailable count rather than a guessed number. Do not grant wallet spending or signing rights. Paywarr reads individual accounted on-chain wallet transactions only, caps optional lookups at four transactions, and displays the minimum confirmation count against the invoice's returned speed policy (MediumSpeed = 1, LowMediumSpeed = 2, LowSpeed = 6). The display does not change this policy. Missing permission, unknown policy, mixed Lightning receipts, unavailable or invalid counts fall back to an indeterminate indicator. Wallet reads are display-only, bounded and cannot authorize or prevent settlement. Paywarr records the count observed when settlement is verified and keeps it visible in the completed receipt; it does not continue polling a completed payment. A missing count is never invented. Older completed receipts without a recorded count remain unavailable. The staff connection test separately checks wallet read access when the counter is enabled.

**Connection diagnostics.** In Bitcoin payments, Test connection saves the last check separately for each network: API/store and invoice access, enabled on-chain and Lightning methods, server-reported synchronization and optional wallet-read access. These are historical observations, not live status or permission to activate a gateway. Changes to the relevant connection settings invalidate the result. A saved webhook secret is not delivery evidence; a signed delivery for a known checkout and the configured store is recorded separately, even if subsequent reconciliation fails. A changed store, server or webhook secret invalidates the displayed delivery evidence. No raw provider payloads, addresses, tokens or secrets are stored in the diagnostic records.

BTCPay 2.5.1 exposes authenticated `GET /api/v1/server/info` and store settings-scoped `GET /api/v1/stores/{storeId}/payment-methods` (without configuration). The store Lightning node info and balance endpoints require `CanUseLightningNodeInStore`, which also permits paying Lightning invoices. Do not grant that permission for a readiness check; check actual reachability, synchronization and incoming capacity in the BTCPay UI. An enabled Lightning method is not proof of liquidity.

Without a webhook secret payments are still found, up to a minute later, by Paymenter's scheduler.

**Lightning** needs a synchronized Lightning node connected to the same store and sufficient incoming channel liquidity. Confirm Bitcoin Core and NBXplorer have synchronized as well. Turn on **Also offer Lightning** afterwards. The customer chooses one payment method; after a receipt the alternate Lightning instructions are withheld. For BTCPay 2.5.1, the [Lightning payment handler](https://github.com/btcpayserver/btcpayserver/blob/v2.5.1/BTCPayServer/Payments/Lightning/LightningLikePaymentHandler.cs) requests an invoice using the calculated due and expiration, adjusts its prompt for the amount returned by the Lightning backend and publishes the BOLT11 returned by that backend. Paywarr displays the exact provider Lightning amount separately from the rounded on-chain amount and hides the Lightning alternative if the provider expiry is missing/expired, no successful observation was made within 60 seconds, or Lightning is disabled. The provider expiry is an upper bound; it is **not** an independently decoded BOLT11 expiry or proof of incoming liquidity. An already received payment is reconciled using the existing settlement rules even after the alternate instructions disappear. Verify the actual BOLT11 amount, expiry and testnet receipt using a trusted wallet/node before enabling mainnet; do not broaden Greenfield API permissions.

## Real Lightning sandbox evidence

Use [the Core Lightning sandbox procedure](btcpay-lightning-evidence.md) to compare a fresh native checkout against a real node-decoded BOLT11, node settlement, and local accounting. The verifier rejects mainnet and never pays, credits, or calls a provider. Its deterministic tests use simulated captures only; actual Lightning settlement and readiness remain open under #191.

## Docker and Unraid

The official image contains the gateway and runs its database change when it starts. No new Paywarr ports or volumes are required. Store settings are managed in admin; mainnet requires the separate deployment opt-in.

- BTCPay Server is a separate installation. Follow [its own Docker guide](https://docs.btcpayserver.org/Docker/); it needs a Bitcoin node and its own disk space and backup. Do not put it in the Paywarr container.
- On Unraid, use a VM with the official installer, or a separately managed Docker Compose project with its own Bitcoin Core, NBXplorer, PostgreSQL and optional Lightning services. Persist their data on suitable storage and ensure restart/network configuration survives updates. Keep database and RPC ports private. For a host-network Cloudflare Tunnel, a BTCPay HTTP origin bound to host loopback can be used rather than joining the tunnel to a Docker bridge. The Paywarr-facing URL must use valid HTTPS; self-signed certificates and plain HTTP are refused.
- Test from the Paywarr container, not just your browser. HTTP 302 to an access login means the API is still protected by interactive authentication; anonymous 401 only verifies routing, not that the configured key works. Use a private HTTPS route or an appropriately restricted noninteractive access policy; do not bypass the entire admin host or disable TLS. Paywarr does not currently send Cloudflare Service Auth credentials. If only a service-token Access policy can reach the origin, use a separate private, certificate-valid HTTPS route for Paywarr instead; do not put service tokens in the URL or extend a bypass to unrelated hosts. Scope proxy rules to the required service and preserve the store-limited Greenfield Authorization header. The inverse webhook route needs only the configured webhook path and signed delivery, not general access to the shop. See [Cloudflare policies](https://developers.cloudflare.com/cloudflare-one/access-controls/policies/).
- The Paywarr container must reach BTCPay Server's address, and BTCPay Server must reach `/btcpay/webhook/…` on your shop. If a proxy such as Cloudflare Access or Authelia protects the shop, let that path through: the gateway checks BTCPay's signature itself.
- BTCPay Server refuses to send webhooks to private addresses, and its delivery log then says *The endpoint does not resolve to an allowed network address*. If your shop's address is a local one, as seen from BTCPay Server, set `BTCPAY_SSRFEXCEPTIONS` on BTCPay Server to the shop's host name and port only, for example `shop.home.arpa:443`. Do not turn the protection off. Without webhooks, payments in time are still found within a minute, but one that arrives after the time ran out is looked for only every half hour.
- Back up the database and `APP_KEY` as usual. Without the key, the saved API keys and secrets cannot be read.
- Back up the database before you update. Going back to an earlier version with Bitcoin payments in the database needs that backup.

Without Docker, `install.sh` copies the gateway and prints the command that runs the database change.

## What happens to a payment

While a payment is waiting for settlement, the checkout shows the received BTC amount, the last attempted provider check in the browser's local time, and whether the provider failed to respond. The indicator is indeterminate unless optional wallet confirmation evidence is available. Testnet timing is variable. The receipt keeps the last confirmation count observed at settlement when available, the received amount, the first receipt observation (when recorded), elapsed time and validated on-chain transaction IDs visible after settlement, with the time Paywarr recorded completion (not the block timestamp). Older attempts may lack first-detection or transaction-type evidence; those fields are omitted. No external explorer is contacted. A test receipt pays an invoice only in Sandbox.

| What arrives | What Paywarr does |
| --- | --- |
| The full amount, in time | Pays the invoice once BTCPay reports it settled (after the chosen number of confirmations on-chain) |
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

`tests/crypto/btcpay.php` covers the decisions and `tests/crypto/integration/btcpay.php` the whole way through real routes, models and database on SQLite and MariaDB. BTCPay Server itself is simulated in both.

`tests/crypto/btcpay-server/run.sh` uses the real thing: BTCPay Server 2.5.1, NBXplorer and Bitcoin Core on a private chain (regtest), with real transactions and BTCPay's own webhooks. It runs in CI when the gateway changes. It does not cover Lightning or the public testnet.

API: <https://docs.btcpayserver.org/API/Greenfield/v1/>
