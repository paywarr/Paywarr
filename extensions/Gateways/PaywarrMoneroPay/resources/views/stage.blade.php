<link rel="stylesheet" href="{{ asset('paywarr/monero-checkout.css') . '?v=0.6.4' }}">
<link rel="stylesheet" href="{{ asset('paywarr/monero-wallet.css') . '?v=0.6.5' }}">
<link rel="stylesheet" href="{{ asset('paywarr/monero-diagnostics.css') . '?v=0.6.6' }}">
<section class="pw-monero pw-wallet pw-diagnostics">
    <header class="pw-monero__header">
        <a class="pw-monero__back" href="{{ route('extensions.paywarr-moneropay.config') }}">{{ __('Back to MoneroPay configuration') }}</a>
        <div class="pw-monero__heading">
            <div class="pw-monero__brand" aria-hidden="true">XMR</div>
            <div><p class="pw-monero__eyebrow">{{ __('Administration · Diagnostics') }}</p><h1>{{ __('Stagenet diagnostics') }}</h1></div>
        </div>
        <nav class="pw-wallet__networks" aria-label="{{ __('MoneroPay administration') }}">
            <a class="pw-monero__button" href="{{ route('extensions.paywarr-moneropay.wallet',['network'=>'stagenet']) }}">{{ __('Wallet overview') }}</a>
            <a class="pw-monero__button" href="{{ route('extensions.paywarr-moneropay.stage') }}" aria-current="page">{{ __('Stagenet diagnostics') }}</a>
        </nav>
        <p class="pw-monero__sandbox">{{ __('Test network only. Do not send real XMR. Test payments never activate services or credit invoices.') }}</p>
    </header>
    @if(session('monero_stage_message'))
        <p role="status" class="pw-monero__sandbox">{{ session('monero_stage_message') }}</p>
    @endif
    @if($errors->any())
        <p role="alert">{{ __('Check the submitted values.') }}</p>
    @endif
    @if($configured)
        <div class="pw-diagnostics__tools">
            <article class="pw-wallet__card pw-diagnostics__connection">
                <div><h2>{{ __('Connection diagnostics') }}</h2><p class="pw-monero__hint">{{ __('Check the saved Stagenet connection before creating a diagnostic payment.') }}</p></div>
            <form method="post" action="{{ route('extensions.paywarr-moneropay.connection') }}">
                @csrf
                <button type="submit" class="pw-monero__button">{{ __('Test connection') }}</button>
            </form>
            </article>
            <article class="pw-wallet__card pw-diagnostics__form">
                <h2>{{ __('Create test payment') }}</h2>
                <p class="pw-monero__hint">{{ __('Create an isolated diagnostic request in test XMR.') }}</p>
            <form method="post" action="{{ route('extensions.paywarr-moneropay.create') }}" class="pw-monero__fields">
                @csrf
                <label for="stage-amount" class="block">{{ __('Test XMR amount') }}</label>
                <input id="stage-amount" name="amount" type="text" inputmode="decimal" maxlength="16" value="0.001" required >
                <button type="submit" class="pw-monero__button pw-monero__button--primary">{{ __('Create test payment') }}</button>
            </form>
            </article>
            @if($ratesConfigured)
            <article class="pw-wallet__card pw-diagnostics__form">
                <h2>{{ __('Test with fiat quote') }}</h2>
                <p class="pw-monero__hint">{{ __('Use the configured market rate to create a diagnostic request.') }}</p>
                <form method="post" action="{{ route('extensions.paywarr-moneropay.create-fiat') }}" class="pw-monero__fields">
                    @csrf
                    <label for="stage-fiat" class="block">{{ __('Test fiat amount') }}</label>
                    <input id="stage-fiat" name="fiat_price" type="text" inputmode="decimal" value="99.00" maxlength="11" required class="block w-full rounded border border-neutral bg-background-secondary p-2">
                    <label for="stage-currency" class="block">{{ __('Currency') }}</label>
                    <select id="stage-currency" name="currency" class="pw-diagnostics__select">@foreach(['DKK','EUR','USD'] as $currency)<option>{{ $currency }}</option>@endforeach</select>
                    <button type="submit" class="pw-monero__button pw-monero__button--primary">{{ __('Create test payment using market rate') }}</button>
                </form>
            </article>
            @endif
        </div>
    @else
        <p class="pw-monero__sandbox">{{ __('Configure the Stagenet API and wallet RPC using MoneroPay configuration first.') }}</p>
    @endif
    @if($selected)
        @php($expired = strtotime((string)$selected['expires_at']) <= now()->timestamp)
        <article class="pw-wallet__card pw-diagnostics__attempt" data-monero-stage
            data-status-url="{{ route('extensions.paywarr-moneropay.status',['order'=>$selected['order_id']]) }}"
            data-remaining="{{ max(0,strtotime((string)$selected['expires_at'])-now()->timestamp) }}">
            <div class="pw-diagnostics__heading">
                <h2 class="pw-diagnostics__title">{{ __('Pay with Monero') }} ({{ __('TESTNET — Stagenet') }})</h2>
                <p class="pw-monero__hint pw-diagnostics__id">{{ __('Order') }} {{ $selected['order_id'] }}</p>
            </div>
            <div class="pw-diagnostics__facts">
                <div>
                    <p class="pw-monero__eyebrow">{{ __('Status') }}</p>
                    <p role="status" class="pw-diagnostics__status" data-stage-label>{{ $selected['state']==='pending' && $expired ? __('Expired — refresh status') : match($selected['state']) {
                        'pending'=>__('Awaiting test payment'), 'confirming'=>__('Confirming'),
                        'test_paid'=>__('Test payment detected and unlocked'), 'expired'=>__('Expired'),
                        default=>__('Requires review'),
                    } }}</p>
                </div>
                <div>
                    <p class="pw-monero__eyebrow">{{ __('Payment deadline') }}</p>
                    <p>{{ $selected['expires_at'] }}</p>
                    <p class="pw-monero__timer" data-stage-countdown></p>
                </div>
            </div>
            @if($selected['fiat_currency'])
                <div class="pw-diagnostics__facts pw-diagnostics__quote">
                    <p>{{ __('Original amount') }}: {{ $selected['fiat_price'] }} {{ $selected['fiat_currency'] }}</p>
                    <p>{{ __('Locked market rate') }}: {{ $selected['fiat_rate'] }} {{ $selected['fiat_currency'] }} / XMR</p>
                    <p>{{ __('Rate timestamp (UTC)') }}: {{ gmdate('Y-m-d H:i:s',(int)$selected['rate_at']) }}</p>
                </div>
            @endif
            @if($paymentAvailable)
                <div class="pw-monero__payment" data-stage-payment>
                    <div class="pw-monero__scan">
                    @if($qr)
                        <div class="pw-monero__qr"><img src="{{ $qr }}" width="256" height="256" class="mx-auto max-w-full" alt="{{ __('Stagenet Monero payment QR code') }}"></div>
                    @endif
                <p class="pw-monero__hint">{{ __('Use your Stagenet wallet only.') }}</p>
                </div>
                <div class="pw-monero__fields">
                    <label class="block" for="stage-quote">{{ __('Exact amount (XMR)') }}</label>
                    <input id="stage-quote" readonly value="{{ \Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$selected['atomic_amount']) }}"  />
                    <button type="button" class="pw-monero__button" data-stage-copy="stage-quote">{{ __('Copy amount') }}</button>
                    <label class="block" for="stage-address">{{ __('Stagenet receiving address') }}</label>
                    <textarea id="stage-address" readonly rows="3" >{{ $selected['address'] }}</textarea>
                    <button type="button" class="pw-monero__button" data-stage-copy="stage-address">{{ __('Copy address') }}</button>
                    <p class="text-sm">{{ __('Scan the QR code if available, or copy the exact amount and address into your Stagenet wallet. Verify the destination and never use a mainnet wallet.') }}</p>
                </div>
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
                    <button type="submit" class="pw-monero__button">{{ __('Refresh status') }}</button>
                </form>
            @endif
        </article>
    @endif
    <article class="pw-wallet__card">
    <h2>{{ __('Your test payments') }}</h2>
    <p class="pw-monero__hint">{{ __('Diagnostic requests only — not customer invoice payments.') }}</p>
    <form method="get" action="{{ route('extensions.paywarr-moneropay.stage') }}" class="grid gap-3 md:grid-cols-2">
        <label>{{ __('Status') }}
            <select name="state" class="block w-full">
                <option value="">{{ __('All statuses') }}</option>
                @foreach($states as $state=>$label)
                    <option value="{{ $state }}" @selected(($filters['state']??'')===$state)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('Exact order reference') }}
            <input class="block w-full" name="reference" maxlength="45" value="{{ $filters['reference']??'' }}" autocomplete="off">
        </label>
        <button type="submit" class="pw-monero__button">{{ __('Filter payments') }}</button>
        <a class="pw-monero__button" href="{{ route('extensions.paywarr-moneropay.stage') }}">{{ __('Clear filters') }}</a>
    </form>
    <div class="pw-wallet__table-wrap" tabindex="0" role="region" aria-label="{{ __('Your test payments') }}">
        <table class="pw-wallet__table">
            <thead><tr>@foreach(['Order','XMR','Status','Created'] as $label)<th scope="col" class="p-3">{{ __($label) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($history as $row)
                    <tr class="border-t border-neutral">
                        <td class="p-3"><a class="pw-diagnostics__order" href="{{ route('extensions.paywarr-moneropay.stage',['order'=>$row->order_id,'page'=>$history->currentPage()]+$filters) }}">{{ $row->order_id }}</a></td>
                        <td class="p-3">{{ \Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$row->atomic_amount) }}</td>
                        <td class="p-3">{{ $states[$row->state]??__('Requires review') }}</td><td class="p-3">{{ $row->created_at }}</td>
                    </tr>
                @empty <tr><td class="p-3" colspan="4">{{ __('No test payments match these filters.') }}</td></tr> @endforelse
            </tbody>
        </table>
    </div>
    {{ $history->links() }}
</article>
</section>
<script src="{{ asset('paywarr/monero-stage.js') . '?v=0.6.4' }}" defer></script>
