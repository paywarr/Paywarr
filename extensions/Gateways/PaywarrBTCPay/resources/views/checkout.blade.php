<link rel="stylesheet" href="{{ asset('paywarr/monero-checkout.css') . '?v=0.6.10' }}">
@php
    $test=$row['environment']==='test';
    $payment=$now['payment'];
    $confirmation=$now['confirmation'];
    $receipt=$now['receipt'];
    $copy=fn (string $field, string $text)=>'<button type="button" class="pw-monero__button" data-copy="'.e($field).'">'.e($text).'</button>';
@endphp
<section class="pw-monero pw-crypto-checkout" data-btcpay data-phase="{{ $now['phase'] }}" data-status-url="{{ route('extensions.paywarr-btcpay.status',['order'=>$row['order_id']]) }}"
    data-lightning-available="{{ empty($payment['lightning']) ? '0' : '1' }}"
    data-lightning-remaining="{{ $payment['lightning_remaining']??0 }}"
    data-remaining="{{ $now['remaining'] }}" @if($now['final']) data-final @endif
    data-copied="{{ __('Copied') }}" data-copy-failed="{{ __('Could not copy. The text is selected, so you can copy it yourself.') }}"
    data-offline="{{ __('No connection. Do not send a payment until this page is updating again.') }}">

    <header class="pw-monero__header">
        <a class="pw-monero__back" href="{{ $invoice ? route('invoices.show',$invoice) : route('extensions.paywarr-btcpay.admin') }}">{{ $invoice ? __('Back to invoice') : __('Back to Bitcoin payments') }}</a>
        <div class="pw-monero__heading">
            <div class="pw-monero__brand" aria-hidden="true"><x-ri-bit-coin-fill /></div>
            <h1>{{ __('Pay with Bitcoin') }}</h1>
            <span class="pw-monero__network">{{ $test ? ($invoice ? __('Sandbox — Testnet') : __('Testnet')) : __('Mainnet — real BTC') }}</span>
        </div>
        @if($test)<p class="pw-monero__sandbox" role="note">{{ $invoice ? __('Test coins only: real Bitcoin sent here is lost. This sandbox payment pays the invoice and activates the service.') : __('This is a test. Only send testnet coins: real Bitcoin sent here is lost. The invoice is not paid by it.') }}</p>@endif
    </header>
    <article class="pw-monero__card">
        <div class="pw-monero__summary">
            <div><p class="pw-monero__eyebrow">{{ $invoice ? __('Invoice :id',['id'=>$invoice->id]) : __('Test amount') }}</p><p class="pw-monero__total">{{ $row['price'] }} <span>{{ $row['currency'] }}</span></p></div>
            <div class="pw-monero__status pw-crypto__status">
                <div class="pw-crypto__signal" aria-hidden="true">
                    <span class="pw-crypto__signal-ring"></span>
                    <span class="pw-crypto__signal-icon"><x-ri-bit-coin-fill /></span>
                    <span class="pw-crypto__signal-check">✓</span>
                </div>
                <div class="pw-crypto__status-copy">
                    <p role="status" data-label>{{ $now['label'] }}</p>
                    <p class="pw-monero__hint pw-crypto__activity" data-poll-status hidden aria-live="polite">
                        <span data-poll-wait>{{ __('Automatic status checks') }}</span>
                        <span data-poll-checking hidden>{{ __('Checking payment status…') }}</span>
                        <span data-poll-offline hidden>{{ __('Connection interrupted — retrying') }}</span>
                    </p>
                </div>
            </div>
            <div class="pw-monero__deadline" data-deadline @if(!$payment) hidden @endif>
                <p class="pw-monero__eyebrow">{{ __('Time left') }}</p>
                <p class="pw-monero__timer" data-countdown>{{ intdiv($now['remaining'],60) }}:{{ str_pad((string)($now['remaining']%60),2,'0',STR_PAD_LEFT) }}</p>
            </div>
        </div>
        <div class="pw-monero__body pw-crypto__body">
            <p class="pw-monero__notice" data-notice>{{ $now['notice'] }}</p>
            <section data-confirmation @if(!$confirmation) hidden @endif class="pw-crypto__confirmation" aria-label="{{ __('Payment confirmation') }}">
                <div class="pw-crypto__confirmation-main">
                    <p class="pw-monero__eyebrow" data-confirmation-pending @if(!empty($confirmation['complete'])) hidden @endif>{{ __('Waiting for network confirmation') }}</p>
                    <p class="pw-monero__eyebrow" data-confirmation-complete @if(empty($confirmation['complete'])) hidden @endif>{{ __('Block confirmations at completion') }}</p>
                    <p class="pw-btc__amount" data-count-row @if(!isset($confirmation['progress'])) hidden @endif>
                        {{ __('Confirmations') }}: <span data-block-count>{{ $confirmation['progress']['count']??'' }}</span>/<span data-block-required>{{ $confirmation['progress']['required']??'' }}</span>
                    </p>
                    <p class="pw-monero__hint" data-count-unavailable @if(isset($confirmation['progress'])) hidden @endif>{{ __('Confirmation count unavailable.') }}</p>
                    <div class="pw-crypto__progress-track"><progress class="pw-monero__progress" data-block-progress @if(!empty($confirmation['complete'])&&!isset($confirmation['progress'])) hidden @endif aria-label="{{ __('Block confirmations') }}"
                        @if(isset($confirmation['progress'])) value="{{ min($confirmation['progress']['count'],$confirmation['progress']['required']) }}" max="{{ $confirmation['progress']['required'] }}" @endif></progress></div>
                    <p class="pw-monero__hint" data-count-hint @if(!isset($confirmation['progress'])) hidden @endif>{{ __('Lowest confirmation count across the received Bitcoin transactions. Payment is complete only when BTCPay confirms settlement.') }}</p>
                    <p class="pw-monero__hint" data-confirmation-timing @if(!empty($confirmation['complete'])) hidden @endif>{{ __('On-chain confirmation can take an hour or longer. Network timing varies, especially on testnet. This page checks automatically.') }}</p>
                </div>
                <p class="pw-monero__hint" data-check-row @if(empty($confirmation['checked_at'])) hidden @endif>
                    {{ __('Last check') }}: <time data-checked-at datetime="{{ $confirmation['checked_at']??'' }}">{{ $confirmation['checked_at']??'' }}</time>
                </p>
                <p class="pw-monero__hint" role="status" data-check-unavailable @if(empty($confirmation['unavailable'])) hidden @endif>{{ __('BTCPay did not answer the latest check. The amount shown is from an earlier check. Do not send more.') }}</p>
            </section>
            <section data-receipt @if(!$receipt) hidden @endif class="pw-btc__receipt" aria-label="{{ __('Payment receipt') }}">
                <div data-received-row @if(empty($receipt['received'])) hidden @endif>
                    <p class="pw-monero__eyebrow">{{ __('Amount received') }}</p>
                    <p class="pw-btc__amount"><span data-received>{{ $receipt['received']??'' }}</span> BTC</p>
                </div>
                <div data-first-row @if(empty($receipt['first_received_at'])) hidden @endif>
                    <p class="pw-monero__eyebrow">{{ __('First detected') }}</p>
                    <time data-first-at datetime="{{ $receipt['first_received_at']??'' }}">{{ $receipt['first_received_at']??'' }}</time>
                </div>
                <div data-completed-row @if(empty($receipt['completed_at'])) hidden @endif>
                    <p class="pw-monero__eyebrow">{{ __('Completed at') }}</p>
                    <time data-completed-at datetime="{{ $receipt['completed_at']??'' }}">{{ $receipt['completed_at']??'' }}</time>
                </div>
                <div data-elapsed-row @if(!isset($receipt['elapsed_seconds'])) hidden @endif>
                    <p class="pw-monero__eyebrow">{{ __('Time since first detection (hh:mm:ss)') }}</p>
                    <p data-elapsed data-seconds="{{ $receipt['elapsed_seconds']??'' }}">@if(isset($receipt['elapsed_seconds'])){{ sprintf('%02d:%02d:%02d',intdiv($receipt['elapsed_seconds'],3600),intdiv($receipt['elapsed_seconds']%3600,60),$receipt['elapsed_seconds']%60) }}@endif</p>
                </div>
                <details class="pw-btc__transactions" data-transactions-row @if(empty($receipt['transactions'])) hidden @endif>
                    <summary>{{ __('On-chain transaction IDs') }}</summary>
                    <ul data-transactions>@foreach($receipt['transactions']??[] as $tx)<li>{{ $tx }}</li>@endforeach</ul>
                </details>
            </section>
            @if($invoice)
                <a class="pw-monero__button pw-monero__button--primary" data-paid href="{{ route('services') }}" @if($now['phase']!=='credited') hidden @endif>{{ __('See your services') }}</a>
            @endif
            <fieldset data-methods hidden class="grid gap-2">
                <legend class="pw-monero__eyebrow">{{ __('Payment method') }}</legend>
                <label class="flex items-center gap-2"><input type="radio" name="btc-method" value="chain" checked> {{ __('Bitcoin on-chain') }}</label>
                <label class="flex items-center gap-2"><input type="radio" name="btc-method" value="lightning"> {{ __('Lightning') }}</label>
                <p class="pw-monero__hint">{{ __('Choose one method. Do not pay both.') }}</p>
            </fieldset>
            <div class="pw-monero__payment" data-payment @if(!$payment) hidden @endif>
                <div class="pw-monero__scan">
                    <div class="pw-monero__qr"><img data-src="qr" src="{{ $payment['qr']??'' }}" width="256" height="256" alt="{{ __('QR code with the Bitcoin address and amount') }}"></div>
                    <a class="pw-monero__button pw-monero__button--primary" data-href="uri" href="{{ $payment['uri']??'#' }}">{{ __('Open in wallet') }}</a>
                </div>
                <div class="pw-monero__fields">
                    <div><label for="btc-amount">{{ __('Amount in BTC') }}</label><div class="pw-monero__input-row"><input id="btc-amount" data-value="amount" readonly value="{{ $payment['amount']??'' }}">{!! $copy('btc-amount',__('Copy amount')) !!}</div></div>
                    <div><label for="btc-address">{{ __('Bitcoin address') }}</label><textarea id="btc-address" data-value="address" readonly rows="2" spellcheck="false">{{ $payment['address']??'' }}</textarea>{!! $copy('btc-address',__('Copy address')) !!}</div>
                    <p class="pw-monero__hint">{{ __('Your wallet adds its own network fee. The amount here must arrive in full.') }}</p>
                </div>
            </div>
            <div class="pw-monero__payment" data-lightning hidden>
                <div class="pw-monero__scan">
                    <div class="pw-monero__qr"><img data-src="lightning_qr" src="{{ $payment['lightning_qr']??'' }}" width="256" height="256" alt="{{ __('QR code with the Lightning invoice') }}"></div>
                    <a class="pw-monero__button" data-href="lightning_uri" href="{{ $payment['lightning_uri']??'#' }}">{{ __('Open in Lightning wallet') }}</a>
                </div>
                <div class="pw-monero__fields">
                    <div><label for="btc-lightning-amount">{{ __('Amount in BTC') }}</label><div class="pw-monero__input-row"><input id="btc-lightning-amount" data-value="lightning_amount" readonly value="{{ $payment['lightning_amount']??'' }}">{!! $copy('btc-lightning-amount',__('Copy amount')) !!}</div></div>
                    <div><label for="btc-lightning">{{ __('Lightning invoice') }}</label><textarea id="btc-lightning" data-value="lightning" readonly rows="4" spellcheck="false">{{ $payment['lightning']??'' }}</textarea>{!! $copy('btc-lightning',__('Copy Lightning invoice')) !!}</div>
                    <p class="pw-monero__hint">{{ __('Lightning can be faster. Your wallet determines routing fees. Pay only once.') }}</p>
                </div>
            </div>
            <p class="pw-monero__copy-feedback" role="status" data-copy-status></p>
        </div>
        <footer class="pw-monero__footer">
            <p class="pw-monero__hint" style="overflow-wrap:anywhere">{{ __('Reference') }}: {{ $row['order_id'] }}</p>
            <noscript><a class="pw-monero__button" href="{{ route('extensions.paywarr-btcpay.checkout',['order'=>$row['order_id']]) }}">{{ __('Update this page') }}</a></noscript>
        </footer>
    </article>
</section>
<script src="{{ asset('paywarr/btcpay-checkout.js') . '?v=1.0.9' }}" defer></script>
