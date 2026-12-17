<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\StageStatus;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\PaymentUri;

require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/AtomicAmount.php';
require_once __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/ConfigPolicy.php';
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/MoneroPayClient.php';
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/StageStatus.php';
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/PaymentUri.php';

$assertStage = static function(bool $ok,string $label): void {
    if (!$ok) { throw new RuntimeException($label); }
};
$rejectStage = static function(callable $fn,string $label): void {
    try { $fn(); } catch (Throwable) { return; }
    throw new RuntimeException($label);
};
$assertStage(AtomicAmount::parse('0.000000000001')===1,'one piconero');
$assertStage(AtomicAmount::parse('0.012345678901')===12345678901,'exact decimal');
$assertStage(AtomicAmount::format(12345678901)==='0.012345678901','round trip');
foreach (['0','-1','1e-3','0.0000000000001','101','1.2 ','01.2'] as $value) {
    $rejectStage(fn()=>AtomicAmount::parse($value),'invalid quote '.$value);
}
$address='77Vx9cs1VPicFndSVgYUvTdLCJEZw9h81hXLMYsjBCXSJfUehLa9TDW3Ffh45SQa7xb6dUs18mpNxfUhQGqfwXPSMrvKhVp';
$assertStage(PaymentUri::stage($address,12345678901)==='monero:'.$address.'?tx_amount=0.012345678901','exact wallet URI');
$rejectStage(fn()=>PaymentUri::stage('8'.substr($address,1),100),'wrong network in QR URI');
$rejectStage(fn()=>PaymentUri::stage($address,0),'zero amount in QR URI');
$order='pw-xmr-stage-'.str_repeat('a',32);
$when='2026-12-15T00:00:00Z';
$receipt=['description'=>$order,'created_at'=>$when,'complete'=>false,'amount'=>['expected'=>100,'covered'=>['total'=>0,'unlocked'=>0]],'transactions'=>[]];
$requests=[];
$client=new MoneroPayClient('https://stage.example/api',static function($method,$path,$data)use(&$requests,$address,$order,$when,$receipt){
    $requests[]=[$method,$path,$data];
    return match ($path) {
        '/health'=>['status'=>200,'services'=>['walletrpc'=>true,'postgresql'=>true]],
        '/receive'=>['address'=>$address,'amount'=>100,'description'=>$order,'created_at'=>$when],
        '/receive/'.$address=>$receipt,
        default=>throw new RuntimeException('Unexpected endpoint'),
    };
});
$assertStage($client->healthy(),'health response');
$bound=$client->create(100,$order);
$assertStage($bound===['address'=>$address,'created_at'=>$when],'bound address');
$assertStage($requests[1]===['POST','/receive',['amount'=>100,'description'=>$order]],'receive only; no identifying metadata');
$assertStage($client->receipt($address,$order,100,$when)===$receipt,'same receipt identity');
$rejectStage(fn()=>$client->receipt($address,$order,101,$when),'changed quote accepted');
$rejectStage(fn()=>$client->receipt('8'.substr($address,1),$order,100,$when),'mainnet address accepted');
$rejectStage(fn()=>new MoneroPayClient('http://stage.example',static fn()=>[]),'plaintext endpoint accepted');
$rejectStage(fn()=>new MoneroPayClient('https://a:b@stage.example',static fn()=>[]),'URL credentials accepted');
$assertStage(StageStatus::classify(100,$receipt)==='pending','awaiting funds');

// Real POST/GET response precision observed with MoneroPay and PostgreSQL.
$actualCreated='2026-12-16T07:58:47.196900067Z';
$actualReceipt=['description'=>$order,'created_at'=>'2026-12-16T07:58:47.1969Z','complete'=>false,
    'amount'=>['expected'=>4000000000,'covered'=>['total'=>0,'unlocked'=>0]],'transactions'=>null];
$actualClient=new MoneroPayClient('https://stage.example/api',static fn()=>$actualReceipt);
$actual=$actualClient->receipt($address,$order,4000000000,$actualCreated);
$assertStage($actual['transactions']===[],'explicit null empty transactions normalized');
$assertStage(StageStatus::classify(4000000000,$actual)==='pending','actual MoneroPay response stays pending');
foreach (['2026-12-16T07:58:47.196901Z','2026-12-16T07:58:48.1969Z',
    '2026-12-16T07:58:47.196900068Z','2026-12-16T07:58:47.1968Z',
    '2026-02-30T07:58:47.1969Z','invalid'] as $different) {
    $changed=new MoneroPayClient('https://stage.example/api',static fn()=>array_replace($actualReceipt,['created_at'=>$different]));
    $rejectStage(fn()=>$changed->receipt($address,$order,4000000000,$actualCreated),'mismatching timestamp accepted: '.$different);
}
$offset=new MoneroPayClient('https://stage.example/api',static fn()=>array_replace($actualReceipt,['created_at'=>'2026-12-16T08:58:47.196900+01:00']));
$assertStage($offset->receipt($address,$order,4000000000,$actualCreated)['transactions']===[],'equivalent timezone accepted');
$rejectStage(fn()=>$actualClient->receipt($address,$order,4000000001,$actualCreated),'amount binding relaxed');
$rejectStage(fn()=>$actualClient->receipt($address,'pw-xmr-stage-'.str_repeat('b',32),4000000000,$actualCreated),'order binding relaxed');
foreach ([
    array_replace($actualReceipt,['complete'=>true]),
    array_replace($actualReceipt,['amount'=>['expected'=>4000000000,'covered'=>['total'=>4000000000,'unlocked'=>0]]]),
    array_diff_key($actualReceipt,['transactions'=>true]),
] as $unsafe) {
    $unsafeClient=new MoneroPayClient('https://stage.example/api',static fn()=>$unsafe);
    $unsafeResult=$unsafeClient->receipt($address,$order,4000000000,$actualCreated);
    $assertStage(StageStatus::classify(4000000000,$unsafeResult)==='review','malformed or inconsistent empty receipt accepted');
}

$tx=['amount'=>100,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>str_repeat('f',64)];
$paid=array_replace($receipt,['complete'=>true,'amount'=>['expected'=>100,'covered'=>['total'=>100,'unlocked'=>100]],'transactions'=>[$tx]]);
$assertStage(StageStatus::classify(100,$paid)==='test_paid','exact test receipt');
$partial=$paid; $partial['amount']['covered']=['total'=>50,'unlocked'=>0]; $partial['complete']=false;
$assertStage(StageStatus::classify(100,$partial)==='review','partial requires review');
$locked=$paid; $locked['amount']['covered']['unlocked']=0; $locked['complete']=false;
$locked['transactions'][0]['locked']=true;
$locked['transactions'][0]['confirmations']=2;
$assertStage(StageStatus::classify(100,$locked)==='confirming','locked payment');
$bad=$locked; $bad['transactions'][0]['double_spend_seen']=true;
$assertStage(StageStatus::classify(100,$bad)==='review','double spend must not be confirming');
$bad=$locked; $bad['transactions'][]=$bad['transactions'][0];
$assertStage(StageStatus::classify(100,$bad)==='review','multiple payments must be reviewed');
$bad=$locked; $bad['transactions'][0]['amount']=99;
$assertStage(StageStatus::classify(100,$bad)==='review','inconsistent transaction amount');
$extra=$paid; $extra['amount']['covered']['total']=101;
$assertStage(StageStatus::classify(100,$extra)==='review','overpayment');
$assertStage(StageStatus::classify(100,$paid,true)==='review','expired quote');
echo "MoneroPay Stagenet client and amount policy passed\n";
