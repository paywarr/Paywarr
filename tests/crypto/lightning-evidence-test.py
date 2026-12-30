"""Simulated records only; actual Lightning settlement needs the owner node."""
import copy
import hashlib
import importlib.util
import pathlib
import json
import subprocess
import sys
import tempfile
import time
import unittest

spec = importlib.util.spec_from_file_location(
    "ln", pathlib.Path(__file__).resolve().parents[2] / "tools/lightning-evidence.py")
ln = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ln)


def records(network="testnet"):
    currency = {"testnet": "tb", "regtest": "bcrt"}[network]
    bolt = "ln" + currency + "fixture-not-a-real-invoice"
    preimage = "ab" * 32
    payment_hash = hashlib.sha256(bytes.fromhex(preimage)).hexdigest()
    checkout = {"phase": "awaiting", "payment": {"lightning": bolt, "lightning_amount": "0.00000001234",
                 "lightning_remaining": 60, "address": currency + "1fixture"}}
    decoded = {"type": "bolt11 invoice", "valid": True, "currency": currency, "amount_msat": 1234,
               "created_at": 1000, "expiry": 900, "payment_hash": payment_hash}
    row = {"bolt11": bolt, "payment_hash": payment_hash, "amount_msat": 1234,
           "expires_at": 1900, "status": "unpaid"}
    unpaid = {"invoices": [row]}
    settled = {"invoices": [dict(row, status="paid", amount_received_msat=1234,
                                 paid_at=1050, payment_preimage=preimage)]}
    final = {"phase": "credited", "payment": None, "confirmation": None,
             "receipt": {"received": "0.00000001234", "transactions": []}}
    attempt = {"network": "test", "state": "pending", "recorded_confirmations": None,
               "required_confirmations": None, "matching_native_transactions": 0, "credit_claims": 0, "local_attempt_id": 7,
               "sandbox_credit_claims": 0, "live_credit_claims": 0}
    before = {"evidence_scope": "local accounting only; not independent provider evidence", "invoice_id": 42, "invoice_status": "pending", "native_transactions": 0,
              "service_status_counts": {"pending": 1}, "attempts": {"BTC": [attempt], "XMR": []}}
    after = {"evidence_scope": "local accounting only; not independent provider evidence", "invoice_id": 42, "invoice_status": "paid", "native_transactions": 1,
             "service_status_counts": {"active": 1},
             "attempts": {"BTC": [dict(attempt, state="credited", credit_claims=1,
                                       matching_native_transactions=1, sandbox_credit_claims=1)], "XMR": []}}
    return [checkout, decoded, unpaid, settled, final, before, after, network, 1020, 1800]


class LightningEvidenceTests(unittest.TestCase):
    def test_exact_sandbox_paths(self):
        for network in ("testnet", "regtest"):
            with self.subTest(network=network):
                ln.verify_settlement(*records(network))

    def test_amount_precision(self):
        self.assertEqual(ln.btc_msat("0.00000000001"), 1)
        self.assertEqual(ln.btc_msat("1.00000000001"), 100000000001)
        for value in ("0", "1e-8", "0.000000000001", "-1", 0.001, True, None, "1."):
            with self.subTest(value=value), self.assertRaises(ln.EvidenceError):
                ln.btc_msat(value)

    def test_rejects_mismatches(self):
        mutations = [
            (0, ("phase",), "partial"),
            (0, ("payment", "lightning_remaining"), 0),
            (0, ("payment", "lightning_remaining"), 61),
            (0, ("payment", "lightning_amount"), "0.00000001235"),
            (0, ("payment", "lightning"), "lnbcwrong"),
            (0, ("payment", "address"), "bc1wrong"),
            (1, ("valid",), False),
            (1, ("currency",), "bc"),
            (1, ("amount_msat",), True),
            (1, ("amount_msat",), None),
            (1, ("expiry",), 30),
            (1, ("created_at",), 1100),
            (2, ("invoices",), []),
            (2, ("invoices", 0, "status"), "paid"),
            (2, ("invoices", 0, "bolt11"), "lntbother"),
            (2, ("invoices", 0, "payment_hash"), "cd" * 32),
            (3, ("invoices", 0, "status"), "unpaid"),
            (3, ("invoices", 0, "amount_received_msat"), 1233),
            (3, ("invoices", 0, "amount_received_msat"), 1235),
            (3, ("invoices", 0, "paid_at"), 1019),
            (3, ("invoices", 0, "paid_at"), 1800),
            (3, ("invoices", 0, "payment_preimage"), "cd" * 32),
            (3, ("invoices", 0, "paid_outpoint"), {"txid": "redacted"}),
            (4, ("confirmation",), {"progress": None}),
            (4, ("receipt", "transactions"), ["redacted"]),
            (4, ("receipt", "received"), "1"),
            (5, ("native_transactions",), 1),
            (5, ("evidence_scope",), "provider evidence"),
            (5, ("service_status_counts",), {"pending": True}),
            (6, ("attempts", "XMR"), None),
            (5, ("service_status_counts",), {"active": 1}),
            (6, ("invoice_id",), 43),
            (6, ("native_transactions",), 2),
            (6, ("attempts", "BTC", 0, "network"), "live"),
            (6, ("attempts", "BTC", 0, "credit_claims"), 2),
            (6, ("attempts", "BTC", 0, "local_attempt_id"), 8),
            (6, ("attempts", "BTC", 0, "sandbox_credit_claims"), 0),
            (6, ("attempts", "BTC", 0, "live_credit_claims"), 1),
            (6, ("attempts", "BTC", 0, "recorded_confirmations"), 1),
            (6, ("attempts", "XMR"), [{}]),
        ]
        for index, path, value in mutations:
            args = records()
            target = args[index]
            for part in path[:-1]:
                target = target[part]
            target[path[-1]] = value
            with self.subTest(index=index, path=path, value=value), self.assertRaises(ln.EvidenceError):
                ln.verify_settlement(*args)
        for index, value in ((7, "mainnet"), (8, 999), (9, 1079)):
            args = records()
            args[index] = value
            with self.subTest(index=index), self.assertRaises(ln.EvidenceError):
                ln.verify_settlement(*args)

    def test_restart_must_preserve_accounting(self):
        after = records()[6]
        ln.verify_restart(after, copy.deepcopy(after))
        for field, value in (("native_transactions", 2), ("invoice_id", 43), ("service_status_counts", {"pending": 1})):
            changed = copy.deepcopy(after)
            changed[field] = value
            with self.subTest(field=field), self.assertRaises(ln.EvidenceError):
                ln.verify_restart(after, changed)

    def test_cli_and_redaction(self):
        args = records()
        now = int(time.time())
        for record in (args[1],):
            record["created_at"] = now - 20
        for snapshot in (args[2], args[3]):
            snapshot["invoices"][0]["expires_at"] = now + 880
        args[3]["invoices"][0]["paid_at"] = now
        with tempfile.TemporaryDirectory() as tmp:
            flags = [sys.executable, spec.origin, "settled", "--network", "testnet",
                     "--observed-at", str(now), "--provider-expires-at", str(now + 800)]
            names = ("checkout", "decoded", "unpaid", "settled", "final", "before", "after")
            for name, value in zip(names, args):
                path = pathlib.Path(tmp) / (name + ".json")
                path.write_text(json.dumps(value))
                flags.extend(("--" + name, str(path)))
            restart = pathlib.Path(tmp) / "restart.json"
            restart.write_text(json.dumps(args[6]))
            flags.extend(("--restart", str(restart)))
            result = subprocess.run(flags, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0)
            self.assertEqual(result.stdout.strip(), "sandbox-lightning-settlement-consistent")
            # Failed data and file parsing must not print payment secrets or raw data.
            (pathlib.Path(tmp) / "settled.json").write_text('{"secret":"never-print-this"')
            result = subprocess.run(flags, capture_output=True, text=True)
            self.assertEqual(result.returncode, 1)
            self.assertNotIn("never-print-this", result.stdout + result.stderr)

    def test_duplicate_node_record(self):
        args = records()
        args[3]["invoices"].append(copy.deepcopy(args[3]["invoices"][0]))
        with self.assertRaises(ln.EvidenceError):
            ln.verify_settlement(*args)


if __name__ == "__main__":
    unittest.main()
