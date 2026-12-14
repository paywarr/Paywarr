# BTCPay Server gateway (experimental)

Native optional PaywarrBTCPay gateway using Greenfield API. Initial supported method: Bitcoin on-chain, native SegWit v0. Live is disabled by default; live settlement is operator-reviewed only. External test payments use a separate BTCPay server, store, encrypted API key and local attempt with no Paymenter invoice ID. Test payments never write native transactions or activate subscriptions.

1. Register at https://testnet.demo.btcpayserver.org/ (public availability/registration not verified) or run a separate testnet BTCPay instance.
2. Create a test store and native SegWit Bitcoin testnet wallet; obtain test coins from a testnet faucet. Do not send real BTC. Testnet and signet share address format; check the actual server network.
3. Generate a store-scoped Greenfield key with canviewstoresettings, cancreateinvoice and canviewinvoices. No spending, refunds or manual status permissions.
4. Add BTCPay Server in Paymenter gateways, leave live checkout disabled, set test URL and store ID. From BTCPay administration save the encrypted test key and test connection.
5. Create an external test checkout, pay on testnet and refresh status after confirmations. The scheduler also polls every five minutes. No fake provider simulator or live ledger writes.
6. Configure a separate live instance/store/key only after actual provider verification. Independent mainnet wallet and transaction confirmation is required for manual approval. Do not use the same receiving wallet in multiple gateways. Both providers reserve transaction hashes in a shared unique claims table, including existing Bitcart credits. Concurrent approval and real-provider integration still require runtime validation. No automatic live credit or webhook yet; polling re-fetches the stored invoice and payment methods. Expired, partial, marked, overpaid, ambiguous and interrupted attempts require review. No automatic refunds or billing agreements.

API contract: https://docs.btcpayserver.org/API/Greenfield/v1/ . Live test transactions, browser verification and concurrency remain release gates. Docker/installer additive migration included.
