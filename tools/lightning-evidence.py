#!/usr/bin/env python3
"""Compare private sandbox checkout captures with Core Lightning node records.

Read-only, offline operator evidence; no provider calls or payment authority.
"""
import argparse
import hashlib
import json
import re
import sys
import time
from pathlib import Path


class EvidenceError(ValueError):
    pass


def require(condition, message):
    if not condition:
        raise EvidenceError(message)


def object_at(value):
    require(isinstance(value, dict), "expected a JSON object")
    return value


def integer(value, minimum=0):
    require(type(value) is int and minimum <= value <= 2**64 - 1, "invalid integer")
    return value


def btc_msat(value):
    # No floats, rounding, exponential notation or fractional millisatoshis.
    require(isinstance(value, str) and re.fullmatch(r"[0-9]{1,8}(?:\.[0-9]{1,11})?", value),
            "invalid exact BTC amount")
    whole, _, fraction = value.partition(".")
    return integer(int(whole) * 100_000_000_000 + int(fraction.ljust(11, "0")), 1)


def hex32(value):
    require(isinstance(value, str) and re.fullmatch(r"[0-9a-f]{64}", value),
            "invalid node payment identifier")
    return value


def node_invoice(snapshot, bolt, decoded, amount, expiry):
    rows = object_at(snapshot).get("invoices")
    require(isinstance(rows, list) and len(rows) == 1, "expected exactly one node invoice")
    row = object_at(rows[0])
    require(row.get("bolt11") == bolt and row.get("payment_hash") == decoded["payment_hash"],
            "node invoice does not match checkout")
    require(integer(row.get("amount_msat"), 1) == amount, "node invoice amount differs")
    require(integer(row.get("expires_at"), 1) == expiry, "node invoice expiry differs")
    require("paid_outpoint" not in row, "on-chain fallback is not Lightning evidence")
    return row


def verify_quote(checkout, decoded, unpaid, network, observed, provider_expiry):
    require(network in ("testnet", "regtest"), "only testnet or regtest is allowed")
    expected = {"testnet": "tb", "regtest": "bcrt"}[network]
    checkout, decoded = object_at(checkout), object_at(decoded)
    require(checkout.get("phase") == "awaiting", "checkout is not awaiting payment")
    quote = object_at(checkout.get("payment"))
    bolt = quote.get("lightning")
    require(isinstance(bolt, str) and bolt.startswith("ln" + expected) and len(bolt) <= 8192,
            "checkout has no expected-network BOLT11")
    require(isinstance(quote.get("address"), str) and quote["address"].startswith(expected + "1"),
            "checkout on-chain alternative is not on the expected network")
    require(1 <= integer(quote.get("lightning_remaining")) <= 60, "checkout quote is not fresh")
    amount = btc_msat(quote.get("lightning_amount"))
    require(decoded.get("type") == "bolt11 invoice" and decoded.get("valid") is True,
            "node did not validate BOLT11")
    require(decoded.get("currency") == expected, "decoded BOLT11 is on the wrong network")
    require(integer(decoded.get("amount_msat"), 1) == amount, "decoded amount differs from checkout")
    hex32(decoded.get("payment_hash"))
    created = integer(decoded.get("created_at"), 1)
    expiry = integer(created + integer(decoded.get("expiry"), 1), 1)
    observed = integer(observed, 1)
    provider_expiry = integer(provider_expiry, 1)
    require(created <= observed < min(expiry, provider_expiry), "quote or invoice is expired/not yet valid")
    # The provider envelope is an upper bound, not a decoded expiry. Refuse an
    # advertised duration that outlives the actual BOLT11 (or provider invoice).
    require(observed + quote["lightning_remaining"] <= min(expiry, provider_expiry),
            "checkout visibility exceeds payment expiry")
    row = node_invoice(unpaid, bolt, decoded, amount, expiry)
    require(row.get("status") == "unpaid" and "paid_at" not in row
            and "amount_received_msat" not in row and "payment_preimage" not in row,
            "node invoice was not unpaid")
    return bolt, amount, expiry


def local_state(snapshot, paid):
    snapshot = object_at(snapshot)
    require(snapshot.get("evidence_scope") == "local accounting only; not independent provider evidence",
            "unsupported local evidence scope")
    invoice_id = integer(snapshot.get("invoice_id"), 1)
    count = int(paid)
    require(snapshot.get("invoice_status") == ("paid" if paid else "pending")
            and integer(snapshot.get("native_transactions")) == count,
            "local invoice or native transaction count differs")
    services = object_at(snapshot.get("service_status_counts"))
    expected = "active" if paid else "pending"
    require(set(services) == {expected} and integer(services[expected]) == 1,
            "expected one sandbox service in the required state")
    attempts = object_at(snapshot.get("attempts"))
    require(attempts.get("XMR") == [], "unexpected Monero attempt or missing accounting table")
    rows = attempts.get("BTC")
    require(isinstance(rows, list) and len(rows) == 1, "expected one Bitcoin attempt")
    row = object_at(rows[0])
    require(row.get("network") == "test" and row.get("state") == ("credited" if paid else "pending"),
            "local Bitcoin attempt is not in the expected sandbox state")
    require("recorded_confirmations" in row and row["recorded_confirmations"] is None
            and "required_confirmations" in row and row["required_confirmations"] is None,
            "Lightning must not report block confirmations")
    require(integer(row.get("matching_native_transactions")) == count
            and integer(row.get("credit_claims")) == count, "native transaction or credit claim differs")
    require(integer(row.get("sandbox_credit_claims")) == count, "sandbox credit claim differs")
    require(integer(row.get("live_credit_claims")) == 0, "unexpected live credit claim")
    return invoice_id, integer(row.get("local_attempt_id"), 1)


def verify_settlement(checkout, decoded, unpaid, settled, final, before, after,
                      network, observed, provider_expiry):
    bolt, amount, expiry = verify_quote(checkout, decoded, unpaid, network, observed, provider_expiry)
    row = node_invoice(settled, bolt, decoded, amount, expiry)
    require(row.get("status") == "paid"
            and integer(row.get("amount_received_msat"), 1) == amount,
            "node did not receive exactly the quoted Lightning amount")
    paid_at = integer(row.get("paid_at"), 1)
    require(observed <= paid_at < min(expiry, provider_expiry), "node payment outside checkout validity")
    # Standard SHA-256 checks the receiver's settlement preimage privately.
    require(hashlib.sha256(bytes.fromhex(hex32(row.get("payment_preimage")))).hexdigest()
            == decoded["payment_hash"], "node settlement preimage does not match")
    final = object_at(final)
    require(final.get("phase") == "credited" and final.get("payment") is None
            and final.get("confirmation") is None, "checkout is not a completed Lightning receipt")
    receipt = object_at(final.get("receipt"))
    require(btc_msat(receipt.get("received")) == amount and receipt.get("transactions") == [],
            "receipt amount differs or reports on-chain transactions")
    require(local_state(before, False) == local_state(after, True), "local invoice or attempt changed")


def verify_restart(after, restart):
    require(local_state(after, True) == local_state(restart, True),
            "local invoice or attempt changed after restart")
    require(after == restart, "local accounting changed after restart")


def load(path):
    # Never print raw captures (including JSON parsing exceptions).
    with Path(path).open("rb") as stream:
        raw = stream.read(1024 * 1024 + 1)
    require(len(raw) <= 1024 * 1024, "capture too large")
    return json.loads(raw)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("stage", choices=("quote", "settled"))
    parser.add_argument("--network", required=True, choices=("testnet", "regtest"))
    parser.add_argument("--checkout", required=True)
    parser.add_argument("--decoded", required=True)
    parser.add_argument("--unpaid", required=True)
    parser.add_argument("--observed-at", type=int, required=True)
    parser.add_argument("--provider-expires-at", type=int, required=True)
    for name in ("settled", "final", "before", "after", "restart"):
        parser.add_argument("--" + name)
    args = parser.parse_args()
    try:
        quote = load(args.checkout), load(args.decoded), load(args.unpaid)
        context = args.network, args.observed_at, args.provider_expires_at
        require(args.observed_at <= int(time.time()), "capture timestamp is in the future")
        if args.stage == "quote":
            _, _, expiry = verify_quote(*quote, *context)
            require(int(time.time()) < min(expiry, args.provider_expires_at,
                                          args.observed_at + quote[0]["payment"]["lightning_remaining"]),
                    "checkout observation is no longer fresh; capture again")
            local_state(load(args.before), False)
            print("sandbox-lightning-quote-consistent")
        else:
            settled = load(args.settled)
            after = load(args.after)
            verify_settlement(*quote, settled, load(args.final),
                              load(args.before), after, *context)
            require(settled["invoices"][0]["paid_at"] <= int(time.time()),
                    "recorded payment is in the future")
            verify_restart(after, load(args.restart))
            print("sandbox-lightning-settlement-consistent")
    except EvidenceError as exc:
        print("Evidence rejected: " + str(exc), file=sys.stderr)
        return 1
    except (OSError, ValueError, TypeError, KeyError, OverflowError):
        print("Evidence rejected: missing or invalid capture", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
