<?php
declare(strict_types=1);
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigPolicy;
require_once __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/ConfigPolicy.php';

$cfgCheck=static function(bool $ok):void { if (!$ok) throw new RuntimeException('Monero configuration policy failed'); };
$cfgCheck(ConfigPolicy::endpoint('https://stage.example/','stagenet')==='https://stage.example');
$cfgCheck(ConfigPolicy::endpoint('http://moneropay-stagenet:5000','stagenet')==='http://moneropay-stagenet:5000');
foreach ([
    ['http://moneropay-stagenet:5000','mainnet'],
    ['http://moneropay-stagenet.evil.example:5000','stagenet'],
    ['http://localhost:5000','stagenet'],
    ['http://169.254.169.254','stagenet'],
    ['https://user:pass@stage.example','stagenet'],
    ['https://stage.example?secret=1','stagenet'],
] as [$url,$network]) {
    $rejected=false;
    try { ConfigPolicy::endpoint($url,$network); } catch (RuntimeException) { $rejected=true; }
    $cfgCheck($rejected);
}
foreach (['http://stage-daemon.example:38089','http://192.168.1.20:38081'] as $url) { $cfgCheck(ConfigPolicy::daemonEndpoint($url,'stagenet')===$url); }
foreach (['http://localhost:38081','http://a.localhost:38081','http://127.0.0.1:38081','http://127.1:38081','http://2130706433:38081','http://0x7f000001:38081','http://127.0.0.1.:38081','http://0.0.0.0:38081','http://169.254.169.254:80'] as $url) {
    $rejected=false;
    try { ConfigPolicy::daemonEndpoint($url,'stagenet'); } catch (RuntimeException) { $rejected=true; }
    $cfgCheck($rejected);
}
$cfgCheck(ConfigPolicy::merge(['URL'=>'https://stage.example','PASSWORD'=>'old'],['URL'=>'https://new.example','PASSWORD'=>''])===
    ['URL'=>'https://new.example','PASSWORD'=>'old']);
echo "MoneroPay configuration policy passed\n";
