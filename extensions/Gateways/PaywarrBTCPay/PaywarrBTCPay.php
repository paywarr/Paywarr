<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Models\Invoice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoPages;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoNavigation;

#[ExtensionMeta(name:'BTCPay Server',description:'Bitcoin on-chain, and optionally Lightning, through your own BTCPay Server.',version:'1.0.0',author:'Paywarr',url:'https://github.com/paywarr/Paywarr')]
final class PaywarrBTCPay extends Gateway
{
    public function getConfig($values=[])
    {
        $fields=[
            ['name'=>'checkout_mode','label'=>__('Network'),'type'=>'select','required'=>true,'default'=>'disabled',
                'description'=>__('Testnet and sandbox are only offered to staff who manage gateways. Testnet never pays an invoice. Sandbox pays the invoice and activates the service with test coins, and needs PAYWARR_BTCPAY_SANDBOX_ENABLED=1 on a test installation. Mainnet needs PAYWARR_BTCPAY_LIVE_ENABLED=1 and verified readiness. The two switches cannot be on together.'),
                'options'=>['disabled'=>__('Off'),'testnet'=>__('Testnet: try it without real money'),'sandbox'=>__('Sandbox: test coins pay the invoice and activate the service'),'mainnet'=>__('Mainnet: real Bitcoin')]],
            ['name'=>'lightning','label'=>__('Also offer Lightning'),'type'=>'checkbox','default'=>false,'database_type'=>'boolean',
                'description'=>__('Needs a Lightning node connected to the store in BTCPay Server.')],
        ];
        foreach (['live'=>__('Mainnet'),'test'=>__('Testnet')] as $key=>$network) {
            $fields[]=['name'=>$key.'_url','label'=>__(':network server address',['network'=>$network]),'type'=>'text','required'=>false,
                'description'=>__('Starts with https://. Mainnet and testnet need a server each.')];
            $fields[]=['name'=>$key.'_store','label'=>__(':network store ID',['network'=>$network]),'type'=>'text','required'=>false];
            $fields[]=['name'=>$key.'_api_key','label'=>__(':network API key',['network'=>$network]),'type'=>'password','required'=>false,'encrypted'=>true,
                'description'=>__('Permissions for this store only: view store settings, view invoices and create an invoice.')];
            $fields[]=['name'=>$key.'_required_confirmations','label'=>__(':network confirmations before a payment counts',['network'=>$network]),
                'type'=>'select','required'=>false,'default'=>'6','options'=>['1'=>'1','2'=>'2','6'=>'6'],
                'description'=>__('Block confirmations for Bitcoin on-chain. More is safer and slower: one takes about ten minutes. Lightning is confirmed at once.')];
            $fields[]=['name'=>$key.'_confirmations','label'=>__(':network block confirmation counter',['network'=>$network]),
                'type'=>'checkbox','default'=>true,'database_type'=>'boolean',
                'description'=>__('Enabled by default. Add View wallet permission for this store to the API key. Only read-only transaction confirmation counts are requested; payment approval is unchanged.')];
            $fields[]=['name'=>$key.'_webhook_secret','label'=>__(':network webhook secret',['network'=>$network]),'type'=>'password','required'=>false,'encrypted'=>true,
                'description'=>__('From the webhook in BTCPay Server. Its address: :url',['url'=>url('/btcpay/webhook/'.$key)])];
        }
        return $fields;
    }
    public function supportsBillingAgreements(): bool { return false; }
    public function canUseGateway($total,$currency,$type,$items=[]): bool
    {
        try {
            $environment=Runtime::mode($this->config);
            if ($type!=='invoice'||!Auth::check()||$environment==='disabled'||
                ($environment==='test'&&!CryptoPages::canConfigure(Auth::user()))) { return false; }
            CheckoutPolicy::quote((string)$currency,$total);
            $gateway=Runtime::record();
            Runtime::client($gateway,$environment);
            return (bool)$gateway->enabled;
        } catch (\Throwable) { return false; }
    }
    public function testConfig()
    {
        try {
            $gateway=Runtime::record(); $environment=Runtime::mode(Runtime::settings($gateway));
            return $environment!=='disabled'&&Runtime::client($gateway,$environment)->check();
        } catch (\Throwable) { return false; }
    }
    public function pay(Invoice $invoice,$total)
    {
        try {
            $environment=Runtime::mode($this->config); $user=Auth::user();
            if (!$user||(int)$invoice->user_id!==(int)$user->id||$invoice->status!==Invoice::STATUS_PENDING||
                ($environment==='test'&&!CryptoPages::canConfigure($user))) { throw new \RuntimeException('Checkout unavailable'); }
            $order=Runtime::begin(Runtime::record(),$environment,['currency'=>$invoice->currency_code,'price'=>$invoice->remaining],
                Runtime::settles($this->config,$environment)?(int)$invoice->id:null,$environment==='test'?(int)$user->id:null,route('invoices.show',$invoice));
            return route('extensions.paywarr-btcpay.checkout',['order'=>$order]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['selectedMethod'=>__('Bitcoin payment is not available for this invoice right now. If you have already sent a payment, contact support before paying again.')]);
        }
    }
    public static function staffNavigation(): array
    {
        return [
            'name'=>__('Bitcoin payments'),'route'=>'extensions.paywarr-btcpay.admin',
            'icon'=>'ri-bit-coin','priority'=>30,'paywarr_section'=>'admin','condition'=>Pages::canView(Auth::user()),
        ];
    }

    public function boot()
    {
        View::addNamespace('paywarr-btcpay',__DIR__.'/resources/views');
        require __DIR__.'/routes.php';
        CryptoNavigation::register();
        if (!app()->runningInConsole()) { return; }
        Artisan::command('paywarr:btcpay-sweep',function(){ Runtime::sweep(); });
        $register=static function(Schedule $schedule){
            $schedule->command('paywarr:btcpay-sweep')->everyMinute()->name('paywarr-btcpay-sweep')->withoutOverlapping(15);
        };
        app()->afterResolving(Schedule::class,$register);
        if (app()->resolved(Schedule::class)) { $register(app()->make(Schedule::class)); }
    }
}
