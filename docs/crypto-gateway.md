# Paywarr Crypto — gateway implementation plan

Status: experimental manual-review gateway and optional independent automatic Bitcoin verification, in draft. Do not deploy to production before runtime integration tests pass.

## Architecture

Implement a native Paymenter gateway under `extensions/Gateways/PaywarrCrypto`
against the approved Paymenter 1.5.9 baseline. Do not fork the invoice engine,
alter existing Stripe/PayPal gateways or add a separate billing ledger. Use the
existing Paymenter invoice and payment lifecycle to activate eligible services.

Bitcart is the first provider; the gateway remains optional and disabled by
default. Keep provider-specific HTTP, status mapping and settlement data behind
a small adapter contract. Add BTCPay Server only after the first provider passes
its integration gates. No separate repository is required initially; the plugin
can be distributed separately later. Paywarr must never store wallet seed phrases
or private keys. Bitcart runs independently, ideally with watch-only wallets
where supported. No assumption of free ETH/token processing: optional Bitcart
plugins may have licensing fees.

## Phases and acceptance criteria

1. **Foundation:** local invoice binding verifier (in this change). Match a
   previously persisted provider invoice ID, store, unique order ID, fiat
   currency and exact positive decimal quote against the authenticated provider
   response. Reject anything except complete status. This is necessary but not
   sufficient to prove actual settlement.
2. **Provider and persistence:** pin and document a tested Bitcart version.
   Verify the exact API schemas and decimal encoding; never round JSON floats
   into money values. Create a durable attempt with a cryptographically random
   order ID and immutable quote before sending a create request; persist the
   provider ID, gateway instance and currency. Handle timeouts without creating
   duplicate invoices. SQLite and MariaDB migrations, constraints and rollback.
3. **Admin and checkout:** Paymenter-native gateway configuration, encrypted
   credentials, store ID, distinct API/checkout URL, explicit connection test,
   HTTPS and bounded timeouts. Do not follow arbitrary redirects or let customer
   input select request destinations. Allow admin-selected currencies only after
   validating actual configured wallets/networks. Use provider-hosted checkout
   and existing invoice links; return URLs are not proof of payment.
4. **Settlement and recovery:** treat unauthenticated notifications only as
   hints; re-fetch by stored provider ID from the configured API. Verify provider
   settlement/confirmation policy, store, amount, order and currency. Enforce
   atomic unique credit per attempt and concurrency-safe invoice reconciliation.
   Recheck current outstanding balance, handle partial/over/late payments,
   canceled invoices, wrong network, reorgs and manual status changes; ambiguous
   cases go to review, never automatic activation. Durable periodic reconciliation
   catches missed callbacks, restarts and provider downtime. Preserve historical
   attempts if gateway disabled. No blind retries of payment creation/credit.
5. **Renewals and history:** no automatic wallet debits or billing agreements.
   Create ordinary renewal invoices and reminders; display the fiat quote,
   actual coin/network/amount and provider transaction references when verified.
   No automatic crypto refunds; require reviewed, auditable handling.
6. **Delivery:** integrate atomic installation/upgrade in install.sh and Docker,
   document Unraid/Bitcart configuration, offline wallet backups and recovery.
   Test existing gateways, fresh/upgrade installs, failed network requests,
   callback forgery/replay/concurrency, double-payment prevention, both database
   engines and real provider test transactions. Dev only after green CI and
   end-to-end verification; stable is unchanged.

## Phase 2–3 implementation notes

- Source contract inspected at Bitcart commit `0996280318b5afeec150250f7a3d42c0332b5ae0` (not a tested release): invoices use exact decimal strings; POST /invoices/order_id/{order_id}, GET /invoices/{id}, GET /stores/{id}; hosted checkout /i/{id} per current checkout docs.
- The provider order-ID lookup is not a permanent idempotency guarantee: failed invoices may be excluded and simultaneous requests can race. The local database claims each attempt once before I/O, and an ambiguous response is sent to review without blind retries. A crash in creating is intentionally blocked until reconciliation exists.
- Admin-controlled HTTPS API and checkout origins are separate; credentials stay server-side; HTTP redirects and unbounded timeouts are disabled. Private self-hosted destinations are allowed only as trusted admin configuration. Restrict admin access and egress at deployment.
- Migration and database store are wired into the installer; SQLite/MariaDB and concurrent integration tests remain required. One attempt per gateway/invoice until expiry, cancellation and safe replacement are implemented. The checkout coordinator returns a provider-hosted URL only after a validated durable binding. It must not be exposed until invoice ownership, gateway instance, current balance and settlement are enforced.
- Paymenter 1.5.9 enables a newly created gateway by default. A separate checkout_mode defaults to disabled. The native gateway creation form does not persist the encrypted flag; save the token on the permission-gated Crypto administration page, which explicitly stores encrypted=true.
- Bitcart complete status alone is not proof of settlement: underpaid tolerance and administrator mark-complete exist. Require actual payment evidence and strict store policy before credit.

## Phase 4–5 implementation notes

- The source confirms that Paymenter 1.5.9's ExtensionHelper::addPayment resolves the first gateway by extension name, not the exact configured gateway instance. Do not wire automatic credit to it without a verified instance-aware transaction path and concurrency/observer tests.
- Bitcart's complete status can also be generated by an administrator. The assessment accepts only matching local invoice identity, quote, exact reported payment, no exception status, a matching method and one exact on-chain transaction with nonzero required confirmations and a reported confirmation count meeting that threshold. This is evidence for review only, not independent proof of confirmations. Lightning, partial, excess, split or ambiguous payments stay in review. The evidence-ready state is never represented as paid.
- A server-side reconciliation service fetches only an already bound provider ID. Unknown callback IDs are ignored, provider outages do not credit anything, changed gateway configuration or regressed status requires review. Database observations use compare-and-swap versions. A bounded sweep selects due attempts and flags interrupted creates instead of issuing new payment requests.
- A customer-safe history projection exposes invoice, fiat quote, state and available coin/transaction evidence, not internal endpoints or secrets. Caller must scope by authenticated invoice owner. No billing agreements or automatic refunds are planned.
- Signed notification and scheduled worker are registered; native invoice credit is available after explicit operator approval. Customer history and permission-gated administration pages are present. Actual provider release testing, authenticated notification wiring, native admin and invoice authorization, independently verified settlement policy, database concurrency and observer tests, and deployment remain release blockers.

## Experimental operation (phase 6)

The native gateway and Docker/manual installer now include the extension and migration. New checkout is explicitly disabled unless the administrator chooses manual-review mode in Admin > Gateways > Paywarr Crypto. Paymenter uses its existing invoice checkout; Bitcart provides the hosted QR/payment page. The signed notification route only marks a known attempt due; a scheduled sweep runs every five minutes and fetches provider evidence. Manual-review mode never automatically credits. The separate Bitcoin mode requires the independent node and deployment opt-in described below. Ordinary Paymenter invoices and renewals are unchanged.

Use a separate test installation, database and test wallet. Add a Paywarr Crypto gateway record, set trusted HTTPS API and checkout URLs, store ID; keep checkout disabled. In the client navigation open Crypto administration as a staff account with invoice and gateway permissions. Save a least-privilege token with invoice/store permissions there and run Test connection. Never enter private wallet keys. From the Paymenter app directory run:

- `php artisan paywarr:crypto-check` (store and token probe; does not prove wallet readiness)
- `php artisan paywarr:crypto-list` (operator-only payment attempts and transaction refs)
- `php artisan paywarr:crypto-sweep` (manual refresh)
- `php artisan paywarr:crypto-approve ORDER TRANSACTION --confirm-chain` only after independently checking receiving wallet, chain, exact amount and confirmations. The command refetches evidence and requires an unchanged pending invoice/balance, reserves a unique transaction reference and writes a native invoice transaction in one DB transaction. It cannot be triggered by an HTTP request.

On Unraid run commands inside the Paywarr container as the app user (e.g. `docker exec -u nginx Paywarr php /app/artisan paywarr:crypto-list`). Replace the container name. Keep the gateway record and database until all attempts reconcile; disabling checkout does not stop reconciliation. Keep Bitcart database and wallet recovery material separately backed up; do not put private keys in Paywarr. If a timeout or interrupted creation occurs, review the provider order and wallet before allowing another payment. Expired, partial, excess, split or ambiguous payments are not automatically replaced or credited. Do not automatically refund.

**Remaining release gates:** real Bitcart integration and browser tests, SQLite and MariaDB concurrent credit/observer tests, token and hosted checkout contract against a pinned release, browser verification of customer-facing history and admin review UI, live Bitcoin node verification, and backup/recovery drill. Manual review and separately opted-in Bitcoin auto approval are experimental; other currencies are not automatically credited. Existing Stripe and PayPal code is untouched. The migration is additive and rollback refuses to erase attempt history.

## Current tests

The new CI matrix runs the actual Paymenter invoice and database path with simulated Bitcart HTTP responses on SQLite and MariaDB, including encrypted token storage, owner authorization, duplicate checkout, operator approval, duplicate transaction rejection and simulated independent Bitcoin RPC auto credit. This does not substitute for testing a real provider or concurrent processes.

Run `php tests/crypto/run.php`. The pure verifier deliberately accepts exact
decimal strings only and fails closed on unknown statuses or malformed data.
It does not call Bitcart, prove blockchain settlement, or credit invoices.
The provider adapter must be verified against a pinned Bitcart release; native invoice writes require runtime integration tests.

## References

- Paymenter v1.5.9 gateway contract: https://github.com/Paymenter/Paymenter/blob/v1.5.9/app/Classes/Extension/Gateway.php
- Bitcart integration: https://docs.bitcart.ai/integrations/custom-integration
- Bitcart merchant API: https://api.bitcart.ai/
- Bitcart ETH plugin terms: https://docs.bitcart.ai/guides/eth-payments-plugin


## Experimental automatic Bitcoin mode

Disabled by default, with two explicit opt-ins: set checkout_mode to bitcoin_auto in the gateway and set PAYWARR_CRYPTO_BITCOIN_AUTO=1 in the deployment environment. This mode is for a dedicated Bitcart store with exactly one native BTC on-chain method. Other coins, Lightning, tokens, split payments, reused addresses and ambiguous payments must not be automatically credited. Use manual_review for other currencies.

Configure a fully synchronized Bitcoin Core mainnet node with txindex=1, a dedicated watch-only wallet containing the same receiving descriptors as Bitcart and a least-privilege RPC account. No private keys in Paywarr or in the verification wallet. Expose RPC only via a private TLS endpoint; never publish RPC to the public internet. Set these environment variables on both the web and scheduler processes:

- PAYWARR_CRYPTO_BITCOIN_RPC_URL=https://internal-node.example/wallet/paywarr-watch
- PAYWARR_CRYPTO_BITCOIN_RPC_USER
- PAYWARR_CRYPTO_BITCOIN_RPC_PASSWORD

Use Core rpcwhitelist for only getblockchaininfo, getwalletinfo, getaddressinfo, getrawtransaction, getblockheader. Do not send secrets to logs or source control. The system pins the original provider coin quote and receiving script, independently checks wallet ownership and chain height at checkout, requires a new block after checkout with at least six confirmations (or the higher configured provider threshold), and accepts exactly one matching output for the original satoshi amount. The provider remains trusted for the exchange-rate quote; chain verification is independent, not independent FX verification. The unique transaction hash and receiving script are reserved in the local database. A failed verification leaves the attempt for staff or subsequent checks. Turning off automatic mode stops new automated credits. Existing manual attempts are never promoted to auto. Automatic refunds are not implemented. Reorgs after credit still require operator handling.

No real Bitcart/Bitcoin Core deployment is connected to this development session. The new verifier is covered by deterministic fixtures; run actual provider/node, concurrency, backup and browser tests before production. RPC reference: https://bitcoincore.org/en/doc/30.0.0/rpc/


## Built-in sandbox (no provider credentials)

Install the Paywarr Crypto gateway record if it is not already present. Leave live checkout disabled. From Crypto administration, staff with invoice/transaction view and gateway update permissions can open Crypto Sandbox, enter a positive fiat amount and currency, and create a local simulated checkout. Choose success, pending confirmation, partial/overpayment, expired, failed, wrong invoice or provider unavailable. Pending scenarios can be followed by a terminal scenario; terminal records are immutable and repeated identical outcomes are idempotent.

The sandbox uses synthetic provider responses with the existing pure SettlementAssessment verifier. Success means a simulated paid state only, not a native Paymenter invoice credit or independent blockchain verification. No Bitcart or RPC call, real address, QR code, real invoice, transaction, email or subscription is created. The dedicated paywarr_crypto_sandbox table has its own sandbox-prefixed identifiers and per-staff-account history. The live scheduler and payment routes do not read this table. It does not replace testing the actual provider, a testnet node or production checkout. It is intentionally an admin-only test laboratory, not a fake gateway offered to customers.
