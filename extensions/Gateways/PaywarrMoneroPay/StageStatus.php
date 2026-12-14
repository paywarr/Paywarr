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
        return !$receipt['complete'] && $unlocked<$expected?'confirming':'review';
    }
}
