<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Models\Invoice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;

#[ExtensionMeta(name:'BTCPay Server (retired)', description:'Retired gateway, retained only for reconciliation of historical payments.',version:'0.1.0',author:'Paywarr',url:'https://github.com/paywarr/Paywarr')]
final class PaywarrBTCPay extends Gateway
{
    public function getConfig($values=[])
    {
        return [
            ['name'=>'checkout_mode','label'=>'Live checkout','type'=>'select','required'=>true,'default'=>'disabled',
                'options'=>['disabled'=>'Disabled','manual_review'=>'Live — manual approval (experimental)']],
            ['name'=>'live_url','label'=>'Live BTCPay server URL','type'=>'text','required'=>false],
            ['name'=>'live_store','label'=>'Live store ID','type'=>'text','required'=>false],
            ['name'=>'test_url','label'=>'Test BTCPay server URL','type'=>'text','required'=>false,'description'=>'Example: https://testnet.demo.btcpayserver.org'],
            ['name'=>'test_store','label'=>'Test store ID','type'=>'text','required'=>false],
        ];
    }
    public function supportsBillingAgreements(): bool { return false; }
    public function canUseGateway($total,$currency,$type,$items=[]): bool
    {
        return false;
    }
    public function testConfig()
    {
        try { return Runtime::client(Runtime::record(),'live')->check(); } catch (\Throwable) { return false; }
    }
    public function pay(Invoice $invoice,$total)
    {
        throw ValidationException::withMessages(['selectedMethod'=>__('BTCPay is retired. New crypto checkout is unavailable through this gateway.')]);
    }
    public function boot()
    {
        View::addNamespace('paywarr-btcpay',__DIR__.'/resources/views');
        require __DIR__.'/routes.php';
        Event::listen('navigation.dashboard',static fn()=>[
            'name'=>__('Legacy BTCPay payments'),'route'=>'extensions.paywarr-btcpay.admin',
            'icon'=>'ri-bit-coin','priority'=>30,'paywarr_section'=>'admin','condition'=>Pages::canView(Auth::user()),
        ]);
        if (!app()->runningInConsole()) { return; }
        Artisan::command('paywarr:btcpay-sweep',function(){ Runtime::sweep(); });
        $register=static function(Schedule $schedule){
            $schedule->command('paywarr:btcpay-sweep')->everyFiveMinutes()->name('paywarr-btcpay-sweep')->withoutOverlapping(15);
        };
        app()->afterResolving(Schedule::class,$register);
        if (app()->resolved(Schedule::class)) { $register(app()->make(Schedule::class)); }
    }
}
