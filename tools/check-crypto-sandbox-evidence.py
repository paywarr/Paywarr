#!/usr/bin/env python3
"""Check four sanitized local-accounting checkpoints for one sandbox payment.

Not a provider/chain verifier or release-approval tool. Only for a fresh test
invoice with one service and one on-chain BTC or one Stagenet XMR receipt.
"""
import argparse
import json
from pathlib import Path


class EvidenceError(ValueError):
    pass


def require(condition, message):
    if not condition:
        raise EvidenceError(message)


def integer(value):
    return type(value) is int


def verify(coin, reports):
    require(coin in ("BTC", "XMR"), "Unsupported sandbox coin.")
    require(len(reports) == 4, "Four checkpoints required.")
    network = "test" if coin == "BTC" else "stagenet"
    other = "XMR" if coin == "BTC" else "BTC"
    names = ("before", "detected", "settled", "restart")
    invoice_id = None
    attempt_id = None
    service_id = None
    for name, report in zip(names, reports):
        require(isinstance(report, dict), f"{name}: malformed report.")
        require(report.get("evidence_scope") == "local accounting only; not independent provider evidence",
                f"{name}: unsupported evidence scope.")
        current_id = report.get("invoice_id")
        require(integer(current_id) and current_id > 0, f"{name}: missing test invoice ID.")
        if invoice_id is None:
            invoice_id = current_id
        require(current_id == invoice_id, f"{name}: invoice changed.")
        attempts = report.get("attempts")
        require(isinstance(attempts, dict) and attempts.get(other) == [],
                f"{name}: competing gateway attempt or missing accounting table.")
        rows = attempts.get(coin)
        require(isinstance(rows, list) and len(rows) == 1 and isinstance(rows[0], dict),
                f"{name}: expected exactly one sandbox attempt.")
        row = rows[0]
        local_id = row.get("local_attempt_id")
        require(integer(local_id) and local_id > 0, f"{name}: missing local attempt ID.")
        if attempt_id is None:
            attempt_id = local_id
        require(local_id == attempt_id, f"{name}: attempt changed.")
        require(row.get("network") == network, f"{name}: not the expected test network.")

        settled = name in ("settled", "restart")
        count = 1 if settled else 0
        require(report.get("invoice_status") == ("paid" if settled else "pending"),
                f"{name}: unexpected native invoice state.")
        services = report.get("service_status_counts")
        expected_service = "active" if settled else "pending"
        require(isinstance(services, dict) and set(services) == {expected_service}
                and integer(services[expected_service]) and services[expected_service] == 1,
                f"{name}: expected exactly one test service in the correct state.")
        ids = report.get("local_service_ids")
        require(isinstance(ids, list) and len(ids) == 1 and integer(ids[0]) and ids[0] > 0,
                f"{name}: expected exactly one local service ID.")
        if service_id is None:
            service_id = ids[0]
        require(ids[0] == service_id, f"{name}: service changed.")
        for field in ("native_transactions",):
            require(integer(report.get(field)) and report[field] == count,
                    f"{name}: unexpected native transaction count.")
        for field in ("matching_native_transactions", "credit_claims", "sandbox_credit_claims"):
            require(integer(row.get(field)) and row[field] == count,
                    f"{name}: unexpected {field}.")
        require(integer(row.get("live_credit_claims")) and row["live_credit_claims"] == 0,
                f"{name}: live credit or missing claim attribution.")

        if settled:
            require(row.get("state") == "credited", f"{name}: expected credited attempt.")
        else:
            require(isinstance(row.get("state"), str)
                    and row["state"] not in ("credited", "crediting", "review", "failed", "expired"),
                    f"{name}: invalid pending attempt state.")

        if name != "before":
            observed = row.get("recorded_confirmations")
            required = row.get("required_confirmations")
            require(integer(required) and required in ((1, 2, 6) if coin == "BTC" else (10,)),
                    f"{name}: missing or unsupported confirmation policy.")
            require(integer(observed) and observed >= 0,
                    f"{name}: confirmation evidence unavailable.")
            if name == "detected":
                require(observed < required, "detected: capture before required confirmations.")
                threshold = required
            else:
                require(required == threshold and observed >= required,
                        f"{name}: confirmation threshold was not retained or met.")

    require(reports[2] == reports[3], "restart: local accounting evidence changed after settlement.")
    return "PASS: one sandbox native credit and stable local accounting; independent provider and provisioning evidence still required."


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--coin", required=True, choices=["BTC", "XMR"])
    parser.add_argument("before", type=Path)
    parser.add_argument("detected", type=Path)
    parser.add_argument("settled", type=Path)
    parser.add_argument("restart", type=Path)
    args = parser.parse_args()
    try:
        reports = [json.loads(p.read_text(encoding="utf-8"))
                   for p in (args.before, args.detected, args.settled, args.restart)]
        print(verify(args.coin, reports))
    except (OSError, ValueError) as error:
        # Never echo raw report contents, customer identifiers or provider data.
        if isinstance(error, EvidenceError):
            parser.exit(1, f"FAIL: {error}\n")
        parser.exit(1, "FAIL: a checkpoint could not be read as JSON.\n")


if __name__ == "__main__":
    main()
