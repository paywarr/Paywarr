# MoneroPay RPC configuration (0.5.1)

Stagenet test payments never credit customer invoices. Keep mainnet checkout disabled until end-to-end verification is complete.

- API URL: the MoneroPay receive service, e.g. http://moneropay-stagenet:5000. Leave API credentials empty if the isolated internal service does not use authentication.
- Wallet RPC URL: the actual listener, e.g. http://monero-wallet-rpc-stagenet:28081. Select HTTP Digest for native monero-wallet-rpc. Enter the wallet RPC user and password, not a seed, spend key or wallet file password.
- Daemon RPC URL: the actual Stagenet daemon endpoint. Prefer verified HTTPS. Select None for a public unauthenticated daemon; never enter wallet credentials in daemon fields. For mainnet, separately authenticated HTTPS endpoints and a restricted read-only verification wallet/proxy remain required.
- Set PAYWARR_MONEROPAY_STAGE_HTTP_HOSTS to the comma-separated exact internal Docker hostnames permitted over HTTP, e.g. moneropay-stagenet,monero-wallet-rpc-stagenet.
- Only if a Stagenet daemon does not support HTTPS, the deployment may set PAYWARR_MONEROPAY_STAGE_PUBLIC_DAEMONS to its exact HTTP origin including port. That exception permits unauthenticated daemon reads only, not wallet/API endpoints or mainnet. Do not put credentials in the origin. A remote node is not a trusted production verifier.
- Make the required Docker network membership persistent in the deployment. Do not publish wallet RPC or PostgreSQL ports on the host. For test wallets, limit network access to the authorized test applications; for production, expose only read-only verification methods via a protected proxy and dedicated view-only wallet.
- On an existing gateway, use Save & test connection to save only Stagenet before running diagnostics. API, wallet and daemon results are separate. The wallet diagnostic discovers the public primary address without modifying the pinned address. Compare and save the complete primary address, then test again. Matching synchronized heights and the pinned address are required for verification.
- Existing RPC_USER and RPC_PASSWORD are interpreted as wallet-only. Existing mainnet configurations must supply separate daemon credentials. Blank secret inputs preserve saved secrets. Clear saved switches explicitly clear the selected encrypted setting, overriding environment fallback; leave the paired username empty when disabling authentication.

No mainnet activation or wallet spending functionality is introduced.
