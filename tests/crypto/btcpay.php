<?php
declare(strict_types=1);
use Paymenter\Extensions\Gateways\PaywarrBTCPay\InvoicePolicy;
use Paymenter\Extensions\Gateways\PaywarrBTCPay\GreenfieldClient;
require __DIR__.'/../../extensions/Gateways/PaywarrBTCPay/InvoicePolicy.php';
require __DIR__.'/../../extensions/Gateways/PaywarrBTCPay/GreenfieldClient.php';
$attempt=['order_id'=>'pwbtc-abc','provider_id'=>'abc','store_id'=>'store1','price'=>'99.00','currency'=>'DKK','environment'=>'live'];
$remote=['id'=>'abc','storeId'=>'store1','amount'=>'99.00','paidAmount'=>'99.00','currency'=>'DKK','status'=>'Settled','additionalStatus'=>'None','metadata'=>['orderId'=>'pwbtc-abc']];
$method=['paymentMethodId'=>'BTC-CHAIN','currency'=>'BTC','destination'=>'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4','amount'=>'0.001','due'=>'0','totalPaid'=>'0.001','payments'=>[['id'=>'tx:0','value'=>'0.001','status'=>'Settled','destination'=>'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4']]];
cryptoCheck(InvoicePolicy::assess($attempt,$remote,[$method])['state']==='review_ready','settled exact live payment requires operator');
foreach (['Marked','Invalid','PaidPartial'] as $status) {
 cryptoCheck(InvoicePolicy::assess($attempt,array_replace($remote,['additionalStatus'=>$status]),[$method])['state']==='review','exception rejected');
}
cryptoCheck(InvoicePolicy::assess($attempt,array_replace($remote,['status'=>'Processing']),[])['state']==='pending','await confirmations');
cryptoCheck(InvoicePolicy::assess($attempt,array_replace($remote,['storeId'=>'other']),[$method])['state']==='review','wrong store rejected');
cryptoCheck(InvoicePolicy::assess($attempt,array_replace($remote,['paidAmount'=>'98.99']),[$method])['state']==='review','underpayment rejected');
cryptoCheck(InvoicePolicy::assess(array_replace($attempt,['environment'=>'test']),$remote,[$method])['state']==='review','mainnet address rejected in test');
cryptoCheck(InvoicePolicy::assess($attempt,$remote,[array_replace($method,['due'=>'0.0001'])])['state']==='review','remaining balance rejected');
$c=new GreenfieldClient('https://btc.example','store1','secret',static function($verb,$url,$headers,$body)use($remote){
 cryptoCheck($headers['Authorization']==='token secret','Greenfield auth');
 cryptoCheck($url==='https://btc.example/api/v1/stores/store1/invoices','create URL');
 cryptoCheck($body['metadata']['orderId']==='pwbtc-abc'&&$body['amount']==='99.00'&&$body['checkout']['paymentMethods']===['BTC-CHAIN'],'create quote');
 return array_replace($remote,['status'=>'New','checkoutLink'=>'https://btc.example/i/abc']);
});
cryptoCheck($c->create($attempt)['checkoutLink']==='https://btc.example/i/abc','create native checkout');
cryptoReject(fn()=> $c->checkout('https://evil.example/i/abc'),'reject foreign checkout URL');

$judge=static fn(array $r,array $m=[],array $a=[])=>InvoicePolicy::assess(array_replace($attempt,$a),array_replace($remote,$r),[array_replace($method,$m)]);
$pay=static fn(string $id,string $value,string $status='Settled',?string $to=null)=>['id'=>str_repeat($id,64).'-0','value'=>$value,'status'=>$status,'destination'=>$to??$method['destination']];
$exact=$judge([]);
cryptoCheck(InvoicePolicy::automatic($exact),'exact payment recorded by itself');
$late=$judge(['additionalStatus'=>'PaidLate']);
cryptoCheck($late['state']==='review_ready'&&$late['reason']==='paid_late'&&!InvoicePolicy::automatic($late),'late payment needs a person');
$late=$judge(['status'=>'Expired','additionalStatus'=>'PaidLate']);
cryptoCheck($late['reason']==='paid_late'&&!InvoicePolicy::automatic($late),'late payment on an expired invoice needs a person');
$over=$judge(['additionalStatus'=>'PaidOver','paidAmount'=>'148.50'],['due'=>'-0.0005','totalPaid'=>'0.0015','payments'=>[$pay('a','0.0015')]]);
cryptoCheck(InvoicePolicy::automatic($over)&&$over['reason']==='overpaid'&&$over['excess']==='0.0005','overpayment recorded with the excess');
$part=$judge(['status'=>'New','additionalStatus'=>'PaidPartial'],['due'=>'0.0006','payments'=>[$pay('a','0.0004')]]);
cryptoCheck($part['state']==='pending'&&$part['reason']==='partial'&&$part['due']==='0.0006'&&$part['paid']==='0.0004','part payment shows the rest');
cryptoCheck($judge(['status'=>'Expired','additionalStatus'=>'PaidPartial'],['due'=>'0.0006','payments'=>[$pay('a','0.0004')]])['reason']==='partial_expired','expired part payment reviewed');
cryptoCheck($judge(['status'=>'Expired'],['due'=>'0.001','payments'=>[]])['state']==='expired','unpaid invoice expires');
$two=$judge([],['payments'=>[$pay('a','0.0004'),$pay('b','0.0006')]]);
cryptoCheck(InvoicePolicy::automatic($two)&&count(InvoicePolicy::references($two))===2,'two payments in full, both claimed');
cryptoCheck($judge([],['payments'=>[$pay('a','0.0004'),$pay('b','0.0005')]])['state']==='review','payments short of the quote rejected');
cryptoCheck($judge([],['payments'=>[$pay('a','0.0005'),$pay('a','0.0005')]])['state']==='review','one payment counted twice rejected');
cryptoCheck($judge([],['payments'=>[$pay('a','0.001','Processing')]])['state']==='review','unconfirmed payment rejected');
cryptoCheck($judge([],['payments'=>[$pay('a','0.001','Invalid')]])['state']==='review','replaced transaction rejected');
cryptoCheck($judge(['status'=>'Processing'],['payments'=>[$pay('a','0.001','Processing')]])['reason']==='confirming','seen on the network');
$pin=json_encode(['address'=>$method['destination'],'amount'=>'0.001']);
cryptoCheck($judge([],['amount'=>'0.0005','payments'=>[$pay('a','0.0005')]],['pin_json'=>$pin])['state']!=='review_ready','lowered quote rejected');
$other='bc1qrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrrkz0a07';
cryptoCheck($judge([],['destination'=>$other,'payments'=>[$pay('a','0.001','Settled',$other)]],['pin_json'=>$pin])['state']==='review','payment to another address rejected');
cryptoCheck($judge(['status'=>'New','additionalStatus'=>'PaidPartial'],['destination'=>$other,'due'=>'0.0006','payments'=>[$pay('a','0.0004')]],['pin_json'=>$pin])['address']===$other,'new address for the rest');
// Lightning beside on-chain: prefixes separate the networks, and sums are exact to the millisatoshi.
$bolt=static fn(string $p)=>$p.'1m1'.str_repeat('q',60);
$ln=['paymentMethodId'=>'BTC-LN','currency'=>'BTC','destination'=>$bolt('lnbc'),'amount'=>'0.00099999999','due'=>'0','payments'=>[$pay('c','0.00099999999')]];
$both=static fn(array $l=[],array $c=[])=>InvoicePolicy::assess($attempt,$remote,[array_replace($method,['due'=>'0.00000001','payments'=>[]],$c),array_replace($ln,$l)]);
cryptoCheck(InvoicePolicy::automatic($both()),'Lightning payment recorded');
cryptoCheck($both(['destination'=>$bolt('lntb')])['state']==='review','testnet Lightning rejected on mainnet');
cryptoCheck(InvoicePolicy::bolt11($bolt('lntb'),'test')&&!InvoicePolicy::bolt11($bolt('lnbc'),'test')&&!InvoicePolicy::bolt11($bolt('lnbcrt'),'live'),'Lightning networks apart');
cryptoCheck(InvoicePolicy::compare('100','99.99')===1&&InvoicePolicy::compare('9.5','10')===-1&&InvoicePolicy::compare('1.10','1.1')===0,'decimal comparison');
cryptoReject(fn()=>InvoicePolicy::references(['payments'=>['tx:0']]),'not a transaction');
$body='{"invoiceId":"abc"}'; $sig='sha256='.hash_hmac('sha256',$body,'secret');
cryptoCheck(GreenfieldClient::signed($body,$sig,'secret'),'webhook signature');
foreach ([[$body.' ',$sig,'secret'],[$body,$sig,'other'],[$body,null,'secret'],[$body,'sha256='.hash_hmac('sha256',$body,''),'']] as [$b,$g,$k]) {
 cryptoCheck(!GreenfieldClient::signed($b,$g,$k),'forged webhook rejected');
}

// A transaction outpoint may be represented with either separator or hex case.
// It is one payment, even if a malformed provider response repeats its value.
$alias=$pay('a','0.0005'); $alias['id']=strtoupper(str_repeat('a',64)).':00';
cryptoCheck($judge([],['payments'=>[$pay('a','0.0005'),$alias]])['state']==='review','equivalent outpoint must not be counted twice');
$anotherOutput=$pay('a','0.0005'); $anotherOutput['id']=str_repeat('a',64).'-1';
$validOutputs=$judge([],['payments'=>[$pay('a','0.0005'),$anotherOutput]]);
cryptoCheck(InvoicePolicy::automatic($validOutputs)&&count(InvoicePolicy::references($validOutputs))===1,'distinct outputs of one transaction counted but claimed once');
// A checkout created without Lightning must not acquire an unexpected Lightning method later.
$noLightning=json_encode(['address'=>$method['destination'],'amount'=>'0.001','lightning_allowed'=>false]);
cryptoCheck(InvoicePolicy::assess(array_replace($attempt,['pin_json'=>$noLightning]),$remote,[$method,$ln])['state']==='review','unexpected Lightning on on-chain-only checkout rejected');
$yesLightning=json_encode(['address'=>$method['destination'],'amount'=>'0.001','lightning_allowed'=>true]);
cryptoCheck(InvoicePolicy::automatic(InvoicePolicy::assess(array_replace($attempt,['pin_json'=>$yesLightning]),$remote,[array_replace($method,['due'=>'0.00000001','payments'=>[]]),$ln])),'explicit Lightning checkout still accepted');

// A Lightning alternative is only displayed for an unpaid, matching provider quote.
$unpaidRemote=array_replace($remote,['status'=>'New','paidAmount'=>'0','expirationTime'=>1800000000]);
$unpaidChain=array_replace($method,['due'=>'0.001','payments'=>[]]);
$unpaidLn=array_replace($ln,['due'=>$ln['amount'],'payments'=>[]]);
$shown=InvoicePolicy::assess($attempt,$unpaidRemote,[$unpaidChain,$unpaidLn]);
cryptoCheck($shown['lightning']===$unpaidLn['destination']&&$shown['lightning_amount']===$unpaidLn['amount']&&$shown['lightning_expires_at']===1800000000,'matching unpaid Lightning quote missing amount or provider expiry');
foreach ([null,0,'1800000000'] as $badExpiry) {
    $missing=InvoicePolicy::assess($attempt,array_replace($unpaidRemote,['expirationTime'=>$badExpiry]),[$unpaidChain,$unpaidLn]);
    cryptoCheck($missing['lightning']===null&&$missing['due']==='0.001'&&$missing['state']==='pending','invalid Lightning envelope did not preserve on-chain quote');
}
$mismatch=InvoicePolicy::assess($attempt,$unpaidRemote,[$unpaidChain,array_replace($unpaidLn,['due'=>'0.0005'])]);
cryptoCheck(($mismatch['lightning']??null)===null,'mismatched Lightning quote displayed');
$partLn=InvoicePolicy::assess($attempt,array_replace($unpaidRemote,['additionalStatus'=>'PaidPartial']),
    [array_replace($unpaidChain,['due'=>'0.0006','payments'=>[$pay('a','0.0004')]]),$unpaidLn]);
cryptoCheck(($partLn['lightning']??null)===null,'Lightning displayed after an on-chain receipt');
foreach ([302=>'redirect',401=>'unauthorized',403=>'forbidden',404=>'not_found',429=>'rate_limited',503=>'provider_unavailable',1001=>'transport',1002=>'invalid_response'] as $code=>$category) {
    cryptoCheck(GreenfieldClient::diagnostic(new RuntimeException('private payload',$code))===$category,'wrong safe diagnostic category');
}

// A private test chain counts as test and never as mainnet.
foreach (['bcrt1qw508d6qejxtdg4y5r3zarvary0c5xw7kygt080'=>'test'] as $a=>$e) {
 cryptoCheck(InvoicePolicy::address($a,'test')&&!InvoicePolicy::address($a,'live'),'regtest address on the wrong network');
}
cryptoCheck(!InvoicePolicy::address($method['destination'],'test')&&InvoicePolicy::bolt11($bolt('lnbcrt'),'test'),'mainnet address accepted as a test');
// Settlement with an invoice behind it is recorded; a plain test is not.
$t=['paymentMethodId'=>'BTC-CHAIN','currency'=>'BTC','destination'=>'bcrt1qw508d6qejxtdg4y5r3zarvary0c5xw7kygt080','amount'=>'0.001','due'=>'0','payments'=>[$pay('a','0.001','Settled','bcrt1qw508d6qejxtdg4y5r3zarvary0c5xw7kygt080')]];
cryptoCheck(InvoicePolicy::assess(array_replace($attempt,['environment'=>'test']),$remote,[$t])['state']==='test_paid','plain test must not be recordable');
cryptoCheck(InvoicePolicy::assess(array_replace($attempt,['environment'=>'test','invoice_id'=>7]),$remote,[$t])['state']==='review_ready','sandbox payment must be recordable');
// The shop chooses how many confirmations, and BTCPay has to agree.
foreach ([1=>'MediumSpeed',2=>'LowMediumSpeed',6=>'LowSpeed'] as $n=>$policy) {
 $said=null; $answer=$policy;
 $c=new GreenfieldClient('https://btc.example','store1','secret',static function($verb,$url,$headers,$body)use($remote,&$said,&$answer){
  $said=$body['checkout']['speedPolicy']; return array_replace($remote,['status'=>'New','checkoutLink'=>'https://btc.example/i/abc','checkout'=>['speedPolicy'=>$answer]]); });
 $c->create($attempt,null,false,$n); cryptoCheck($said===$policy,'confirmations not sent');
 $answer='HighSpeed'; cryptoReject(fn()=>$c->create($attempt,null,false,$n),'weaker confirmation policy accepted');
}
echo "BTCPay policy cases passed\n";
