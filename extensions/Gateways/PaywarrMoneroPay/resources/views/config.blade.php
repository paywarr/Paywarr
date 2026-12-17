<section class="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-6">
    <header>
        <h1 class="text-xl font-semibold">{{ __('MoneroPay configuration') }}</h1>
        <p>{{ __('Configure your own MoneroPay API and independent receiving wallet. Settings are encrypted at rest; environment variables remain a fallback.') }}</p>
    </header>
    <nav class="flex flex-wrap gap-2" aria-label="{{ __('Monero network') }}">
        @foreach(['stagenet'=>'Stagenet — test XMR','mainnet'=>'Mainnet — real XMR'] as $key=>$name)
            <a class="rounded border border-neutral px-4 py-2" @if($key===$network) aria-current="page" @endif href="{{ route('extensions.paywarr-moneropay.config',['network'=>$key]) }}">{{ __($name) }}</a>
        @endforeach
    </nav>
    <p class="rounded border border-neutral p-3">{{ $network==='stagenet' ? __('Stagenet uses test coins only. It never credits customer invoices.') : ($liveEnabled?__('Mainnet deployment is enabled. Review gateway mode separately.'):__('Mainnet is disabled at deployment level. Saving settings does not activate payments.')) }}</p>
    @if(session('monero_config_message'))
        <p role="status" class="rounded border border-neutral p-3">{{ session('monero_config_message') }}</p>
    @endif
    @if(($status=session('monero_config_status')) && $status['network']===$network)
        <div role="status" class="space-y-2 rounded border border-neutral p-4">
            <h2 class="font-semibold">{{ __('Connection test') }}</h2>
            <p>{{ __('MoneroPay API') }}: {{ $status['api']?__('Connected'):__('Failed') }}</p>
            <p>{{ __('Wallet identity and daemon synchronization') }}: {{ $status['wallet']?__('Verified'):__('Failed or not synchronized') }}</p>
            @if($status['height']!==null)<p>{{ __('Verified block height') }}: {{ $status['height'] }}</p>@endif
        </div>
    @endif
    <form method="post" action="{{ route('extensions.paywarr-moneropay.config-save') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="network" value="{{ $network }}">
        <fieldset class="space-y-3 rounded border border-neutral p-4">
            <legend class="px-2 font-semibold">{{ __('MoneroPay API') }}</legend>
            <label for="monero-URL" class="block">{{ __('API base URL') }}</label>
            <input id="monero-URL" name="URL" type="url" maxlength="512" value="{{ $values['URL'] }}" placeholder="{{ $network==='stagenet'?'http://moneropay-stagenet:5000':'https://moneropay.example' }}" class="w-full rounded border border-neutral bg-background-secondary p-2">
            @if($network==='stagenet')
                <p class="text-sm">{{ __('Internal HTTP is allowed only for Docker DNS names explicitly authorized by the deployment.') }} {{ implode(', ',$httpHosts) }}</p>
            @endif
            <label for="monero-USER" class="block">{{ __('API username') }}</label>
            <input id="monero-USER" name="USER" value="{{ $values['USER'] }}" maxlength="512" class="w-full rounded border border-neutral bg-background-secondary p-2" autocomplete="off">
            <label for="monero-PASSWORD" class="block">{{ __('API password') }}</label>
            <input id="monero-PASSWORD" name="PASSWORD" type="password" maxlength="512" autocomplete="new-password" placeholder="{{ $secretSet['PASSWORD']?__('Saved — leave blank to keep'):__('Not configured') }}" class="w-full rounded border border-neutral bg-background-secondary p-2">
        </fieldset>
        <fieldset class="space-y-3 rounded border border-neutral p-4">
            <legend class="px-2 font-semibold">{{ __('Independent wallet verification') }}</legend>
            @foreach(['WALLET_RPC_URL'=>'Wallet RPC base URL','DAEMON_RPC_URL'=>'Daemon RPC base URL','RPC_USER'=>'RPC username','WALLET_PRIMARY'=>'Public primary wallet address'] as $key=>$label)
                <label for="monero-{{ $key }}" class="block">{{ __($label) }}</label>
                <input id="monero-{{ $key }}" name="{{ $key }}" type="{{ str_ends_with($key,'URL')?'url':'text' }}" maxlength="512" autocomplete="off" value="{{ $values[$key] }}" class="w-full rounded border border-neutral bg-background-secondary p-2">
            @endforeach
            <label for="monero-RPC_PASSWORD" class="block">{{ __('RPC password') }}</label>
            <input id="monero-RPC_PASSWORD" name="RPC_PASSWORD" type="password" maxlength="512" autocomplete="new-password" placeholder="{{ $secretSet['RPC_PASSWORD']?__('Saved — leave blank to keep'):__('Not configured') }}" class="w-full rounded border border-neutral bg-background-secondary p-2">
            <p class="text-sm">{{ __('Use separate restricted wallet and daemon endpoints without /json_rpc. Never enter private keys or seed words.') }}</p>
        </fieldset>
        @if($network==='stagenet')
            <fieldset class="space-y-3 rounded border border-neutral p-4">
                <legend class="px-2 font-semibold">{{ __('Market rates') }}</legend>
                <label for="monero-RATE_DEMO_KEY" class="block">{{ __('CoinGecko Demo API key (optional, shared)') }}</label>
                <input id="monero-RATE_DEMO_KEY" name="RATE_DEMO_KEY" type="password" maxlength="512" autocomplete="new-password" placeholder="{{ $secretSet['RATE_DEMO_KEY']?__('Saved — leave blank to keep'):__('Not configured') }}" class="w-full rounded border border-neutral bg-background-secondary p-2">
            </fieldset>
        @endif
        <button class="rounded border border-neutral px-4 py-2">{{ __('Save configuration') }}</button>
    </form>
    <div class="flex flex-wrap gap-3">
        <form method="post" action="{{ route('extensions.paywarr-moneropay.config-test') }}">
            @csrf
            <input type="hidden" name="network" value="{{ $network }}">
            <button class="rounded border border-neutral px-4 py-2">{{ __('Test saved connection') }}</button>
        </form>
        <a class="rounded border border-neutral px-4 py-2" href="{{ route('extensions.paywarr-moneropay.stage') }}">{{ __('Open Stagenet payments') }}</a>
    </div>
</section>
