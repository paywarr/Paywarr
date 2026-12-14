<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

final class StageStatus
{
    public static function classify(int $expected,array $receipt,bool $expired=false): string
    {
        $total=$receipt['amount']['covered']['total']??null;
        $unlocked=$receipt['amount']['covered']['unlocked']??null;
        if ($expected<=0 || ($receipt['amount']['expected']??null)!==$expected ||
            !is_int($total) || !is_int($unlocked) || $total<0 || $unlocked<0 || $unlocked>$total ||
            !is_bool($receipt['complete']??null) || !is_array($receipt['transactions']??null)) {
            return 'review';
        }
        if ($expired) { return $total===0?'expired':'review'; }
        if ($total===0) {
            return $receipt['complete']===false && $receipt['transactions']===[]?'pending':'review';
        }
        if ($total!==$expected) { return 'review'; }
        if (ReceiptPolicy::readyForReview($expected,$receipt)) { return 'test_paid'; }
        $transactions=$receipt['transactions'];
        if (!array_is_list($transactions) || count($transactions)!==1 || !is_array($transactions[0])) {
            return 'review';
        }
        $tx=$transactions[0];
        return !$receipt['complete'] && $unlocked<$expected &&
            ($tx['amount']??null)===$expected &&
            is_int($tx['confirmations']??null) && $tx['confirmations']>=0 &&
            ($tx['locked']??null)===true && ($tx['double_spend_seen']??null)===false &&
            is_string($tx['tx_hash']??null) && preg_match('/\A[a-f0-9]{64}\z/',$tx['tx_hash'])===1
            ?'confirming':'review';
    }
}
