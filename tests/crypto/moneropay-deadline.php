<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\DeadlinePolicy;
require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/DeadlinePolicy.php';

$hash=str_repeat('a',64);
$other=str_repeat('b',64);
$checkDeadline=static function(bool $value,string $label):void { if (!$value) { throw new RuntimeException($label); } };
$checkDeadline(DeadlinePolicy::canFinish(1000,1001,999,$hash,$hash),'timely payment should finish after expiry');
$checkDeadline(!DeadlinePolicy::canFinish(1000,1001,1000,$hash,$hash),'at deadline not timely');
$checkDeadline(!DeadlinePolicy::canFinish(1000,1001,null,null,$hash),'late first observation accepted');
$checkDeadline(!DeadlinePolicy::canFinish(1000,1001,999,$hash,$other),'replacement transaction accepted');
$checkDeadline(!DeadlinePolicy::canFinish(1000,999,999,'bad','bad'),'malformed tx accepted');
$checkDeadline(DeadlinePolicy::canFinish(1000,999,null,null,$hash),'valid first observation before deadline');
echo "MoneroPay confirmation deadline policy passed\n";
