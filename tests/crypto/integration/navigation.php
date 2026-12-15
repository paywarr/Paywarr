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
echo "CRYPTO-NAVIGATION-INTEGRATION-OK\n";
