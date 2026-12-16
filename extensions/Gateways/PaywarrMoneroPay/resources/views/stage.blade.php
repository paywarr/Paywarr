<section class="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-6">
    <header class="space-y-2">
        <h1 class="text-xl font-semibold">{{ __('MoneroPay Stagenet') }}</h1>
        <p>{{ __('Test network only. Do not send real XMR. Test payments never activate services or credit invoices.') }}</p>
        <a class="underline" href="{{ route('extensions.paywarr-moneropay.config') }}">{{ __('MoneroPay configuration') }}</a>
        <a class="underline" href="{{ route('extensions.paywarr-moneropay.wallet',['network'=>'stagenet']) }}">{{ __('Wallet overview') }}</a>
    </header>
    @if(session('monero_stage_message'))
        <p role="status" class="rounded-lg border border-neutral p-3">{{ session('monero_stage_message') }}</p>
    @endif
    @if($errors->any())
        <p role="alert">{{ __('Check the submitted values.') }}</p>
    @endif
    @if($configured)
        <div class="space-y-3 rounded-lg border border-neutral p-4">
            <form method="post" action="{{ route('extensions.paywarr-moneropay.connection') }}">
                @csrf
                <button class="rounded-lg border border-neutral px-4 py-2">{{ __('Test connection') }}</button>
            </form>
            <form method="post" action="{{ route('extensions.paywarr-moneropay.create') }}" class="space-y-2">
                @csrf
                <label for="stage-amount" class="block">{{ __('Test XMR amount') }}</label>
                <input id="stage-amount" name="amount" type="text" inputmode="decimal" maxlength="16" value="0.001" required class="block w-full rounded border border-neutral bg-background-secondary p-2">
                <button class="rounded-lg border border-neutral px-4 py-2">{{ __('Create test payment') }}</button>
            </form>
            @if($ratesConfigured)
                <form method="post" action="{{ route('extensions.paywarr-moneropay.create-fiat') }}" class="space-y-2 border-t border-neutral pt-3">
                    @csrf
                    <label for="stage-fiat" class="block">{{ __('Test fiat amount') }}</label>
                    <input id="stage-fiat" name="fiat_price" type="text" inputmode="decimal" value="99.00" maxlength="11" required class="block w-full rounded border border-neutral bg-background-secondary p-2">
                    <label for="stage-currency" class="block">{{ __('Currency') }}</label>
                    <select id="stage-currency" name="currency" class="rounded border border-neutral bg-background-secondary p-2">@foreach(['DKK','EUR','USD'] as $currency)<option>{{ $currency }}</option>@endforeach</select>
                    <button class="rounded-lg border border-neutral px-4 py-2">{{ __('Create test payment using market rate') }}</button>
                </form>
            @endif
        </div>
    @else
        <p class="rounded-lg border border-neutral p-3">{{ __('Configure the Stagenet API and wallet RPC using MoneroPay configuration first.') }}</p>
    @endif
    @if($selected)
        @php($expired = strtotime((string)$selected['expires_at']) <= now()->timestamp)
        <article class="space-y-4 rounded-lg border border-neutral p-4" data-monero-stage
            data-status-url="{{ route('extensions.paywarr-moneropay.status',['order'=>$selected['order_id']]) }}"
            data-remaining="{{ max(0,strtotime((string)$selected['expires_at'])-now()->timestamp) }}">
            <div class="space-y-1">
                <h2 class="text-lg font-semibold">{{ __('Pay with Monero') }} ({{ __('TESTNET — Stagenet') }})</h2>
                <p class="break-all text-sm">{{ __('Order') }} {{ $selected['order_id'] }}</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <p class="text-sm">{{ __('Status') }}</p>
                    <p role="status" class="font-semibold" data-stage-label>{{ $selected['state']==='pending' && $expired ? __('Expired — refresh status') : match($selected['state']) {
                        'pending'=>__('Awaiting test payment'), 'confirming'=>__('Confirming'),
                        'test_paid'=>__('Test payment detected and unlocked'), 'expired'=>__('Expired'),
                        default=>__('Requires review'),
                    } }}</p>
                </div>
                <div>
                    <p class="text-sm">{{ __('Payment deadline') }}</p>
                    <p>{{ $selected['expires_at'] }}</p>
                    <p class="font-mono" data-stage-countdown></p>
                </div>
            </div>
            @if($selected['fiat_currency'])
                <div class="rounded border border-neutral p-3 text-sm">
                    <p>{{ __('Original amount') }}: {{ $selected['fiat_price'] }} {{ $selected['fiat_currency'] }}</p>
                    <p>{{ __('Locked market rate') }}: {{ $selected['fiat_rate'] }} {{ $selected['fiat_currency'] }} / XMR</p>
                    <p>{{ __('Rate timestamp (UTC)') }}: {{ gmdate('Y-m-d H:i:s',(int)$selected['rate_at']) }}</p>
                </div>
            @endif
            @if($paymentAvailable)
                <div class="space-y-2" data-stage-payment>
                    @if($qr)
                        <img src="{{ $qr }}" width="256" height="256" class="mx-auto max-w-full" alt="{{ __('Stagenet Monero payment QR code') }}">
                    @endif
                    <label class="block" for="stage-quote">{{ __('Exact amount (XMR)') }}</label>
                    <input id="stage-quote" readonly value="{{ \Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$selected['atomic_amount']) }}" class="w-full rounded border border-neutral bg-background-secondary p-2 font-mono" />
                    <button type="button" class="rounded border border-neutral px-3 py-1" data-stage-copy="stage-quote">{{ __('Copy amount') }}</button>
                    <label class="block" for="stage-address">{{ __('Stagenet receiving address') }}</label>
                    <textarea id="stage-address" readonly rows="3" class="w-full break-all rounded border border-neutral bg-background-secondary p-2 font-mono">{{ $selected['address'] }}</textarea>
                    <button type="button" class="rounded border border-neutral px-3 py-1" data-stage-copy="stage-address">{{ __('Copy address') }}</button>
                    <p class="text-sm">{{ __('Scan the QR code if available, or copy the exact amount and address into your Stagenet wallet. Verify the destination and never use a mainnet wallet.') }}</p>
                </div>
            @elseif($selected['state']==='pending')
                <p>{{ __('Payment details are unavailable or expired. Refresh status before proceeding.') }}</p>
            @endif
            @if($selected['wallet_verified'])
                <p class="text-sm">{{ __('Independent Stagenet wallet verification passed.') }}</p>
            @elseif($selected['state']==='test_paid')
                <p class="text-sm">{{ __('Provider-only test result; independent wallet verification not recorded.') }}</p>
            @endif
            <p class="text-sm">{{ __('Last checked') }}: <span data-stage-checked>{{ $selected['last_checked_at'] ?? '—' }}</span></p>
            @if($configured && $selected['address'])
                <form method="post" action="{{ route('extensions.paywarr-moneropay.refresh') }}">
                    @csrf
                    <input type="hidden" name="order" value="{{ $selected['order_id'] }}">
                    <button class="rounded-lg border border-neutral px-4 py-2">{{ __('Refresh status') }}</button>
                </form>
            @endif
        </article>
    @endif
    <h2 class="font-semibold">{{ __('Your test payments') }}</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead><tr>@foreach(['Order','XMR','Status','Created'] as $label)<th scope="col" class="p-3">{{ __($label) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-neutral">
                        <td class="p-3"><a class="break-all underline" href="{{ route('extensions.paywarr-moneropay.stage',['order'=>$row['order_id']]) }}">{{ $row['order_id'] }}</a></td>
                        <td class="p-3">{{ \Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$row['atomic_amount']) }}</td>
                        <td class="p-3">{{ $row['state'] }}</td><td class="p-3">{{ $row['created_at'] }}</td>
                    </tr>
                @empty <tr><td class="p-3" colspan="4">{{ __('No test payments yet.') }}</td></tr> @endforelse
            </tbody>
        </table>
    </div>
</section>
<script src="{{ asset('paywarr/monero-stage.js') }}" defer></script>
