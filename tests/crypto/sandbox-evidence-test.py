#!/usr/bin/env python3
"""Regression checks for the offline local-accounting evidence gate."""
import copy
import runpy
import unittest
from pathlib import Path

MODE = runpy.run_path(str(Path(__file__).resolve().parents[2] / "tools/check-crypto-sandbox-evidence.py"))
verify = MODE["verify"]
EvidenceError = MODE["EvidenceError"]


def fixture(coin):
    other = "XMR" if coin == "BTC" else "BTC"
    required = 1 if coin == "BTC" else 10
    snapshots = []
    for index in range(4):
        settled = index >= 2
        n = int(settled)
        snapshots.append({
            "evidence_scope": "local accounting only; not independent provider evidence",
            "invoice_id": 123,
            "invoice_status": "paid" if settled else "pending",
            "native_transactions": n,
            "local_service_ids": [77],
            "service_status_counts": {"active" if settled else "pending": 1},
            "attempts": {coin: [{
                "local_attempt_id": 8,
                "network": "test" if coin == "BTC" else "stagenet",
                "state": "credited" if settled else "pending",
                "recorded_confirmations": None if index == 0 else required if settled else required - 1,
                "required_confirmations": None if index == 0 else required,
                "matching_native_transactions": n,
                "credit_claims": n,
                "sandbox_credit_claims": n,
                "live_credit_claims": 0,
            }], other: []},
        })
    return snapshots


class SandboxEvidence(unittest.TestCase):
    def test_both_networks(self):
        for coin in ("BTC", "XMR"):
            self.assertIn("independent provider", verify(coin, fixture(coin)))

    def test_reject_unsafe_or_incomplete_report(self):
        for coin in ("BTC", "XMR"):
            other = "XMR" if coin == "BTC" else "BTC"
            cases = [
                (0, "invoice_id", 321),
                (1, "native_transactions", 1),
                (1, "local_service_ids", [78]),
                (2, "local_service_ids", []),
                (2, "local_service_ids", [77, 78]),
                (3, "local_service_ids", [True]),
                (1, "service_status_counts", {"active": 1}),
                (2, "native_transactions", 2),
                (3, "invoice_status", "pending"),
            ]
            for index, key, value in cases:
                reports = fixture(coin)
                reports[index][key] = value
                with self.subTest(coin=coin, key=key), self.assertRaises(EvidenceError):
                    verify(coin, reports)
            for index, field, value in [
                (0, "network", "mainnet"),
                (1, "local_attempt_id", 9),
                (1, "recorded_confirmations", None),
                (1, "credit_claims", 1),
                (2, "live_credit_claims", 1),
                (2, "sandbox_credit_claims", 0),
                (2, "matching_native_transactions", 2),
                (2, "required_confirmations", 0),
                (3, "recorded_confirmations", 99),
            ]:
                reports = fixture(coin)
                reports[index]["attempts"][coin][0][field] = value
                with self.subTest(coin=coin, field=field), self.assertRaises(EvidenceError):
                    verify(coin, reports)
            reports = fixture(coin)
            reports[0]["attempts"][other] = [copy.deepcopy(reports[0]["attempts"][coin][0])]
            with self.assertRaises(EvidenceError):
                verify(coin, reports)
            reports = fixture(coin)
            reports[2]["attempts"][coin][0]["sandbox_credit_claims"] = None
            with self.assertRaises(EvidenceError):
                verify(coin, reports)


if __name__ == "__main__":
    unittest.main()
