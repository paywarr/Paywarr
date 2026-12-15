<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\LivePolicy;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\MoneroPayClient;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\PaymentUri;
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/LivePolicy.php';

$assertLive=static function(bool $ok,string $label):void { if (!$ok) throw new RuntimeException($label); };
$assertLive(!LivePolicy::enabled([],false),'default live enabled');
$assertLive(!LivePolicy::enabled(['checkout_mode'=>'verified_auto'],false),'deployment gate ignored');
$assertLive(!LivePolicy::enabled(['checkout_mode'=>'disabled'],true),'admin gate ignored');
$assertLive(LivePolicy::enabled(['checkout_mode'=>'verified_auto'],true),'both gates not accepted');
$address='8'.str_repeat('A',94);
$order='pw-xmr-live-'.str_repeat('a',32);
$client=new MoneroPayClient('https://live.example',static fn($method,$path,$data)=>[
    'address'=>$address,'amount'=>100,'description'=>$order,'created_at'=>'2026-12-15T00:00:00Z',
],'mainnet');
$assertLive($client->create(100,$order)['address']===$address,'mainnet create rejected');
$assertLive(!$client->address('7'.substr($address,1)),'Stagenet address accepted in live');
$assertLive(PaymentUri::live($address,100)==='monero:'.$address.'?tx_amount=0.0000000001','live URI incorrect');
try { $client->create(100,'pw-xmr-stage-'.str_repeat('a',32)); throw new LogicException('Stage reference accepted'); }
catch (RuntimeException $e) { if ($e instanceof LogicException) throw $e; }
echo "MoneroPay live activation gates and network contract passed\n";
