<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

/** A provider report is only a review candidate, never proof sufficient for ledger credit. */
final class ReceiptPolicy
{
    public static function readyForReview(int $expected, array $receipt): bool
    {
        if ($expected <= 0 || ($receipt['complete'] ?? null) !== true ||
            ($receipt['amount']['expected'] ?? null) !== $expected ||
            ($receipt['amount']['covered']['total'] ?? null) !== $expected ||
            ($receipt['amount']['covered']['unlocked'] ?? null) !== $expected) {
            return false;
        }
        $transactions = $receipt['transactions'] ?? null;
        if (!is_array($transactions) || !array_is_list($transactions) || count($transactions) !== 1) {
            return false;
        }
        $tx = $transactions[0];
        return is_array($tx) && ($tx['amount'] ?? null) === $expected &&
            is_int($tx['confirmations'] ?? null) && $tx['confirmations'] >= 10 &&
            ($tx['locked'] ?? null) === false && ($tx['double_spend_seen'] ?? null) === false &&
            is_string($tx['tx_hash'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/', $tx['tx_hash']) === 1;
    }
}
