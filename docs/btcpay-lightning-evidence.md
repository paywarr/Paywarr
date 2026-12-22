# Lightning sandbox: independent node evidence (#191)

Use a disposable Paywarr sandbox and an isolated BTCPay testnet (or regtest) store connected to its **Core Lightning** receiving node. Never use mainnet, a production database, customer records, or real funds. This is a read-only consistency check for operator-collected records, not independent authentication of JSON files and not a release or activation gate. It does not change checkout or settlement authority.

## Before payment

1. Confirm the exact Paywarr candidate commit/image, BTCPay version and Lightning node version. In BTCPay confirm the store uses the intended test network, Bitcoin Core and NBXplorer are synchronized, the Lightning node is connected/synchronized, and a channel has enough **incoming** liquidity. Record only redacted pass/fail and versions. Do not grant the Paywarr API key Lightning node or wallet spending permissions. If readiness fails, stop and record the blocker.
2. Create a fresh sandbox invoice for one pending disposable service, choose Lightning only, and use the read-only local accounting helper documented in [release readiness](release-readiness.md). Save its JSON as `before.json`. Use the same native invoice throughout. Do not use the unbound diagnostic payment (it deliberately cannot credit an invoice).
3. From the same customer's authenticated checkout, use browser developer tools to save the JSON body of the fresh checkout status request (not a HAR or cookies) as `checkout.json`. Record the Unix timestamp of capture. In the corresponding BTCPay store invoice, record its Greenfield `expirationTime` (UTC Unix seconds) from an existing read-only invoice query. Match the private checkout/order/invoice references in both systems yourself; the exported JSON does not contain a shared identity. Do not share the references.
4. In a private scratch directory on an authorized operator host, run the receiver's node CLI against that exact invoice. Adjust the container and socket configuration to the existing test-only node. The following commands assume Python 3 and Docker on the operator host, and that the checkout JSON has already been saved privately.

```bash
umask 077
# Record at the moment of the fresh checkout response, not later:
OBSERVED_AT="$(date +%s)"
NETWORK=testnet                  # or regtest
LN=btcpay-testnet-lightning      # replace with the actual test receiving node
PROVIDER_EXPIRES_AT=...           # replace with actual BTCPay expirationTime
BOLT11="$(python3 -c 'import json; print(json.load(open("checkout.json"))["payment"]["lightning"])')"
docker exec "$LN" lightning-cli decode "$BOLT11" > decoded.json
docker exec "$LN" lightning-cli -k listinvoices invstring="$BOLT11" > unpaid.json
python3 /path/to/Paywarr/tools/lightning-evidence.py quote \
  --network "$NETWORK" --checkout checkout.json --decoded decoded.json \
  --unpaid unpaid.json --before before.json --observed-at "$OBSERVED_AT" \
  --provider-expires-at "$PROVIDER_EXPIRES_AT"
```

Use the installed node's CLI help if its socket or argument convention differs; see [Core Lightning decode](https://docs.corelightning.org/reference/decode) and [listinvoices](https://docs.corelightning.org/reference/listinvoices). Only `sandbox-lightning-quote-consistent` permits proceeding with this **test procedure**. If the short checkout visibility window passes, recapture the checkout, timestamp and node records. Node decode must validate the exact displayed BOLT11, fixed millisatoshi amount, network and actual expiry; the unpaid receiver record must identify the same invoice. The provider expiration is an upper bound, not an independently decoded BOLT11 expiry. The actual BOLT11 can expire earlier; do not pay beyond either expiry.

## After payment

Only after a successful quote check, use a separate test-only wallet with a valid route to pay the exact invoice **once**. Do not pay the on-chain alternative. If there is no route/insufficient liquidity, record the failure, do not report a receipt, and do not retry an uncertain payment blindly.

Capture the receiver's updated record, the same native checkout status after reconciliation (`final.json`), and the same local accounting report (`after.json`). Use the original before-payment files and timestamps. After duplicate signed delivery/repeated reconciliation and a restart of the same isolated sandbox, collect the local accounting checkpoint again as `restart.json`.

```bash
docker exec "$LN" lightning-cli -k listinvoices invstring="$BOLT11" > settled.json
python3 /path/to/Paywarr/tools/lightning-evidence.py settled \
  --network "$NETWORK" --checkout checkout.json --decoded decoded.json \
  --unpaid unpaid.json --before before.json --settled settled.json \
  --final final.json --after after.json --restart restart.json --observed-at "$OBSERVED_AT" \
  --provider-expires-at "$PROVIDER_EXPIRES_AT"
unset BOLT11
```

A successful result (`sandbox-lightning-settlement-consistent`) means the supplied records agree: exact Lightning amount, receiver-paid state and private preimage/hash consistency, payment before both expiries, no on-chain fallback or transaction identifier, completed receipt without invented block confirmations, the same local attempt and invoice, exactly one sandbox claim and no live claim, one native transaction and one active local service. The settled check requires the restart checkpoint to match the settled local accounting exactly. Separately verify provisioning on the actual service provider. The operator must attest the provenance, capture times, same invoice and same node/store. An unpaid/mismatched attempt or partial/overpayment is not accepted as a successful exact-amount smoke test. This does not cover mixed payments, expired payments, stale observations, zero incoming liquidity or an unavailable node end-to-end: record these separately and keep the live Lightning gate closed.

**Privacy:** raw checkout/status files may contain payment identifiers, and node responses may contain a payment secret/preimage, route hints, descriptions or node identifiers. Keep captures local, access-restricted and outside Git; never attach them, terminal history, HAR files, credentials or raw CLI output to an issue. Share only redacted results, node/network/version, the candidate commit and pass/fail. Delete private scratch captures when no longer needed. The script prints only fixed consistency markers or bounded diagnostic messages; it cannot prove the captures were collected from a real node.

## Regression tests

`python3 tests/crypto/lightning-evidence-test.py` runs offline synthetic cases (testnet and regtest, incorrect amount/network/expiry, unpaid or duplicate invoice, wrong preimage, on-chain fallback, duplicate credit and receipt privacy). This neither sends a payment nor starts a node. CI passes therefore do **not** close #191 or authorize mainnet.
