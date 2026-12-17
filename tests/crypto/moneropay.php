<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ReceiptPolicy;

require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/ReceiptPolicy.php';

$tx = ['amount'=>200000000, 'confirmations'=>10, 'locked'=>false, 'double_spend_seen'=>false,
    'tx_hash'=>str_repeat('a',64)];
$receipt = ['amount'=>['expected'=>200000000,'covered'=>['total'=>200000000,'unlocked'=>200000000]],
    'complete'=>true,'transactions'=>[$tx]];
$check = static function (bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException($label); }
};
$check(ReceiptPolicy::readyForReview(200000000,$receipt), 'exact unlocked payment should reach review');
$check(!ReceiptPolicy::readyForReview(200000001,$receipt), 'changed quote accepted');
$check(!ReceiptPolicy::readyForReview(200000000,array_replace($receipt,['complete'=>false])), 'incomplete accepted');
foreach ([
    ['amount'=>199999999], ['amount'=>200000001], ['amount'=>200000000.0],
    ['confirmations'=>9], ['locked'=>true], ['double_spend_seen'=>true], ['tx_hash'=>'invalid'],
] as $change) {
    $changed=array_replace($receipt,['transactions'=>[array_replace($tx,$change)]]);
    $check(!ReceiptPolicy::readyForReview(200000000,$changed),'invalid transaction accepted: '.json_encode($change));
}
$check(!ReceiptPolicy::readyForReview(200000000,array_replace($receipt,['transactions'=>[$tx,$tx]])), 'duplicate transaction accepted');
foreach ([199999999,200000001] as $wrong) {
    $changed=$receipt; $changed['amount']['covered']['total']=$wrong;
    $check(!ReceiptPolicy::readyForReview(200000000,$changed), 'non-exact total accepted');
}
$changed=$receipt; $changed['amount']['covered']['unlocked']=0;
$check(!ReceiptPolicy::readyForReview(200000000,$changed), 'locked funds accepted');
$check(!ReceiptPolicy::readyForReview(0,$receipt), 'zero quote accepted');
echo "MoneroPay receipt assessment passed\n";
