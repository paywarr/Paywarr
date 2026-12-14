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

#[ExtensionMeta(name:'BTCPay Server', description:'Self-hosted Bitcoin gateway with external testnet checkout.',version:'0.1.0',author:'Paywarr',url:'https://github.com/paywarr/Paywarr')]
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
        try {
            if ($type!=='invoice'||($this->config['checkout_mode']??null)!=='manual_review'||
                !Schema::hasTable('paywarr_btcpay_attempts')) { return false; }
            CheckoutPolicy::quote((string)$currency,$total);
            $record=Runtime::record();
            Runtime::client($record,'live');
            return (bool)$record->enabled;
        } catch (\Throwable) { return false; }
    }
    public function testConfig()
    {
        try { return Runtime::client(Runtime::record(),'live')->check(); } catch (\Throwable) { return false; }
    }
    public function pay(Invoice $invoice,$total)
    {
        try {
            $fresh=Invoice::query()->findOrFail($invoice->id);
            if (!Auth::check()||(int)$fresh->user_id!==(int)Auth::id()||$fresh->status!==Invoice::STATUS_PENDING) {
                throw new \RuntimeException('Invoice unavailable');
            }
            Runtime::begin(Runtime::record(),'live',CheckoutPolicy::quote($fresh->currency_code,$fresh->remaining),
                (int)$fresh->id,null,route('invoices.show',$fresh).'?checkPayment=true');
            return route('extensions.paywarr-btcpay.checkout',['invoiceId'=>$fresh->id]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['selectedMethod'=>__('BTCPay checkout unavailable or requires review. Contact support before retrying.')]);
        }
    }
    public function boot()
    {
        View::addNamespace('paywarr-btcpay',__DIR__.'/resources/views');
        View::addNamespace('paywarr-crypto-checkout',dirname(__DIR__).'/PaywarrCrypto/resources/views');
        require __DIR__.'/routes.php';
        Event::listen('navigation.dashboard',static fn()=>[
            'name'=>__('BTCPay administration'),'route'=>'extensions.paywarr-btcpay.admin',
            'icon'=>'ri-bit-coin-line','priority'=>30,'condition'=>Pages::canView(Auth::user()),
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
