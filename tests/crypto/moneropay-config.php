<?php
declare(strict_types=1);
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPolicy;
require_once __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/ConfigPolicy.php';

$cfgCheck=static function(bool $ok):void { if (!$ok) throw new RuntimeException('Monero configuration policy failed'); };
$cfgCheck(ConfigPolicy::endpoint('https://stage.example/','stagenet',[])==='https://stage.example');
$cfgCheck(ConfigPolicy::endpoint('http://moneropay-stagenet:5000','stagenet',['moneropay-stagenet'])==='http://moneropay-stagenet:5000');
foreach ([
    ['http://moneropay-stagenet:5000','mainnet',['moneropay-stagenet']],
    ['http://moneropay-stagenet:5000','stagenet',[]],
    ['http://moneropay-stagenet.evil.example:5000','stagenet',['moneropay-stagenet']],
    ['http://169.254.169.254','stagenet',['169.254.169.254']],
    ['https://user:pass@stage.example','stagenet',[]],
    ['https://stage.example?secret=1','stagenet',[]],
] as [$url,$network,$hosts]) {
    $rejected=false;
    try { ConfigPolicy::endpoint($url,$network,$hosts); } catch (RuntimeException) { $rejected=true; }
    $cfgCheck($rejected);
}
$cfgCheck(ConfigPolicy::merge(['URL'=>'https://stage.example','PASSWORD'=>'old'],['URL'=>'https://new.example','PASSWORD'=>''])===
    ['URL'=>'https://new.example','PASSWORD'=>'old']);
echo "MoneroPay configuration policy passed\n";
