# MoneroPay-only crypto transition

Decision: MoneroPay is the sole target cryptocurrency gateway for Paywarr. XMR only; no new Bitcart, BTCPay, BTC, LTC or stablecoin integrations. This decision does not change non-crypto payment gateways.

## Phase 1 — retirement

- Block new customer checkout through Bitcart and BTCPay even with previously enabled settings; remove the BTCPay staff test checkout endpoint and UI.
- Keep existing gateway identifiers, migrations, stored attempts and historical reconciliation code so existing records and unsettled payments can be handled safely. This is not a database purge.
- Preserve legacy reconciliation while moving to a dedicated XMR integration. A provider response alone cannot authorize live credit.
- Do not merge this transition until the impact on existing customers is accepted; no new crypto checkout will be available in this phase.

## Phase 2–3 — isolated native Stagenet checkout

Implemented in this branch, pending CI and external verification:

- MoneroPay receive-only client, health probe, exact integer atomic units, persisted unique test subaddress and opaque order reference.
- Staff-only native test checkout, one-hour local deadline, server-generated QR with the exact amount, copy controls and status polling. The status route reads the local database only; a scheduled sweep checks the provider every five minutes and an authorized operator can refresh manually.
- Exact unlocked test payment, at least ten confirmations, and single-transaction evidence. Partial, excess, late or inconsistent receipts require review. No invoice or ledger writes.
- Stagenet only; the address prefix and character set are checked, not the cryptographic checksum or wallet ownership. The operator must independently verify wallet network and destination. No mainnet checkout is exposed.
- Docker, install script and SQLite/MariaDB integration test wiring included. The test integration uses controlled provider responses, not a real Monero node.

### Configure a self-hosted Stagenet instance

Run MoneroPay against a dedicated Stagenet wallet and daemon, with a separate database. Use a private HTTPS reverse proxy with HTTP Basic authentication and permit only GET /health, POST /receive and GET /receive/{address}. Do not expose transfer or delete endpoints or grant Paywarr wallet spending access.

Configure the Paywarr deployment (for example via Unraid container environment variables):

| Variable | Purpose |
| --- | --- |
| PAYWARR_MONEROPAY_STAGE_URL | Private HTTPS base URL for the Stagenet-only API |
| PAYWARR_MONEROPAY_STAGE_USER | Reverse-proxy Basic authentication username |
| PAYWARR_MONEROPAY_STAGE_PASSWORD | Reverse-proxy Basic authentication password |

Install/enable the MoneroPay (XMR) extension for staff administration, then open MoneroPay Stagenet. Test connection, verify the wallet is on Stagenet, create a small test amount and pay from a Stagenet wallet. Never use mainnet coins. Check payment history and the native invoice ledger remains unchanged. Do not treat a health response alone as network verification.

Keep the endpoint, wallet and database backed up. A failed or ambiguous creation is recorded for review; do not blindly retry. Expired receiving addresses cannot be revoked by a browser timer.

## Phase 4 — fiat quote and verification foundation

- Optional CoinGecko Demo market feed (PAYWARR_MONEROPAY_RATE_DEMO_KEY). Only a fixed public Monero DKK/EUR/USD price query is sent; no customer, invoice, address, or order data. Cache for 60 seconds; reject missing, future-dated or older-than-five-minute quotes.
- Store original fiat price, currency, rate rounded to two fiat decimals, rate timestamp, exact atomic amount, and expiry in the isolated Stagenet attempt. Convert with integer long division and round up to one atomic unit. Maximum 100 XMR per attempt. Once created, a rate change cannot modify the stored payment.
- The admin page supports fixed XMR or fiat-denominated test orders; no live invoice is linked.
- Pin the transaction hash and local first-seen timestamp when an exact transfer is observed before the deadline. The same transfer may finish confirming after expiry; newly observed late, replaced, vanished or inconsistent transfers require review. With five-minute polling, a payment first discovered late requires manual review even if it may have arrived earlier.
- Independent wallet receipt policy matches a single incoming transfer, exact amount/address/transaction, subaddress index, no lock/double spend, minimum ten confirmations and a post-creation block height. This is a pure policy with fixture tests, not a connected wallet verifier. Live settlement remains disabled; a trusted synchronized wallet/daemon connection, network and address ownership verification, fresh evidence, concurrency-safe atomic ledger credit and native invoice tests are still required.
- CoinGecko price API: https://docs.coingecko.com/reference/simple-price
- Wallet RPC contract: https://docs.getmonero.org/rpc-library/wallet-rpc/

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
