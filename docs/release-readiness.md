# Release readiness and supported scope

Target: stable 2.30.0, from 2.29.1 (2.29.0 with Livewire 4.4.14, released 2026-12-30). Being prepared since 2026-12-26; **not approved for release yet**. What is left is [below](#stable-2300-what-is-left).
2.29.1, 2.29.0, 1.0.0 and legacy 2.28.0 remain recovery baselines.

## Stable 2.30.0: what is left

| Check | State |
|---|---|
| Version, changelog, README, templates, links | Done in the release pull request, with develop up to `66ca4e00cd91` (2026-12-30) |
| Paymenter 1.6.2 for stable | Approved by the owner 2026-12-30, on the exact digest in `paymenter-candidate.json`. This does not approve the merge or the release |
| Tests, designs, fresh install, sign-in, scan; upgrade and recovery on SQLite and MariaDB | Run by CI on the exact candidate |
| Livewire 4.4.14 (GHSA-cj62-77f8-5j8p) | In since #320. Between the tested image and the candidate only the packages the image updates by itself changed |
| A shop with real customers' data on the Dev image for some days | Approved by the owner 2026-12-30, before the Livewire fix came in |
| Watch, My stats and requests against real media servers | Approved by the owner 2026-12-30, before the Livewire fix came in |
| Save a draft in Theme Studio on the owner's shop | Approved by the owner 2026-12-30, before the Livewire fix came in. Saving was refused there before #312 and #313 |
| Customer pages, console and Storyline on a real phone | Approved by the owner 2026-12-30, before the Livewire fix came in |
| The payment check below, on the candidate's own image | Approved by the owner 2026-12-30, before the Livewire fix came in; which gateway and steps were used was not written down |
| First start after 2.29.0 | Decided by the owner 2026-12-27: with SQLite the image copies the database itself and goes on; with MariaDB, or without Docker, the owner confirms a backup first. Both are in the upgrade test |
| Approval to merge and to tag | Owner |

### The payment check

On a **separate test shop** with its own appdata, the candidate's image by its full version, and the gateway's own **test mode**. Never real cards, coins or customers.

1. Make a product with a monthly price on a test media server, and buy it as a new customer. The invoice is paid **once**, the service is active, the invitation arrives.
2. Send the gateway's message again from its test panel. No second payment appears, and no second invitation.
3. Try a card that is declined. The invoice stays unpaid and no access is given.
4. Let the next invoice pass its date without a payment. Access is paused; pay it, and access returns.
5. Cancel the subscription. Access ends when the period does.
6. Refund a test payment, and see that the invoice and the subscription say what happened.

Note the version, the date, the gateway and the outcome of each step, without names or keys. Crypto needs [its own evidence](#remaining-crypto-acceptance-191-193-151); without it, it is released as off and for test networks only.

## Checklist for every release

Before a stable, beta or release candidate promotion, complete the
[release readiness section of the PR template](../.github/PULL_REQUEST_TEMPLATE.md).
Use the same checklist for API-created release PRs and work performed by
development agents. Dev images keep their existing CI gates and
do not need a separate release promotion review.

1. Compare the exact candidate with the previous applicable published
   release. Select the semantic version, check extension version metadata,
   channel policy and the approved Paymenter baseline.
2. Review and update README, feature lists, supported providers, screenshots,
   links, installation instructions and release-channel status. Describe only
   verified capabilities; do not present abandoned experiments as shipped
   functionality or an unapproved release as available.
3. Prepare the exact version section in CHANGELOG.md with user-visible
   changes, security fixes, upgrade instructions and known limitations.
   Review the generated GitHub notes against it; remove internal planning
   details and automated commit noise that do not belong in public notes.
4. Review affected API/extension documentation, gateway configuration,
   environment variables, official plugins and themes, Docker/Compose and
   Unraid templates, including separate official repositories where relevant.
   Review backup, migration and rollback instructions and the support matrix.
   Record why unchanged items are not applicable.
5. Verify the relevant payment and subscription lifecycle in an isolated
   sandbox: checkout, confirmed payment and invoice credit, duplicate or
   delayed events, retries, renewal, suspension, cancellation and applicable
   refund/dispute handling. Check media access and provider identity. For
   cryptocurrency changes, independently validate network, wallet and receipt
   evidence; do not claim live settlement is verified by fixture tests.
   Never use production customer funds or credentials for release testing.
6. Confirm all existing exact-candidate CI, compatibility, security,
   fresh-install, populated upgrade and rollback gates. Record real-provider
   and manual/browser checks and remaining limitations. Obtain explicit owner
   release approval before tagging.

After publication, verify the immutable image tag and digest, anonymous
pull, supported architectures, correct channel aliases and public release
notes. Ensure the notes match the reviewed changelog even when the release
was created by a workflow token. Update the external Unraid listing if
needed, keep legacy recovery artifacts, and communicate only verified
availability. Never move a published tag to repair documentation.

This is a required maintainer review, not automated README generation or a
new CI enforcement gate. Existing publication, Paymenter approval and
payment safety gates are unchanged.

## Verified development baseline

The 2026-12-12 candidate at 927545a09ed274a50ec614eb572fc3bd2fef7bf4 passed [tests](https://github.com/paywarr/Paywarr/actions/runs/48968697231), [Docker candidate gates](https://github.com/paywarr/Paywarr/actions/runs/48968697135) and [public Dev publication](https://github.com/paywarr/Paywarr/actions/runs/48968697116). 735 scenario checks passed, alongside browser, PHPStan, database integration, fresh install, login, populated upgrade/rollback and critical fixable vulnerability gates. AMD64 was verified. The published immutable Dev tag is 2.28.0-dev.927545a09ed2. Later revisions must pass their own gates.

### Verified Dev checkpoint — 2026-12-21

[Dev publication 50858978425](https://github.com/paywarr/Paywarr/actions/runs/50858978425) passed all 11 jobs. The [image job](https://github.com/paywarr/Paywarr/actions/runs/50858978425/job/156977842116) verifies revision `1853c675ff138f89d68ad91d598e54d1ccc6011d`, Paymenter v1.6.1 and immutable Dev tag `2.29.0-dev.1853c675ff13` plus `dev` at digest `sha256:567b1caca7efe983b74954c201d8175c4adc1bb69c998c5218e101e4d59794e0`. The upstream pin is in [paymenter-candidate.json](../paymenter-candidate.json). This is evidence for that Dev revision only, not for newer commits, real-provider settlement, or stable approval. Keep the compatibility allowlist unchanged until explicit approval.

### Remaining crypto acceptance (#191, #193, #151)

Run only against a disposable test installation, with fake products/customer accounts and mainnet not chosen on any gateway. Use the actual immutable candidate image, not the moving dev tag. Record candidate digest, Paymenter version, provider version/network, timestamps, expected versus actual outcome, and sanitized screenshots. Do not copy addresses, wallet keys, secrets, raw provider responses or real customer records into GitHub.

| Check | Expected evidence |
|---|---|
| BTC public testnet sandbox | Owner previously observed payment with 1/1 retained; independently repeat exact-candidate checkout, signed webhook or scheduler recovery, one native transaction and one activation. |
| XMR Stagenet sandbox | [Full checkout](moneropay-rpc.md#full-checkout-sandbox), pending invoice before 10 confirmations and independent unlocked-wallet verification, completed receipt, exactly one native transaction and activation. |
| Duplicate, partial, excess, late or missed receipt | Record each network separately against its documented rules. Never assume a simulated fixture or regtest result is a public network receipt. Verify repeat refresh and restart do not duplicate credit or provisioning. |
| Lightning | Actual synchronized test node and incoming liquidity, BOLT11 amount/expiry evidence and one real test payment. Missing liquidity/readiness must not be reported as a successful payment. See #191. |
| Paid admission | Separate test invoice per accepted gateway, reservation release/late settlement and refund handling; verify no extra seat or accidental service revocation. Keep paid admission off for live selling pending evidence. |
| Refund | Read-only quote/accounting review and authorized sandbox verification when available; provider-controlled payout is not implemented by a quote. Do not initiate a real refund as a test. |

For a local accounting checkpoint, copy the read-only helper from the checked-out repo to a **disposable** Paywarr container, then use its existing environment. Replace `Paywarr-test` and `123` with that test container and invoice:

```bash
docker cp tools/crypto-invoice-evidence.php Paywarr-test:/tmp/crypto-invoice-evidence.php
docker exec -w /app Paywarr-test sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="echo json_encode((require \"/tmp/crypto-invoice-evidence.php\")(123), JSON_PRETTY_PRINT);"'
docker exec Paywarr-test rm -f /tmp/crypto-invoice-evidence.php
```

Record before transfer, after detection, after verified settlement and after repeated checks/restart. The report lists only local invoice status, counts of native transactions, service statuses, network/state and recorded confirmation/credit-claim counts. It makes no provider calls, cannot distinguish simulated from real chain receipts, and does not prove a provider account was actually provisioned. The operator must supply separate provider-side and provisioning evidence; a missing count remains unknown. Local service IDs must identify the same disposable service throughout; never use these captures from production. More than one BTC claim may be legitimate for a split payment; the native credit must still be exactly once for a fresh single-payment test invoice.

For the fresh **single-payment on-chain BTC or XMR sandbox** acceptance
case, save four reports as `before.json`, `detected.json`, `settled.json`
and `restart.json` (after repeated refresh and restart of the same isolated
container). Capture the first checkpoint **after starting checkout but before
transferring**, the second after detection below the configured confirmation
threshold, the third after verified settlement and service activation, and
the last after restart. A missing checkpoint or unavailable confirmation is
incomplete evidence, not a pass. The report now includes the synthetic local
attempt and service IDs and separate sandbox/live claim counts. On a development machine
with Python 3, run:

```bash
python3 tools/check-crypto-sandbox-evidence.py --coin BTC before.json detected.json settled.json restart.json
# Use --coin XMR for Stagenet.
```

The check requires a single unchanged local invoice/attempt and service,
no competing gateway, no native credit before settlement, one sandbox claim
and one native transaction after settlement, retained confirmation evidence
and identical local accounting after restart. It rejects a live-network
claim, missing data or duplicate credit. It is intentionally not the check
for Lightning, multi-transaction/split receipts, paid admission, refunds,
other providers or production data. A PASS only validates local accounting;
record the actual candidate digest, exact source revision, real independent
provider/wallet receipt, native service provisioning and redacted screenshots
separately. Never send new funds to recover a missing checkpoint.

### Seeing a real test payment in a customer design

A design only draws what the gateway reports, so browser tests with invented
states show the drawing and prove nothing about a payment. To accept a design
(e.g. Meridian) with real test coins, on the same disposable installation and
candidate as above, with the existing BTCPay testnet store and Stagenet wallet
service, mainnet not chosen on either gateway:

1. Set both gateways to **Sandbox**, and choose the design under Settings → Theme.
   Both **Test connection** checks must pass first.
2. As staff who manage gateways, make one new order per coin and start the
   checkout. Compare network, amount and address with the wallet before sending.
3. Send the exact amount once. Capture the page while waiting, while confirming
   and when recorded, at a desktop and a phone width, and let the page update by
   itself. The count shown must match the provider's at that moment.
4. Take the four local reports and run `check-crypto-sandbox-evidence.py` as
   above, for `BTC` and for `XMR`.

| Record per coin | Source |
|---|---|
| Transaction, amount and confirmations | BTCPay Server or the Stagenet wallet, not the page |
| One native transaction, invoice paid, service active | The four local reports |
| Waiting, confirming and recorded states | Redacted screenshots of the design |

Mark a coin **verified (real test network)** only with all three. Anything drawn
from fixtures is **simulated**, and an interrupted run is **incomplete**.

#### Test payments still open for Ember (2026-12-24)

None of these has been made. Until they are, Ember's payment pages are
**simulated** only. Each needs the owner's test store or wallet and the steps
above; never mainnet.

| # | Network | Payment | The page must show, without a reload | Result |
|---|---|---|---|---|
| 1 | Bitcoin testnet | The exact amount, once, on-chain | Waiting, then as many blocks as BTCPay counts, then the pass once BTCPay has settled and the invoice is paid | Open |
| 2 | Bitcoin testnet | About half, then the rest before the time runs out | "Part of the amount has arrived" with the rest as the new amount and code, no blocks and no pass; then as 1 | Open |
| 3 | Bitcoin testnet | About half, and nothing more | "We need to look at this payment" after the time ran out, no pass, the service not active, the attempt under review in admin | Open |
| 4 | Bitcoin testnet, Lightning | The Lightning invoice, once | The pass without blocks. Follow the [Lightning procedure](btcpay-lightning-evidence.md) | Open |
| 5 | Monero Stagenet | The exact amount, once | Waiting, then 0 to 10 confirmations as the wallet counts them, the pass only after the independent check has credited the invoice | Open |
| 6 | Monero Stagenet | As 5, with the container restarted at about 5 confirmations | The count goes on from the wallet's number, and one credit only | Open |

A part payment (2 and 3) is outside `check-crypto-sandbox-evidence.py`: record
BTCPay's own payment list, the native transactions and the service status by
hand. Do 1 and 5 first; they decide whether the design may be called verified.

#### Test payments still open for Jade (2026-12-24)

None has been made, so Jade's payment pages are **simulated** only. The six
payments are the same as Ember's above, with the lock in place of the blocks and
its opening in place of the pass: one bolt for each confirmation BTCPay or the
wallet counts, no bolts and no opening for a part payment, and one bolt without
numbers for Lightning. All six are Open.

#### Test payments still open for Crimson (2026-12-25)

None has been made, so Crimson's payment pages are **simulated** only. The six
payments are the same as Ember's above, with the gate in place of the blocks and
its opening in place of the pass: one door for each confirmation, no gate
for a part payment, and a gate ajar without numbers when there is no count. All six are Open.

## Scope and known limitations

| Area | Scope |
|---|---|
| Paymenter | 1.6.2 is pinned and approved for stable by the owner on 2026-12-30, on the exact digest in `paymenter-candidate.json`. Another version or digest needs its own approval. |
| Database | SQLite or MariaDB; matching pre-update database, key and uploads are required for rollback. |
| Next Experience | The new customer pages, Media operations and Insights are tested against simulated services only ([what was not run](next-experience.md#n10-the-whole-check)). |
| Media servers | Plex, Jellyfin, Emby and Silo have scenario coverage. Live provisioning, identity, suspension, recovery and revocation need authorized sandbox validation. |
| Plex replacement | Review library mapping and affected subscriptions manually; ambiguous grants and existing accepted shares require individual review. |
| Silo | Native live data and Tracearr Silo ingestion are supported paths; account-specific quota and stream-limit behavior depends on upstream capabilities and configuration. |
| Billing | Local subscription/refund scenarios tested; external payment gateway refunds and disputes require sandbox verification and manual handling until supported. |
| Recovery | New offline checkpoint helper has contract tests; real stopped-container restore must be validated. |

The default-branch legacy Paymenter schedule must be replaced with the reviewed daily compatibility policy before relying on automatic protection. Automatic candidate PR creation requires repository-scoped credentials; never publish them.

See [public version reset](public-version-reset.md) for registry migration and retained release history.

## Before stable publication

- Verify an isolated Unraid Dev installation and the provider/billing/recovery workflows above.
- Publish accurate release notes, supported matrix and limitations; prepare matching stable metadata and tag.
- Verify the exact stable candidate, public image digest and registry pull through the existing gated workflow; only promote new-registry stable/latest after verification. Preserve legacy appdata and images.
- Owner approved direct stable publication and continuation of the 2.x series on 2026-12-17. This does not bypass the automated gates or approve live Monero settlement.
- For Unraid Community Applications, validate the public template repository and complete the submission portal review. No catalog approval is implied by a green GitHub build.

Report issues with version, platform, database type and redacted logs. Do not use production customer accounts or payment credentials in a beta test.
