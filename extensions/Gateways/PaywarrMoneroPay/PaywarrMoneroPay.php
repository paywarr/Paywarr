<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Models\Invoice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CryptoNavigation;

#[ExtensionMeta(name:'MoneroPay (XMR)',description:'Monero checkout with independent wallet verification, disabled by default.',version:'0.6.7',author:'Paywarr',url:'https://github.com/paywarr/Paywarr')]
final class PaywarrMoneroPay extends Gateway
{
    public function getConfig($values=[])
    {
        return [['name'=>'checkout_mode','label'=>__('Checkout mode'),'type'=>'select','required'=>true,
            'default'=>'disabled','options'=>['disabled'=>__('Disabled — diagnostic payments only'),'sandbox'=>__('Sandbox — Stagenet test checkout'),'verified_auto'=>__('Mainnet — verified automatic settlement (experimental)')]]];
    }
    public function supportsBillingAgreements(): bool { return false; }
    public function canUseGateway($total,$currency,$type,$items=[]): bool
    {
        try {
            $network=LivePolicy::network($this->config);
            if ($type!=='invoice'||!Auth::check()||$network===null||($network==='stagenet'&&!MoneroAccess::canConfigure(Auth::user()))||
                !\Illuminate\Support\Facades\Schema::hasTable('paywarr_monero_live_attempts')||
                ($network==='mainnet'&&!MarketRates::configured())||!in_array($currency,FiatQuote::CURRENCIES,true)||
                !LiveRuntime::enabled(LiveRuntime::record(),$network)) { return false; }
            $fiat=InvoiceQuote::quote((string)$currency,$total);
            if ($network==='stagenet') { LiveRuntime::networkQuote($network,$fiat['currency'],$fiat['price']); }
            MoneroPayClient::configured($network); WalletRpc::configured($network);
            return true;
        } catch (\Throwable) { return false; }
    }
    public function testConfig()
    {
        // The network customers would pay on; without one, the test network.
        $network=LivePolicy::network($this->config)??'stagenet';
        try { return MoneroPayClient::configured($network)->healthy() && WalletRpc::configured($network)->status()['wallet_matches']; } catch (\Throwable) { return false; }
    }
    public function pay(Invoice $invoice,$total)
    {
        try {
            $network=LivePolicy::network($this->config);
            // Test coins are free: only staff may pay with them.
            if (!Auth::check()||$network===null||($network==='stagenet'&&!MoneroAccess::canConfigure(Auth::user()))) {
                throw new \RuntimeException('Checkout disabled');
            }
            LiveRuntime::begin((int)$invoice->id,(int)Auth::id(),MoneroPayClient::configured($network),WalletRpc::configured($network));
            return route('extensions.paywarr-moneropay.checkout',['invoiceId'=>$invoice->id]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['selectedMethod'=>__('Monero checkout unavailable or requires review. Contact support before retrying.')]);
        }
    }
    public static function staffNavigation(): array
    {
        return [
            'name'=>__('MoneroPay'),'icon'=>'ri-wallet-3','priority'=>28,'paywarr_section'=>'admin',
            'condition'=>MoneroAccess::canConfigure(Auth::user()),
            'children'=>[
                ['name'=>__('Wallet — Stagenet'),'route'=>'extensions.paywarr-moneropay.wallet','params'=>['network'=>'stagenet'],'spa'=>false],
                ['name'=>__('Wallet — Mainnet'),'route'=>'extensions.paywarr-moneropay.wallet','params'=>['network'=>'mainnet'],'spa'=>false],
                ['name'=>__('Stagenet diagnostics'),'route'=>'extensions.paywarr-moneropay.stage','spa'=>false],
            ],
        ];
    }

    public function boot()
    {
        View::addNamespace('paywarr-moneropay',__DIR__.'/resources/views');
        require __DIR__.'/routes.php';
        CryptoNavigation::register();
        if (!app()->runningInConsole()) { return; }
        Artisan::command('paywarr:monero-stage-sweep',function(){
            try { StageRuntime::sweep(MoneroPayClient::configured(),WalletRpc::configured()); } catch (\Throwable) {
                $this->warn('MoneroPay Stagenet unavailable or not configured.');
            }
        });
        Artisan::command('paywarr:monero-live-sweep',function(){
            try { LiveRuntime::sweep(); } catch (\Throwable) {
                $this->warn('Monero invoice verification unavailable or not configured.');
            }
        });
        Artisan::command('paywarr:monero-live-list',function(){
            $rows=\Illuminate\Support\Facades\DB::table('paywarr_monero_live_attempts')->orderByDesc('id')->limit(50)
                ->get(['invoice_id','order_id','network','state','reason','last_checked_at'])->map(fn($r)=>(array)$r)->all();
            $this->table(['Invoice','Order','Network','State','Reason','Last checked'],$rows);
        });
        Artisan::command('paywarr:monero-legacy-audit',function(){
            foreach (LegacyAudit::report() as $row) {
                $this->line(json_encode($row,JSON_THROW_ON_ERROR));
            }
        });
        $register=static function(Schedule $schedule){
            $schedule->command('paywarr:monero-stage-sweep')->everyFiveMinutes()
                ->name('paywarr-monero-stage-sweep')->withoutOverlapping(15);
            $schedule->command('paywarr:monero-live-sweep')->everyThirtySeconds()
                ->name('paywarr-monero-live-sweep')->withoutOverlapping(10)->runInBackground();
        };
        app()->afterResolving(Schedule::class,$register);
        if (app()->resolved(Schedule::class)) { $register(app()->make(Schedule::class)); }
    }
}
