# MoneroPay-only crypto transition

> Owner decision 2026-12-19: [BTCPay Server](btcpay-gateway.md) is a supported gateway again, for Bitcoin, beside MoneroPay. It replaces what this document says about BTCPay. Bitcart stays retired, and nothing changes for MoneroPay.

Earlier decision: MoneroPay is the sole target cryptocurrency gateway for Paywarr. XMR only; no new Bitcart, BTCPay, BTC, LTC or stablecoin integrations. This decision does not change non-crypto payment gateways.

## Phase 1 — retirement

- Block new customer checkout through Bitcart and BTCPay even with previously enabled settings; remove the BTCPay staff test checkout endpoint and UI.
- Keep existing gateway identifiers, migrations, stored attempts and historical reconciliation code so existing records and unsettled payments can be handled safely. This is not a database purge.
- Preserve legacy reconciliation while moving to a dedicated XMR integration. A provider response alone cannot authorize live credit.
- Legacy checkout remains blocked. The new gateway selector excludes PaywarrCrypto and PaywarrBTCPay while retaining the current extension on existing legacy records for reconciliation. Reconcile/export any historical attempts before removing compatibility files.

## Phase 2–3 — isolated native Stagenet checkout

Implemented in this branch, pending CI and external verification:

- MoneroPay receive-only client, health probe, exact integer atomic units, persisted unique test subaddress and opaque order reference.
- Staff-only native test checkout, one-hour local deadline, server-generated QR with the exact amount, copy controls and status polling. The status route reads the local database only; a scheduled sweep checks the provider every five minutes and an authorized operator can refresh manually.
- Exact unlocked test payment, at least ten confirmations, and single-transaction evidence. Partial, excess, late or inconsistent receipts require review. No invoice or ledger writes.
- Stagenet staff checkout now also requires independent wallet and daemon RPC configuration; checks network, checksum, synchronized height, pinned primary wallet and receiving subaddress before displaying payment details. Historical fixture-only test attempts remain identifiable as provider-only.
- Docker, install script and SQLite/MariaDB integration test wiring included. The test integration uses controlled provider responses, not a real Monero node.

### Configure a self-hosted Stagenet instance

Run MoneroPay against a dedicated Stagenet wallet and daemon, with a separate database. Use a private HTTPS reverse proxy with HTTP Basic authentication and permit only GET /health, POST /receive and GET /receive/{address}. Do not expose transfer or delete endpoints or grant Paywarr wallet spending access.

In Admin → Extensions → Gateways, create or edit PaywarrMoneroPay. Keep Live checkout disabled and enter the API and independent wallet/daemon endpoints directly in the Stagenet section of the gateway form. Create the gateway first, then use Save & test connection in that section for provider health, wallet identity and synchronized height. Mainnet has its own collapsed section. The old configuration URL redirects to the native gateway form. Existing saved values are carried forward without exposing passwords. Passwords and the optional market key are stored in an encrypted payload using APP_KEY and never returned to the browser. Existing environment variables are fallback values; keep APP_KEY and database backups together.

For an isolated Docker Stagenet network only, an explicit deployment allowlist such as PAYWARR_MONEROPAY_STAGE_HTTP_HOSTS=moneropay-stagenet permits http://moneropay-stagenet:5000. No API credentials are required for an allowlisted HTTP endpoint if the service has no authentication; never expose this network publicly. Restrict wallet/daemon RPC methods on the server. Mainnet always requires authenticated HTTPS.

Alternatively configure the Paywarr deployment (for example via Unraid container environment variables):

| Variable | Purpose |
| --- | --- |
| PAYWARR_MONEROPAY_STAGE_URL | Private HTTPS base URL for the Stagenet-only API |
| PAYWARR_MONEROPAY_STAGE_USER | Reverse-proxy Basic authentication username |
| PAYWARR_MONEROPAY_STAGE_PASSWORD | Reverse-proxy Basic authentication password |

Install/enable the MoneroPay (XMR) extension for staff administration, then open MoneroPay Stagenet. Configure the independent RPC endpoints below, test connection, verify the wallet is on Stagenet, create a small test amount and pay from a Stagenet wallet. Never use mainnet coins. Check payment history and the native invoice ledger remains unchanged. Do not treat a health response alone as network verification.

Keep the endpoint, wallet and database backed up. A failed or ambiguous creation is recorded for review; do not blindly retry. Expired receiving addresses cannot be revoked by a browser timer.

## Phase 4 — fiat quote and verification foundation

- Optional CoinGecko Demo market feed (PAYWARR_MONEROPAY_RATE_DEMO_KEY). Only a fixed public Monero DKK/EUR/USD price query is sent; no customer, invoice, address, or order data. Cache for 60 seconds; reject missing, future-dated or older-than-five-minute quotes.
- Store original fiat price, currency, rate rounded to two fiat decimals, rate timestamp, exact atomic amount, and expiry in the isolated Stagenet attempt. Convert with integer long division and round up to one atomic unit. Maximum 100 XMR per attempt. Once created, a rate change cannot modify the stored payment.
- The admin page supports fixed XMR or fiat-denominated test orders; no live invoice is linked.
- Pin the transaction hash and local first-seen timestamp when an exact transfer is observed before the deadline. The same transfer may finish confirming after expiry; newly observed late, replaced, vanished or inconsistent transfers require review. With five-minute polling, a payment first discovered late requires manual review even if it may have arrived earlier.
- Independent wallet receipt policy matches a single incoming transfer, exact amount/address/transaction, subaddress index, no lock/double spend, minimum ten confirmations and a post-creation block height. The policy is now connected to the authenticated wallet/daemon RPC implementation below. Actual node and wallet interoperability and production activation remain unverified.
- CoinGecko price API: https://docs.coingecko.com/reference/simple-price
- Wallet RPC contract: https://docs.getmonero.org/rpc-library/wallet-rpc/

## Phase 5 — independent RPC and experimental native invoice credit

The code now has separate mainnet and Stagenet clients and tables. Mainnet is disabled by default; both the deployment switch and the native gateway setting must explicitly opt in. **Do not enable mainnet until the real Stagenet and security acceptance gates pass.**

For each network configure the appropriate prefix, PAYWARR_MONEROPAY_STAGE_ or PAYWARR_MONEROPAY_LIVE_, with:

| Suffix | Purpose |
| --- | --- |
| URL, USER, PASSWORD | Private HTTPS MoneroPay API and Basic authentication |
| WALLET_RPC_URL | HTTPS reverse proxy for wallet JSON-RPC, base URL without /json_rpc |
| DAEMON_RPC_URL | Separate HTTPS reverse proxy for daemon JSON-RPC |
| RPC_USER, RPC_PASSWORD | Dedicated credentials for the read-only proxies |
| WALLET_PRIMARY | Pinned public primary address of the receiving wallet, account 0 |

Use distinct stage/live endpoints and databases. The wallet used for verification must be view-only, with all new receiving subaddresses visible before checkout. It may read the same dedicated receiving wallet as MoneroPay through a separate restricted proxy. Do not copy spend keys or view keys into Paywarr. Enforce JSON-RPC method restrictions on the server: wallet get_height, validate_address, get_address_index, get_address and get_transfers; daemon get_info. Basic authentication and the application's method list do not replace a server-side allowlist. Do not expose wallet spending, key export or admin endpoints. The verifier checks the configured primary address and receiving index; the operator must establish that the wallet is actually view-only.

Mainnet code reserves a single immutable attempt per invoice and refuses an invoice with a legacy crypto attempt. A separate verified receiving address is shown only after a wallet ownership check. Customer payment and status pages check invoice ownership; browser status reads never credit or call a provider. The scheduler checks exact provider receipts, pinned first observation and independent wallet transfer evidence, then uses a database transaction, invoice lock, attempt revision and shared transaction claim to create one native invoice transaction. Paymenter handles downstream activation. Partial, excess, late or conflicting evidence requires review; no automatic refund, credit for excess, or new address on expiry. An operator can inspect review records using php artisan paywarr:monero-live-list.

The integration tests use mock MoneroPay and wallet/daemon replies against native invoice models and a test database, not actual coins. Validate the real Stagenet flow independently before enabling any production funds.

### Legacy removal

Run php artisan paywarr:monero-legacy-audit against the target installation. This read-only command lists configured legacy gateways, attempt totals, unresolved attempts and linked invoice transaction counts. An empty result for both gateways is a prerequisite for deleting legacy compatibility code on that installation. Otherwise export and reconcile the records first; do not delete native invoice history or shared credit claims. Monero no longer imports the retired gateway classes; its claim schema also works independently on future fresh installations.

## Replacement and removal gates

1. Implement a native MoneroPay gateway, disabled by default, with separate live and stagenet deployments, read-only wallet configuration and authenticated private API connectivity. Use only incoming payment endpoints; never expose spend keys or transfer routes.
2. Persist an exact fiat-to-XMR quote in integer atomic units, a unique order and subaddress, and explicit expiry; guard ambiguous creation, uniqueness and concurrent settlement. No customer identifiers in provider descriptions. Local checkout uses the Paywarr theme, QR, copyable amount/address, and status polling.
3. Reconcile against authenticated provider and wallet observations; require correct network/address, locked/unlocked amounts and confirmations. Underpayment, overpayment, multiple outputs, late or ambiguous payments initially require review. Keep normal invoice history, auditable settlement and duplicate-credit protection. Test stagenet with real test coins isolated from the live ledger.
4. Only after backup/export, reconciliation of all legacy attempts, and compatibility checks, remove legacy source, installer hooks, settings UI and unnecessary dependencies. Preserve invoice transactions and accounting records. Do not drop payment history or credentials needed to reconcile outstanding funds.
5. Verify browser, database, upgrade/rollback, external stagenet and security tests before enabling live checkout or publishing stable.

## References

- https://moneropay.eu/api/receive.html — receive contract: integer atomic units, per-payment subaddress, unlocked totals and transaction details.
- https://moneropay.eu/api/callback.html — callbacks are notification hints only.

Monero protects on-chain transaction details; it does not guarantee anonymity against the merchant or other off-chain systems. Use normal accounting and privacy controls.
