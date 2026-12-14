<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\FiatQuote;
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/FiatQuote.php';

$now=1800000000;
$feed=['monero'=>['dkk'=>2500.25,'eur'=>335,'usd'=>375,'last_updated_at'=>$now-30]];
$quote=FiatQuote::fromFeed('DKK','100.00',$feed,$now);
if ($quote['atomic_amount']!==39996000400 || $quote['fiat_price']!=='100.00' ||
    $quote['currency']!=='DKK' || $quote['rate']!=='2500.25' || $quote['rate_at']!==$now-30 ||
    $quote['expires_at']!==$now+3600) { throw new RuntimeException('Wrong immutable quote'); }
if (FiatQuote::fromFeed('EUR','1.00',$feed,$now)['atomic_amount']!==2985074627) { throw new RuntimeException('Round up to atomic unit'); }
$rejectQuote=static function(callable $fn):void {
    try { $fn(); } catch (Throwable) { return; }
    throw new RuntimeException('Unsafe quote accepted');
};
foreach (['BTC','xmr','JPY'] as $currency) { $rejectQuote(fn()=>FiatQuote::fromFeed($currency,'100.00',$feed,$now)); }
foreach (['0','-1','1e2','1.234','100000000.00'] as $price) { $rejectQuote(fn()=>FiatQuote::fromFeed('DKK',$price,$feed,$now)); }
foreach ([0,$now-301,$now+16,'1800000000'] as $timestamp) {
    $bad=$feed; $bad['monero']['last_updated_at']=$timestamp;
    $rejectQuote(fn()=>FiatQuote::fromFeed('DKK','100.00',$bad,$now));
}
foreach ([0,-5,INF,NAN,'2500.25',null,0.001] as $rate) {
    $bad=$feed; $bad['monero']['dkk']=$rate;
    $rejectQuote(fn()=>FiatQuote::fromFeed('DKK','100.00',$bad,$now));
}
$rejectQuote(fn()=>FiatQuote::fromFeed('DKK','99999999.99',$feed,$now));
echo "MoneroPay immutable fiat quote passed\n";
