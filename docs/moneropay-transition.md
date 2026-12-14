# MoneroPay-only crypto transition

Decision: MoneroPay is the sole target cryptocurrency gateway for Paywarr. XMR only; no new Bitcart, BTCPay, BTC, LTC or stablecoin integrations. This decision does not change non-crypto payment gateways.

## Phase 1 (this PR)

- Block new customer checkout through Bitcart and BTCPay even with previously enabled settings; remove the BTCPay staff test checkout endpoint and UI.
- Keep existing gateway identifiers, migrations, stored attempts and historical reconciliation code so existing records and unsettled payments can be handled safely. This is not a database purge.
- Add an isolated, conservative MoneroPay receipt policy and tests; no MoneroPay API calls or payment credit yet. A provider response alone cannot authorize credit.
- Do not merge this transition until the impact on existing customers is accepted; no new crypto checkout will be available in this phase.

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
