<?php
declare(strict_types=1);

use App\Classes\Navigation;
use Illuminate\Support\Facades\Blade;

// Exercise the actual Paymenter navigation resolver and Blade icon package.
// The three gateways register only base icon names in navigation.dashboard.
$current=request()->livewireUrl();
foreach (['PaywarrMoneroPay','PaywarrCrypto','PaywarrBTCPay'] as $gatewayName) {
    $source=file_get_contents(base_path("extensions/Gateways/$gatewayName/$gatewayName.php"));
    preg_match_all("/'icon'\s*=>\s*'([^']+)'/",$source,$matches);
    checkCrypto(count($matches[1])>0,"missing gateway navigation icons: $gatewayName");
    foreach ($matches[1] as $base) {
        $routes=Navigation::markActiveRoute([
            ['url'=>$current,'icon'=>$base],
            ['url'=>$current.'/inactive-crypto-icon-fixture','icon'=>$base],
        ]);
        checkCrypto($routes[0]['icon']===$base.'-fill'&&$routes[1]['icon']===$base.'-line','unexpected Paymenter icon suffix');
        foreach ($routes as $link) {
            $svg=Blade::render('<x-dynamic-component :component="$icon" />',['icon'=>$link['icon']]);
            checkCrypto(str_contains($svg,'<svg'),"navigation icon did not render: ".$link['icon']);
        }
    }
}
$navClass=\Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoNavigation::class;
$dispatcher=\Illuminate\Support\Facades\Event::getFacadeRoot();
$navClass::register();
$listenerCount=count($dispatcher->getListeners('navigation.dashboard'));
$navClass::register();
checkCrypto(count($dispatcher->getListeners('navigation.dashboard'))===$listenerCount,'crypto navigation listener was duplicated');
\Illuminate\Support\Facades\Auth::login($user);
checkCrypto($navClass::item()===[],'customer can see crypto staff links');
\Illuminate\Support\Facades\Auth::login($nativeAdmin);
$item=$navClass::item();
if (\Illuminate\Support\Facades\Route::has('extensions.paywarr-btcpay.admin')) {
    checkCrypto(in_array('extensions.paywarr-btcpay.admin',array_column($item['children'],'route'),true),'Bitcoin staff link missing');
}
if (\Illuminate\Support\Facades\Route::has('extensions.paywarr-moneropay.wallet')&&\Illuminate\Support\Facades\Route::has('extensions.paywarr-moneropay.stage')) {
    checkCrypto(count(array_filter($item['children'],static fn($child)=>$child['route']==='extensions.paywarr-moneropay.wallet'))===2,'Monero wallet links missing');
}
\Illuminate\Support\Facades\Auth::login($user);
echo "CRYPTO-NAVIGATION-INTEGRATION-OK\n";
