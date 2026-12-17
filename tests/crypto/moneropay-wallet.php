<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletReceiptPolicy;
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/WalletReceiptPolicy.php';

$addr='7'.str_repeat('A',94);
$hash=str_repeat('a',64);
$local=['address'=>$addr,'atomic_amount'=>100,'created_height'=>100,'account_index'=>0,'address_index'=>1];
$provider=['amount'=>['expected'=>100,'covered'=>['total'=>100,'unlocked'=>100]],'complete'=>true,
    'transactions'=>[['amount'=>100,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>$hash]]];
$transfer=['address'=>$addr,'amount'=>100,'amounts'=>[100],'confirmations'=>10,'locked'=>false,
    'double_spend_seen'=>false,'txid'=>$hash,'type'=>'in','height'=>101,'unlock_time'=>0,
    'subaddr_index'=>['major'=>0,'minor'=>1]];
$wallet=['transfers'=>[$transfer]];
if (!WalletReceiptPolicy::matches($local,$provider,$wallet,110)) { throw new RuntimeException('Matching wallet evidence rejected'); }
foreach (['address'=>'other','amount'=>101,'amounts'=>[50,50],'confirmations'=>9,'locked'=>true,'double_spend_seen'=>true,
    'txid'=>str_repeat('b',64),'type'=>'pool','height'=>100,'unlock_time'=>999999999,'subaddr_index'=>['major'=>0,'minor'=>2]] as $key=>$value) {
    $changed=['transfers'=>[array_replace($transfer,[$key=>$value])]];
    if (WalletReceiptPolicy::matches($local,$provider,$changed,110)) { throw new RuntimeException('Invalid wallet evidence accepted: '.$key); }
}
if (WalletReceiptPolicy::matches($local,$provider,$wallet,109) ||
    WalletReceiptPolicy::matches($local,$provider,['transfers'=>[$transfer,$transfer]],110) ||
    WalletReceiptPolicy::matches($local,$provider,['transfer'=>$transfer],110)) {
    throw new RuntimeException('Insufficient height or ambiguous transfer accepted');
}
$bad=$provider; $bad['amount']['covered']['total']=101;
if (WalletReceiptPolicy::matches($local,$bad,$wallet,110)) { throw new RuntimeException('Provider disagreement accepted'); }
echo "MoneroPay independent wallet receipt policy passed\n";
