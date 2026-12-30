# MoneroPay RPC configuration (0.6.0)

Diagnostic Stagenet payments never credit customer invoices. The separate opt-in sandbox checkout below deliberately credits native invoices and activates services on a disposable test installation. Keep mainnet checkout disabled until end-to-end verification is complete.

The Stagenet diagnostics page lists your own test requests in pages of 50. Filter by status or search the exact `pw-xmr-stage-…` order reference to locate older requests; this history is independent of customer invoice attempts and does not contact the wallet.

- API URL: the MoneroPay receive service, e.g. http://moneropay-stagenet:5000. Leave API credentials empty if the isolated internal service does not use authentication.
- Wallet RPC URL: the actual listener, e.g. http://monero-wallet-rpc-stagenet:28081. Select HTTP Digest for native monero-wallet-rpc. Enter the wallet RPC user and password, not a seed, spend key or wallet file password.
- Daemon RPC URL: the actual Stagenet daemon endpoint. Prefer verified HTTPS. Select None for a public unauthenticated daemon; never enter wallet credentials in daemon fields. For mainnet, separately authenticated HTTPS endpoints and a restricted read-only verification wallet/proxy remain required.
- On Stagenet a container may be reached over plain HTTP by its name on the Docker network, e.g. http://monero-wallet-rpc-stagenet:28081. A name with a dot, an IP address and localhost need HTTPS.
- A Stagenet daemon without HTTPS may be entered as its HTTP origin with the port, with authentication None. Paywarr never sends credentials to it. This covers daemon reads only, not the wallet, the API or mainnet. A remote node is not a trusted production verifier.
- Make the required Docker network membership persistent in the deployment. Do not publish wallet RPC or PostgreSQL ports on the host. For test wallets, limit network access to the authorized test applications; for production, expose only read-only verification methods via a protected proxy and dedicated view-only wallet.
- On an existing gateway, use Save & test connection to save only Stagenet before running diagnostics. API, wallet and daemon results are separate. The wallet diagnostic discovers the public primary address without modifying the pinned address. Compare and save the complete primary address, then test again. Matching synchronized heights and the pinned address are required for verification.
- Existing RPC_USER and RPC_PASSWORD are interpreted as wallet-only. Existing mainnet configurations must supply separate daemon credentials. Blank secret inputs preserve saved secrets. Clear saved switches explicitly clear the selected encrypted setting, overriding environment fallback; leave the paired username empty when disabling authentication.

No mainnet activation or wallet spending functionality is introduced.

## Full checkout sandbox

Only use an isolated test installation without real customers or production accounting data. Only staff who manage gateways are offered it. In Admin → Extensions → Gateways → MoneroPay, select **Sandbox — Stagenet test checkout**, save the gateway. The native payment selector states the effective Stagenet sandbox or Mainnet mode and invoice effect independently of the chosen gateway name. Save & test connection saves RPC settings only, not the checkout mode. Existing Stagenet RPC configuration is reused.

Select a product, add it to the cart, check out, and select MoneroPay in the native invoice payment dialog. A clearly labeled Stagenet payment page displays the exact test amount, subaddress and QR. Sandbox uses a fictional fixed rate of 1,000 DKK/EUR/USD per test XMR, without CoinGecko. For example, 99 DKK requires 0.099 sXMR. Actual Stagenet blockchain receipt and independent wallet verification, including at least ten confirmations and unlocked funds, are still required. The normal invoice paid event activates services and dispatches provisioning jobs; the native checkout verification is scheduled every 30 seconds; diagnostic Stagenet attempts are swept every five minutes. Sandbox records persist their network and identifiable transaction references. Never reuse a sandbox-paid database, credits, or provisioned accounts as production data; start production with clean data. Disable sandbox when testing is finished.
