<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Models\Invoice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;

#[ExtensionMeta(name:'MoneroPay (XMR)',description:'Native Monero Stagenet receive testing; live checkout disabled.',version:'0.1.0',author:'Paywarr',url:'https://github.com/paywarr/Paywarr')]
final class PaywarrMoneroPay extends Gateway
{
    public function getConfig($values=[])
    {
        return [['name'=>'checkout_mode','label'=>'Live checkout','type'=>'select','required'=>true,
            'default'=>'disabled','options'=>['disabled'=>'Disabled — Stagenet only']]];
    }
    public function supportsBillingAgreements(): bool { return false; }
    public function canUseGateway($total,$currency,$type,$items=[]): bool { return false; }
    public function testConfig()
    {
        try { return MoneroPayClient::configured()->healthy(); } catch (\Throwable) { return false; }
    }
    public function pay(Invoice $invoice,$total)
    {
        throw ValidationException::withMessages(['selectedMethod'=>__('Live Monero checkout is not available.')]);
    }
    public function boot()
    {
        View::addNamespace('paywarr-moneropay',__DIR__.'/resources/views');
        require __DIR__.'/routes.php';
        Event::listen('navigation.dashboard',static fn()=>[
            'name'=>__('MoneroPay Stagenet'),'route'=>'extensions.paywarr-moneropay.stage',
            'icon'=>'ri-wallet-3-line','priority'=>28,'condition'=>CryptoPages::canConfigure(Auth::user()),
        ]);
        if (!app()->runningInConsole()) { return; }
        Artisan::command('paywarr:monero-stage-sweep',function(){
            try { StageRuntime::sweep(MoneroPayClient::configured()); } catch (\Throwable) {
                $this->warn('MoneroPay Stagenet unavailable or not configured.');
            }
        });
        $register=static function(Schedule $schedule){
            $schedule->command('paywarr:monero-stage-sweep')->everyFiveMinutes()
                ->name('paywarr-monero-stage-sweep')->withoutOverlapping(15);
        };
        app()->afterResolving(Schedule::class,$register);
        if (app()->resolved(Schedule::class)) { $register(app()->make(Schedule::class)); }
    }
}
