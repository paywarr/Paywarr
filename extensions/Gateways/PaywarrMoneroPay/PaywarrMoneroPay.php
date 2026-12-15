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

#[ExtensionMeta(name:'MoneroPay (XMR)',description:'Monero checkout with independent wallet verification, disabled by default.',version:'0.3.0',author:'Paywarr',url:'https://github.com/paywarr/Paywarr')]
final class PaywarrMoneroPay extends Gateway
{
    public function getConfig($values=[])
    {
        return [['name'=>'checkout_mode','label'=>'Live checkout','type'=>'select','required'=>true,
            'default'=>'disabled','options'=>['disabled'=>'Disabled — Stagenet only','verified_auto'=>'Verified automatic settlement (experimental)']],
            ['name'=>'monero_config_link','type'=>'placeholder','label'=>new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(url('/moneropay/config')).'">'.e(__('Open MoneroPay configuration')).'</a>'),'description'=>__('Save the gateway first, then configure API, wallet RPC, daemon and test the connection on the dedicated page.')]];
    }
    public function supportsBillingAgreements(): bool { return false; }
    public function canUseGateway($total,$currency,$type,$items=[]): bool
    {
        try {
            if ($type!=='invoice'||!LivePolicy::enabled($this->config,LivePolicy::deploymentEnabled())||
                !\Illuminate\Support\Facades\Schema::hasTable('paywarr_monero_live_attempts')||
                !MarketRates::configured()||!in_array($currency,FiatQuote::CURRENCIES,true)||
                !LiveRuntime::enabled(LiveRuntime::record())) { return false; }
            InvoiceQuote::quote((string)$currency,$total);
            MoneroPayClient::configured('mainnet'); WalletRpc::configured('mainnet');
            return true;
        } catch (\Throwable) { return false; }
    }
    public function testConfig()
    {
        try { return MoneroPayClient::configured()->healthy() && WalletRpc::configured()->status()['wallet_matches']; } catch (\Throwable) { return false; }
    }
    public function pay(Invoice $invoice,$total)
    {
        try {
            if (!Auth::check()||!LivePolicy::enabled($this->config,LivePolicy::deploymentEnabled())) {
                throw new \RuntimeException('Live checkout disabled');
            }
            LiveRuntime::begin((int)$invoice->id,(int)Auth::id(),MoneroPayClient::configured('mainnet'),WalletRpc::configured('mainnet'));
            return route('extensions.paywarr-moneropay.checkout',['invoiceId'=>$invoice->id]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['selectedMethod'=>__('Monero checkout unavailable or requires review. Contact support before retrying.')]);
        }
    }
    public function boot()
    {
        View::addNamespace('paywarr-moneropay',__DIR__.'/resources/views');
        require __DIR__.'/routes.php';
        Event::listen('navigation.dashboard',static fn()=>[
            'name'=>__('MoneroPay Stagenet'),'route'=>'extensions.paywarr-moneropay.stage',
            'icon'=>'ri-wallet-3-line','priority'=>28,'condition'=>MoneroAccess::canConfigure(Auth::user()),
        ]);
        Event::listen('navigation.dashboard',static fn()=>[
            'name'=>__('MoneroPay configuration'),'route'=>'extensions.paywarr-moneropay.config',
            'icon'=>'ri-settings-3-line','priority'=>27,'condition'=>MoneroAccess::canConfigure(Auth::user()),
        ]);
        if (!app()->runningInConsole()) { return; }
        Artisan::command('paywarr:monero-stage-sweep',function(){
            try { StageRuntime::sweep(MoneroPayClient::configured(),WalletRpc::configured()); } catch (\Throwable) {
                $this->warn('MoneroPay Stagenet unavailable or not configured.');
            }
        });
        Artisan::command('paywarr:monero-live-sweep',function(){
            try { LiveRuntime::sweep(); } catch (\Throwable) {
                $this->warn('Monero mainnet verification unavailable or not configured.');
            }
        });
        Artisan::command('paywarr:monero-live-list',function(){
            $rows=\Illuminate\Support\Facades\DB::table('paywarr_monero_live_attempts')->orderByDesc('id')->limit(50)
                ->get(['invoice_id','order_id','state','reason','last_checked_at'])->map(fn($r)=>(array)$r)->all();
            $this->table(['Invoice','Order','State','Reason','Last checked'],$rows);
        });
        Artisan::command('paywarr:monero-legacy-audit',function(){
            foreach (LegacyAudit::report() as $row) {
                $this->line(json_encode($row,JSON_THROW_ON_ERROR));
            }
        });
        $register=static function(Schedule $schedule){
            $schedule->command('paywarr:monero-stage-sweep')->everyFiveMinutes()
                ->name('paywarr-monero-stage-sweep')->withoutOverlapping(15);
            $schedule->command('paywarr:monero-live-sweep')->everyFiveMinutes()
                ->name('paywarr-monero-live-sweep')->withoutOverlapping(30);
        };
        app()->afterResolving(Schedule::class,$register);
        if (app()->resolved(Schedule::class)) { $register(app()->make(Schedule::class)); }
    }
}
