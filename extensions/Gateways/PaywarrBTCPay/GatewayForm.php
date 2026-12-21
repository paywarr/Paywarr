<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Helpers\ExtensionHelper;
use Filament\Schemas\Components\Section;

/** Presentation only: keep Paymenter's native config conversion and settings writer. */
final class GatewayForm
{
    public static function components(array $settings=[]): array
    {
        $groups=['checkout'=>[], 'live'=>[], 'test'=>[]];
        foreach (ExtensionHelper::getConfigAsInputs('gateway','PaywarrBTCPay',$settings) as $component) {
            $name=method_exists($component,'getName')?(string)$component->getName():'';
            $group=match (true) {
                str_starts_with($name,'settings.live_')=>'live',
                str_starts_with($name,'settings.test_')=>'test',
                default=>'checkout',
            };
            $groups[$group][]=$component;
        }
        $labels=['checkout'=>__('Checkout mode'), 'live'=>__('Mainnet — real BTC'), 'test'=>__('Testnet — test BTC')];
        $sections=[];
        foreach ($groups as $group=>$inputs) {
            if ($inputs===[]) { continue; }
            $sections[]=Section::make($labels[$group])->schema($inputs)->columns(2)->columnSpanFull();
        }
        return $sections;
    }
}
