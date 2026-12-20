<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrBTCPay\RefundPolicy;

require __DIR__.'/../../extensions/Gateways/PaywarrBTCPay/RefundPolicy.php';

// Native Paymenter amount and reserved-but-unfinished claims must not be double spent.
cryptoCheck(RefundPolicy::reserve('DKK','99.00','15.00','20.00','64.00')===['currency'=>'DKK','price'=>'64.00'],'exact refundable balance');
foreach ([['99.00','15.00','20.00','64.01'], ['99.00','100.00','0','1'], ['99.00','0','100','1'], ['99.00','0','0','0'], ['99.00','0','0','0.001'], ['99.00','-1','0','1']] as $amounts) {
    cryptoReject(fn()=>RefundPolicy::reserve('DKK',...$amounts),'invalid or excessive refund blocked');
}
cryptoReject(fn()=>RefundPolicy::reserve('BTC','99','0','0','1'),'unsupported invoice currency');

// Provider-side claim creation is not a payout or a native refund.
$claim=['id'=>'claim1','currency'=>'BTC','amount'=>'0.001','autoApproveClaims'=>false,'archived'=>false];
$payout=['id'=>'payout1','pullPaymentId'=>'claim1','originalCurrency'=>'BTC','originalAmount'=>'0.001','payoutCurrency'=>'BTC',
    'payoutAmount'=>'0.001','payoutMethodId'=>'BTC-CHAIN','state'=>'Completed','paymentProof'=>['id'=>str_repeat('a',64)]];
$inspect=static fn(array $payouts,array $changes=[])=>RefundPolicy::assessClaim('claim1','0.001','BTC-CHAIN',array_replace($claim,$changes),$payouts);
cryptoCheck($inspect([])==='awaiting_claim','creating a claim does not complete a refund');
foreach (['AwaitingApproval','AwaitingPayment','InProgress'] as $state) {
    cryptoCheck($inspect([array_replace($payout,['state'=>$state,'payoutAmount'=>null,'paymentProof'=>null])])==='pending','unfinished payout never completes a refund');
}
cryptoCheck($inspect([$payout])==='completed_evidence','exact completed payout supplies provider evidence');
cryptoCheck($inspect([$payout],['autoApproveClaims'=>true])==='review','automatic approval forbidden in manual foundation');
foreach ([['pullPaymentId'=>'other'],['originalCurrency'=>'USD'],['originalAmount'=>'0.002'],['payoutAmount'=>'0.0009'],['payoutMethodId'=>'BTC-LN'],['paymentProof'=>null],['state'=>'Unknown']] as $changes) {
    cryptoCheck($inspect([array_replace($payout,$changes)])==='review','inconsistent payout evidence reviewed');
}
cryptoCheck($inspect([$payout,$payout])==='review','same payout id counted twice');
$partial=array_replace($payout,['originalAmount'=>'0.0004','payoutAmount'=>'0.0004']);
$rest=array_replace($payout,['id'=>'payout2','originalAmount'=>'0.0006','payoutAmount'=>'0.0006']);
cryptoCheck($inspect([$partial])==='pending','partially completed refund not complete');
cryptoCheck($inspect([$partial,$rest])==='completed_evidence','separate completed payouts can fulfill the claim');
cryptoCheck($inspect([array_replace($payout,['state'=>'Cancelled'])])==='awaiting_claim','cancelled payout not counted');
cryptoCheck($inspect([],['archived'=>true])==='review','archived incomplete claim reviewed');
cryptoCheck($inspect([$payout],['amount'=>'0.002'])==='review','provider claim amount changed');
cryptoCheck(RefundPolicy::assessClaim('claim1','0.00100000001','BTC-CHAIN',array_replace($claim,['amount'=>'0.00100000001']),[])==='review','fractional satoshi not allowed on-chain');
$lnClaim=array_replace($claim,['amount'=>'0.00100000001']);
$lnPayout=array_replace($payout,['originalAmount'=>'0.00100000001','payoutAmount'=>'0.00100000001','payoutMethodId'=>'BTC-LN']);
cryptoCheck(RefundPolicy::assessClaim('claim1','0.00100000001','BTC-LN',$lnClaim,[$lnPayout])==='completed_evidence','Lightning millisatoshi amount exact');


// The documented Greenfield quote endpoint is read-only, scoped to the stored invoice and chosen method.
$refundAttempt=['order_id'=>'pwbtc-refund','provider_id'=>'invoice1','store_id'=>'store1','price'=>'99.00','currency'=>'DKK','environment'=>'live'];
$refundInvoice=['id'=>'invoice1','storeId'=>'store1','amount'=>'99.00','currency'=>'DKK','metadata'=>['orderId'=>'pwbtc-refund'],'status'=>'Settled','additionalStatus'=>'None'];
$refundQuote=['paymentAmountThen'=>'0.001','paymentAmountNow'=>'0.0009','invoiceAmount'=>'99.00','paymentCurrency'=>'BTC','invoiceCurrency'=>'DKK','overpaidPaymentAmount'=>null];
$refundCalls=[];
$refundClient=new \Paymenter\Extensions\Gateways\PaywarrBTCPay\GreenfieldClient('https://btc.example','store1','refund-read-key',static function($verb,$url,$headers,$body)use(&$refundCalls,$refundInvoice,$refundQuote){
    $refundCalls[]=[$verb,$url];
    cryptoCheck($verb==='GET'&&$headers['Authorization']==='token refund-read-key','refund quote must use read-only request');
    return str_contains($url,'/refund/')?$refundQuote:$refundInvoice;
});
cryptoCheck($refundClient->refundQuote($refundAttempt,'BTC-CHAIN')===$refundQuote,'bound refund quote returns provider amounts');
cryptoCheck($refundCalls===[['GET','https://btc.example/api/v1/invoices/invoice1'],['GET','https://btc.example/api/v1/invoices/invoice1/refund/BTC-CHAIN']],'refund lookup uses bound provider invoice');
cryptoReject(fn()=>$refundClient->refundQuote($refundAttempt,'../../invalid'),'reject arbitrary payout path');
cryptoReject(fn()=>$refundClient->refundQuote(array_replace($refundAttempt,['store_id'=>'other']),'BTC-CHAIN'),'reject mismatched store before refund lookup');
$wrongQuote=new \Paymenter\Extensions\Gateways\PaywarrBTCPay\GreenfieldClient('https://btc.example','store1','refund-read-key',static fn($verb,$url)=>str_contains($url,'/refund/')?array_replace($refundQuote,['invoiceAmount'=>'100']):$refundInvoice);
cryptoReject(fn()=>$wrongQuote->refundQuote($refundAttempt,'BTC-CHAIN'),'reject changed fiat amount in provider refund quote');


// Owner policy: same cumulative share of original BTC (excluding overpayment), never today's rate.
// Rounding the cumulative target down prevents over-refunding and the last part receives the remainder.
cryptoCheck(RefundPolicy::proportional('100.00','0','25.00','0.0012','0.0002','BTC-CHAIN')==='0.00025','partial refund excludes excess and uses original BTC');
cryptoCheck(RefundPolicy::proportional('3.00','0','1.00','0.00000005','0','BTC-CHAIN')==='0.00000001','first partial is rounded down');
cryptoCheck(RefundPolicy::proportional('3.00','1.00','1.00','0.00000005','0','BTC-CHAIN')==='0.00000002','second partial carries rounding remainder');
cryptoCheck(RefundPolicy::proportional('3.00','2.00','1.00','0.00000005','0','BTC-CHAIN')==='0.00000002','final partial returns remaining original BTC');
cryptoCheck(RefundPolicy::proportional('99.00','0','99.00','0.00100000001','0','BTC-LN')==='0.00100000001','Lightning full refund retains millisatoshis');
cryptoCheck(RefundPolicy::proportional('99999999.99','0','99999999.98','21000000','0','BTC-CHAIN')==='20999999.99789999','large proportional amount remains exact without float overflow');
cryptoReject(fn()=>RefundPolicy::proportional('99','99','1','0.001','0','BTC-CHAIN'),'cumulative fiat refund cannot exceed original');
cryptoReject(fn()=>RefundPolicy::proportional('99','0','1','0.00000001','0','BTC-CHAIN'),'sub-satoshi refund requires review');
cryptoReject(fn()=>RefundPolicy::proportional('99','0','99','0.001','0.001','BTC-CHAIN'),'excess cannot consume invoice principal');

echo "BTCPay refund policy cases passed\n";
