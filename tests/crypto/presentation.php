<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPresentation;

require __DIR__.'/../../extensions/Gateways/PaywarrCrypto/CheckoutPresentation.php';

$attempt=['state'=>'pending','price'=>'99.00','currency'=>'DKK','order_id'=>'pw-test','provider_id'=>'secret-provider-id','observation_json'=>'private-evidence'];
$url='https://checkout.example/i/bc-1';
cryptoCheck(CheckoutPresentation::forCustomer($attempt,$url)===['state'=>'pending','price'=>'99.00','currency'=>'DKK','order'=>'pw-test','continue_url'=>$url],'pending customer projection');
foreach (['new'=>'review','creating'=>'review','review'=>'review','evidence_ready'=>'review','review_ready'=>'review','credited'=>'recorded','crediting'=>'review','unknown'=>'review'] as $state=>$expected) {
    $result=CheckoutPresentation::forCustomer(array_replace($attempt,['state'=>$state]),$url);
    cryptoCheck($result['state']===$expected&&$result['continue_url']===null,'no payment continuation for '.$state);
}
cryptoCheck(CheckoutPresentation::forCustomer($attempt,null)['continue_url']===null,'unavailable checkout remains unavailable');
echo "Crypto checkout customer projection passed\n";
