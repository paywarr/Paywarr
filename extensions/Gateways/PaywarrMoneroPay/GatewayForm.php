<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use App\Models\Gateway;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class GatewayForm
{
    private const NETWORKS=['stage'=>'stagenet','live'=>'mainnet'];
    private const LABELS=[
        'URL'=>'MoneroPay API URL',
        'USER'=>'API username',
        'PASSWORD'=>'API password',
        'WALLET_RPC_URL'=>'Wallet RPC URL',
        'DAEMON_RPC_URL'=>'Daemon RPC URL',
        'RPC_USER'=>'Wallet RPC username',
        'WALLET_AUTH'=>'Wallet RPC authentication',
        'DAEMON_AUTH'=>'Daemon RPC authentication',
        'DAEMON_USER'=>'Daemon RPC username',
        'DAEMON_PASSWORD'=>'Daemon RPC password',
        'RPC_PASSWORD'=>'Wallet RPC password',
        'WALLET_PRIMARY'=>'Public primary wallet address',
        'RATE_DEMO_KEY'=>'CoinGecko Demo API key (optional)',
    ];

    private static function fields(string $prefix): array
    {
        return $prefix==='stage'?[...ConfigPolicy::FIELDS,'RATE_DEMO_KEY']:ConfigPolicy::FIELDS;
    }

    private static function key(string $prefix,string $field): string
    {
        return $prefix.'_'.strtolower($field);
    }

    public static function fill(array $data): array
    {
        $data['settings']['checkout_mode']??='disabled';
        foreach (self::NETWORKS as $prefix=>$network) {
            $values=ConfigStore::values($network);
            foreach (self::fields($prefix) as $field) {
                $data['settings'][self::key($prefix,$field)]=str_ends_with($field,'_AUTH')
                    ?ConfigPolicy::authMode($network,$field==='WALLET_AUTH'?'wallet':'daemon',$values)
                    :(in_array($field,ConfigPolicy::SECRETS,true)?'':$values[$field]);
                if (in_array($field,ConfigPolicy::SECRETS,true)) { $data['settings']['clear_'.self::key($prefix,$field)]=false; }
            }
        }
        unset($data['settings']['monero_config_link']);
        return $data;
    }

    public static function components(): array
    {
        $components=[
            Select::make('settings.checkout_mode')->label(__('Checkout mode'))->required()
                ->options(['disabled'=>__('Disabled — diagnostic payments only'),'sandbox'=>__('Sandbox — Stagenet test checkout'),'verified_auto'=>__('Mainnet — verified automatic settlement (experimental)')])
                ->default('disabled')->helperText(__('Sandbox pays real invoices and activates services using test XMR. Use only a disposable test installation, with PAYWARR_MONEROPAY_SANDBOX_ENABLED=1 and Mainnet disabled. Mainnet requires its own deployment switch. Use Save changes to save checkout mode; Save & test connection saves RPC settings only.')),
        ];
        foreach (self::NETWORKS as $prefix=>$network) {
            $values=ConfigStore::values($network);
            $inputs=[];
            foreach (self::fields($prefix) as $field) {
                $secret=in_array($field,ConfigPolicy::SECRETS,true);
                if (str_ends_with($field,'_AUTH')) {
                    $options=['basic'=>__('HTTP Basic'),'digest'=>__('HTTP Digest')];
                    if ($network==='stagenet') { $options['none']=__('None — Stagenet only'); }
                    $inputs[]=Select::make('settings.'.self::key($prefix,$field))->label(__(self::LABELS[$field]))
                        ->options($options)->default(ConfigPolicy::authMode($network,$field==='WALLET_AUTH'?'wallet':'daemon',$values))->required();
                    continue;
                }
                $input=TextInput::make('settings.'.self::key($prefix,$field))->label(__(self::LABELS[$field]))->maxLength(512)
                    ->default($secret?'':$values[$field]);
                if ($secret) {
                    $input->password()->autocomplete('new-password')->placeholder($values[$field]!==''?__('Saved — leave blank to keep'):__('Not configured'));
                } elseif (str_ends_with($field,'URL')) {
                    $input->url()->helperText($network==='stagenet'
                        ?($field==='DAEMON_RPC_URL'?__('HTTPS preferred; a credential-free public Stagenet daemon may be explicitly allowlisted by deployment. Omit /json_rpc.'):__('HTTPS, or an explicitly allowlisted internal Docker hostname. RPC base URLs omit /json_rpc.'))
                        :__('Authenticated HTTPS required. RPC base URLs omit /json_rpc.'));
                    if ($field==='URL'&&$network==='stagenet') {
                        $input->placeholder('http://moneropay-stagenet:5000');
                    }
                } elseif ($field==='WALLET_PRIMARY') {
                    $input->helperText(__('Public receiving address only. Never enter private keys or seed words.'));
                }
                $inputs[]=$input;
                if ($secret&&$values[$field]!=='') {
                    $inputs[]=Toggle::make('settings.clear_'.self::key($prefix,$field))
                        ->label(__('Clear saved').' '.__(self::LABELS[$field]))->default(false)
                        ->helperText(__('Clears this secret on save, including any environment fallback.'));
                }
            }
            $inputs[]=Actions::make([
                Action::make('monero_wallet_'.$prefix)->label(__('Wallet overview'))->icon('heroicon-o-wallet')
                    ->visible(fn(?Gateway $record)=>$record!==null&&MoneroAccess::canConfigure(Auth::user()))
                    ->url(fn()=>route('extensions.paywarr-moneropay.wallet',['network'=>$network])),
                Action::make('monero_test_'.$prefix)->label($prefix==='stage'?__('Save & test connection'):__('Test saved connection'))->icon('heroicon-o-arrow-path')
                    ->visible(fn(?Gateway $record)=>$record!==null&&MoneroAccess::canConfigure(Auth::user()))
                    ->action(function(Gateway $record,$livewire)use($network){
                        if ($network==='stagenet') {
                            abort_unless(MoneroAccess::canConfigure(Auth::user()),403);
                            Gate::authorize('update',$record);
                            abort_unless($record->extension==='PaywarrMoneroPay'&&$livewire->data['extension']===$record->extension,403);

                            // Filament action data belongs to the action, not the gateway form.
                            self::saveNetwork('stage',$livewire->data['settings'],(int)Auth::id());
                            foreach (ConfigPolicy::SECRETS as $field) {
                                $key=self::key('stage',$field);
                                $livewire->data['settings'][$key]='';
                                $livewire->data['settings']['clear_'.$key]=false;
                            }
                        }
                        self::notify($network);
                    }),
            ])->columnSpanFull();
            $components[]=Section::make($network==='stagenet'?__('Stagenet — test XMR'):__('Mainnet — real XMR'))
                ->description($network==='stagenet'?__('Diagnostic payments never credit invoices. Sandbox checkout can activate services on a test deployment. Save & test updates only Stagenet.'):__('Optional production configuration. Save the settings before testing.'))
                ->schema($inputs)->columns(2)->collapsible()->collapsed($network==='mainnet')->columnSpanFull();
        }
        return $components;
    }

    public static function saveSettings(array $settings,int $actor): string
    {
        $mode=$settings['checkout_mode']??'disabled';
        if (!in_array($mode,['disabled','sandbox','verified_auto'],true)) {
            throw ValidationException::withMessages(['data.settings.checkout_mode'=>__('Invalid checkout mode.')]);
        }
        return DB::transaction(static function()use($settings,$actor,$mode){
            foreach (array_keys(self::NETWORKS) as $prefix) {
                self::saveNetwork($prefix,$settings,$actor);
            }
            return $mode;
        });
    }

    private static function saveNetwork(string $prefix,array $settings,int $actor): void
    {
        $network=self::NETWORKS[$prefix];
        $input=[]; $clear=[];
        foreach (self::fields($prefix) as $field) {
            $key=self::key($prefix,$field);
            if (in_array($field,ConfigPolicy::SECRETS,true)&&($settings['clear_'.$key]??false)===true) { $clear[]=$field; }
            if (array_key_exists($key,$settings)) {
                $input[$field]=$settings[$key]??'';
            }
        }
        if ($input===[]&&$clear===[]) { return; }
        try { ConfigStore::save($network,$input,$actor,$clear); }
        catch (\Throwable) {
            throw ValidationException::withMessages(['data.settings.'.$prefix.'_url'=>__('Configuration not saved. Check endpoint security, credentials and wallet network.')]);
        }
    }

    // Called only by the native Filament create/edit record methods, before
    // Paymenter's generic settings writer can persist any submitted secrets.
    public static function persist(?Gateway $record,array $data): Gateway
    {
        abort_unless(MoneroAccess::canConfigure(Auth::user()),403);
        if ($record===null) { Gate::authorize('create',Gateway::class); }
        else { Gate::authorize('update',$record); }
        if (($data['extension']??null)!=='PaywarrMoneroPay'||
            ($record!==null&&$record->extension!=='PaywarrMoneroPay')) {
            throw ValidationException::withMessages(['data.extension'=>__('Create a new gateway instead of changing the provider of an existing record.')]);
        }
        return DB::transaction(static function()use($record,$data){
            $mode=self::saveSettings($data['settings']??[],(int)Auth::id());
            if ($record===null) {
                $record=Gateway::create(['name'=>$data['name'],'extension'=>'PaywarrMoneroPay','type'=>'gateway','enabled'=>true]);
            } else {
                $record->update(['name'=>$data['name']]);
            }
            $record->settings()->updateOrCreate(['key'=>'checkout_mode'],['value'=>$mode]);
            return $record->refresh();
        });
    }

    public static function diagnostics(string $network): array
    {
        $status=['api'=>false,'wallet'=>false,'daemon'=>false,'height'=>null,'network'=>$network,
            'wallet_height'=>null,'daemon_height'=>null,'address'=>null,'matches'=>false,'errors'=>[]];
        try { $status['api']=MoneroPayClient::configured($network)->healthy(); } catch (\Throwable) {}
        if (!$status['api']) { $status['errors'][]=__('API: check saved URL, HTTP allowlist, credentials and Docker network.'); }
        try {
            $w=WalletRpc::inspectWallet($network);
            $status['wallet']=true; $status['wallet_height']=$w['height']; $status['address']=$w['address']; $status['matches']=$w['matches'];
        } catch (\Throwable) { $status['errors'][]=__('Wallet: check URL, Docker network, port, authentication and address network.'); }
        try {
            $d=WalletRpc::inspectDaemon($network);
            $status['daemon']=true; $status['daemon_height']=$d['height'];
        } catch (\Throwable) { $status['errors'][]=__('Daemon: check URL, TLS, authentication, network and synchronization.'); }
        if ($status['wallet']&&!$status['matches']) { $status['errors'][]=__('Confirm the discovered primary address and save it as the pinned receiving wallet.'); }
        if ($status['wallet']&&$status['daemon']&&$status['wallet_height']===$status['daemon_height']) {
            $status['height']=$status['daemon_height']-1;
        } elseif ($status['wallet']&&$status['daemon']) { $status['errors'][]=__('Wallet and daemon heights differ; wait for synchronization.'); }
        return $status;
    }

    public static function notify(string $network): void
    {
        abort_unless(MoneroAccess::canConfigure(Auth::user()),403);
        $status=RateLimiter::attempt('paywarr:monero-diagnostics:'.Auth::id().':'.$network,3,
            fn()=>self::diagnostics($network),60);
        if ($status===false) {
            Notification::make()->title(__('Too many connection tests'))->warning()->send();
            return;
        }
        $notification=Notification::make()->title($network==='stagenet'?__('Stagenet connection test'):__('Mainnet connection test'))
            ->body(__('API').': '.($status['api']?__('Connected'):__('Failed')).' · '.
                __('Wallet').': '.($status['wallet']?__('Connected'):__('Failed')).' · '.
                __('Daemon').': '.($status['daemon']?__('Connected'):__('Failed')).
                ($status['height']!==null?' · '.__('Block height').': '.$status['height']:'').
                ($status['address']!==null?' · '.__('Discovered public address').': '.$status['address']:'').
                ($status['errors']!==[]?' · '.implode(' · ',$status['errors']):''))->persistent();
        ($status['api']&&$status['matches']&&$status['height']!==null?$notification->success():$notification->warning())->send();
    }
}
