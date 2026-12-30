<link rel="stylesheet" href="{{ asset('paywarr/monero-checkout.css') . '?v=0.6.4' }}">
<link rel="stylesheet" href="{{ asset('paywarr/monero-wallet.css') . '?v=0.6.5' }}">
<section class="pw-monero pw-wallet" data-monero-wallet
    data-network="{{ $network }}"
    data-status-url="{{ route('extensions.paywarr-moneropay.wallet-status',['network'=>$network]) }}"
    data-loading="{{ __('Checking wallet…') }}"
    data-ready="{{ __('Wallet synchronized') }}"
    data-unavailable="{{ __('Wallet data unavailable. Check the saved connection and synchronization; no balance is assumed.') }}"
    data-empty="{{ __('No incoming transfers in the selected history window.') }}"
    data-pool="{{ __('Awaiting block') }}"
    data-locked="{{ __('Locked') }}"
    data-unlocked="{{ __('Unlocked') }}"
    data-review="{{ __('Requires review') }}"
    data-more="{{ __('Showing latest 50 transfers in this window.') }}"
    data-refresh="{{ __('Refresh wallet') }}">
    <header class="pw-monero__header">
        <a class="pw-monero__back" href="{{ route('extensions.paywarr-moneropay.config') }}">{{ __('Back to MoneroPay configuration') }}</a>
        <div class="pw-monero__heading">
            <div class="pw-monero__brand" aria-hidden="true">XMR</div>
            <div><p class="pw-monero__eyebrow">{{ __('Administration · Read-only') }}</p><h1>{{ __('Wallet overview') }}</h1></div>
        </div>
        <nav class="pw-wallet__networks" aria-label="{{ __('Wallet network') }}">
            @foreach(['stagenet','mainnet'] as $item)
                <a class="pw-monero__button" href="{{ route('extensions.paywarr-moneropay.wallet',['network'=>$item]) }}" @if($item===$network) aria-current="page" @endif>
                    {{ $item==='stagenet'?__('Stagenet — test XMR'):__('Mainnet — real XMR') }}
                </a>
            @endforeach
        </nav>
        <p class="pw-monero__sandbox">{{ $network==='stagenet'?__('Test funds only. These balances have no real monetary value.'):__('Real XMR. This page displays balances only and cannot send or withdraw funds.') }}</p>
    </header>
    <div class="pw-wallet__toolbar">
        <div><strong data-wallet-status role="status">{{ __('Checking wallet…') }}</strong>
            <p class="pw-monero__hint">{{ __('Last checked') }}: <span data-wallet-checked>—</span></p>
        </div>
        <button type="button" class="pw-monero__button" data-wallet-refresh>{{ __('Refresh wallet') }}</button>
    </div>
    <div data-wallet-content hidden>
        <div class="pw-wallet__balances">
            @foreach(['balance'=>__('Total wallet balance'),'unlocked'=>__('Unlocked balance'),'locked'=>__('Locked balance')] as $key=>$label)
                <article class="pw-wallet__card">
                    <p class="pw-monero__eyebrow">{{ $label }}</p>
                    <p class="pw-wallet__amount"><span data-wallet-{{ $key }}>—</span> <small>{{ $network==='stagenet'?'sXMR':'XMR' }}</small></p>
                </article>
            @endforeach
        </div>
        <div class="pw-wallet__card pw-wallet__chain">
            <div><p class="pw-monero__eyebrow">{{ __('Synchronized block height') }}</p><strong data-wallet-height>—</strong></div>
            <div><p class="pw-monero__eyebrow">{{ __('Blocks until all reported funds unlock') }}</p><strong data-wallet-blocks>—</strong></div>
            <p class="pw-monero__hint">{{ __('Unlocked is a wallet-reported balance, not a guarantee of spendability for a view-only wallet. Pending pool transfers may not yet be included in the balance.') }}</p>
        </div>
        <article class="pw-wallet__card">
            <h2>{{ __('Recent incoming transfers') }}</h2>
            <p class="pw-monero__hint">{{ __('Latest 50 incoming transfers within 21,600 blocks, plus visible pool transfers. Wallet transfers are not the same as paid invoices; deleted invoices do not erase transfers.') }}</p>
            <p data-wallet-empty hidden>{{ __('No incoming transfers in the selected history window.') }}</p>
            <div class="pw-wallet__table-wrap" data-wallet-table hidden tabindex="0" role="region" aria-label="{{ __('Incoming transfers') }}">
                <table class="pw-wallet__table">
                    <thead><tr><th scope="col">{{ __('Transaction') }}</th><th scope="col">{{ __('Amount') }}</th><th scope="col">{{ __('Confirmations') }}</th><th scope="col">{{ __('Wallet state') }}</th><th scope="col">{{ __('Date') }}</th></tr></thead>
                    <tbody data-wallet-rows></tbody>
                </table>
            </div>
            <p class="pw-monero__hint" data-wallet-more hidden></p>
        </article>
    </div>
    <article class="pw-wallet__card">
        <h2>{{ __('Monero invoice payment history') }}</h2>
        <p class="pw-monero__hint">{{ __('Recorded invoice attempts for this network. Wallet transfers above may include funds unrelated to invoices.') }}</p>
        <form method="get" action="{{ route('extensions.paywarr-moneropay.wallet',['network'=>$network]) }}" class="grid gap-3 md:grid-cols-2">
            <label>{{ __('Status') }}
                <select name="state" class="block w-full">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach($states as $state=>$label)
                        <option value="{{ $state }}" @selected(($filters['state']??'')===$state)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('Invoice ID or payment reference') }}<input class="block w-full" name="reference" maxlength="100" value="{{ $filters['reference']??'' }}"></label>
            <button type="submit" class="pw-monero__button">{{ __('Filter payments') }}</button>
            <a class="pw-monero__button" href="{{ route('extensions.paywarr-moneropay.wallet',['network'=>$network]) }}">{{ __('Clear filters') }}</a>
        </form>
        <div class="pw-wallet__table-wrap" tabindex="0" role="region" aria-label="{{ __('Monero invoice payment history') }}">
            <table class="pw-wallet__table">
                <thead><tr>@foreach([__('Invoice'),__('Status'),__('Requested amount'),__('Reference'),__('Last checked')] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($history as $attempt)
                        <tr>
                            <td>@if(isset($invoiceLinks[$attempt->invoice_id]))<a class="underline" href="{{ $invoiceLinks[$attempt->invoice_id] }}">#{{ $attempt->invoice_id }}</a>@else #{{ $attempt->invoice_id }} @endif</td>
                            <td>{{ $states[$attempt->state]??__('Needs attention') }}
                                @if($attempt->state==='review')<p class="pw-monero__hint">{{ __('Compare the invoice with the wallet before taking action.') }}</p>@endif
                            </td>
                            <td>{{ \Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$attempt->atomic_amount) }} {{ $network==='stagenet'?'sXMR':'XMR' }}</td>
                            <td class="break-all">{{ $attempt->order_id }}</td>
                            <td>{{ $attempt->last_checked_at??'—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ __('No Monero invoice payments match these filters.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $history->links() }}
    </article>
    <p class="pw-monero__hint">{{ __('Automatically checks every 60 seconds while this page is visible. This overview does not change payment verification or settlement.') }}</p>
    <noscript><p>{{ __('JavaScript is required for the automatic wallet overview.') }}</p></noscript>
</section>
<script src="{{ asset('paywarr/monero-wallet.js') . '?v=0.6.5' }}" defer></script>
