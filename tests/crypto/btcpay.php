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
foreach (['Marked','PaidOver','PaidLate','PaidPartial'] as $status) {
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
echo "BTCPay policy cases passed\n";
