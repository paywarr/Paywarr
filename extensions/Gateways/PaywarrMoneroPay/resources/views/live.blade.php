<link rel="stylesheet" href="{{ asset('paywarr/monero-checkout.css') . '?v=0.6.10' }}">
<section class="pw-monero pw-crypto-checkout" data-monero-stage data-checkout="true" data-phase="{{ $phase }}" data-timely="{{ $progress['detected_before_deadline']?'true':'false' }}"
    data-status-url="{{ route('extensions.paywarr-moneropay.live-status',['invoiceId'=>$invoice->id]) }}" data-remaining="{{ $remaining }}"
    data-refresh-url="{{ route('extensions.paywarr-moneropay.live-refresh',['invoiceId'=>$invoice->id]) }}" data-csrf="{{ csrf_token() }}"
    data-check-started="{{ __('Check completed — see payment status.') }}"
    data-check-skipped="{{ __('Recently checked, already in progress, or no longer active.') }}"
    data-check-failed="{{ __('Check unavailable. Automatic monitoring continues.') }}"
    data-unavailable="{{ __('Payment status temporarily unavailable') }}" data-expired="{{ __('Expired — contact support if funds were sent') }}"
    data-retry="{{ __('Refresh status') }}" data-refreshing="{{ __('Checking status…') }}"
    data-copied="{{ __('Copied!') }}" data-copy-failed="{{ __('Clipboard unavailable. The value is selected; copy it manually.') }}"
    data-instructions="{{ $row['network']==='stagenet'?__('Send the exact amount once using your Stagenet test wallet. Never use mainnet.'):__('Send the exact amount once using Monero mainnet. Verify the destination before sending.') }}"
    data-paused="{{ __('Do not send additional funds. Status is checked automatically. Contact support if payment is unavailable or requires review.') }}"
    data-detected="{{ __('Payment detected. Do not send again. We are waiting for confirmation and independent verification.') }}"
    data-recorded="{{ __('Payment recorded on your invoice. Return to your invoice to view the result.') }}">
    <header class="pw-monero__header">
        <a class="pw-monero__back" href="{{ route('invoices.show',$invoice) }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m12 19-7-7 7-7m-7 7h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
            {{ __('Back to invoice') }}
        </a>
        <div class="pw-monero__heading">
            <div class="pw-monero__brand" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 22V10l11 11 11-11v12M3 25h8v-6m10 0v6h8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div>
                <p class="pw-monero__eyebrow">{{ __('Invoice') }} #{{ $invoice->id }}</p>
                <h1>{{ __('Pay with Monero') }}</h1>
            </div>
            <span class="pw-monero__network">{{ $row['network']==='stagenet'?__('SANDBOX — Stagenet'):__('Mainnet — real XMR') }}</span>
        </div>
        @if($row['network']==='stagenet')
            <p class="pw-monero__sandbox" role="note"><strong>{{ __('Test XMR only.') }}</strong> {{ __('This sandbox payment pays the invoice and activates test services. Never send real XMR. A fictional fixed rate of 1,000 fiat units per test XMR is used.') }}</p>
        @endif
    </header>
    <ol class="pw-monero__steps" aria-label="{{ __('Payment progress') }}">
        <li data-checkout-step="amount" data-complete><span aria-hidden="true">1</span><strong>{{ __('Amount') }}</strong></li>
        <li data-checkout-step="payment" @if($phase==='credited') data-complete @else aria-current="step" @endif><span aria-hidden="true">2</span><strong>{{ __('Payment') }}</strong></li>
        <li data-checkout-step="recorded" @if($phase==='credited') aria-current="step" @endif><span aria-hidden="true">3</span><strong>{{ __('Recorded') }}</strong></li>
    </ol>
    <article class="pw-monero__card">
        <div class="pw-monero__summary">
            <div><p class="pw-monero__eyebrow">{{ __('Invoice total') }}</p><p class="pw-monero__total">{{ $row['fiat_price'] }} <span>{{ $row['currency'] }}</span></p></div>
            <div class="pw-monero__status pw-crypto__status">
                <div class="pw-crypto__signal" aria-hidden="true">
                    <span class="pw-crypto__signal-ring"></span>
                    <span class="pw-crypto__signal-icon"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 22V10l11 11 11-11v12M3 25h8v-6m10 0v6h8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <span class="pw-crypto__signal-check">✓</span>
                </div>
                <div class="pw-crypto__status-copy">
                    <p role="status" data-stage-label>{{ $label }}</p>
                    <p class="pw-monero__hint pw-crypto__activity" data-poll-status hidden aria-live="polite">
                        <span data-poll-wait>{{ __('Automatic status checks') }}</span>
                        <span data-poll-checking hidden>{{ __('Checking payment status…') }}</span>
                        <span data-poll-offline hidden>{{ __('Connection interrupted — retrying') }}</span>
                    </p>
                </div>
            </div>
            <div class="pw-monero__deadline" data-checkout-deadline @if($progress['detected_before_deadline'] || in_array($phase,['confirming','verifying','credited','review'],true)) hidden @endif>
                <p class="pw-monero__eyebrow">{{ __('Payment deadline') }}</p>
                <p class="pw-monero__timer" data-stage-countdown>{{ intdiv($remaining,60) }}:{{ str_pad((string)($remaining%60),2,'0',STR_PAD_LEFT) }}</p>
            </div>
        </div>
        <div class="pw-monero__body pw-crypto__body">
            <p class="pw-monero__notice" data-checkout-notice>{{ $paymentAvailable?($row['network']==='stagenet'?__('Send the exact amount once using your Stagenet test wallet. Never use mainnet.'):__('Send the exact amount once using Monero mainnet. Verify the destination before sending.')):($phase==='credited'?__('Payment recorded on your invoice. Return to your invoice to view the result.'):(in_array($phase,['confirming','verifying'],true)?__('Payment detected. Do not send again. We are waiting for confirmation and independent verification.'):__('Do not send additional funds. Status is checked automatically. Contact support if payment is unavailable or requires review.'))) }}</p>
            <section class="pw-crypto__confirmation" data-checkout-progress @if(!$progress['detected_before_deadline'] && !in_array($phase,['confirming','verifying','credited'],true)) hidden @endif aria-label="{{ __('Payment confirmation') }}">
                <div class="pw-crypto__confirmation-main">
                    <p class="pw-monero__eyebrow" data-confirmation-pending @if($phase==='credited') hidden @endif>{{ __('Blockchain confirmations') }}</p>
                    <p class="pw-monero__eyebrow" data-confirmation-complete @if($phase!=='credited') hidden @endif>{{ __('Block confirmations at completion') }}</p>
                    <p class="pw-monero__timer" role="status">{{ __('Confirmations') }}: <span data-checkout-count>{{ $progress['confirmations']===null?'—/10':$progress['confirmations'].'/10' }}</span></p>
                    <div class="pw-crypto__progress-track"><progress class="pw-monero__progress" data-checkout-bar max="10" @if($progress['confirmations']!==null) value="{{ $progress['confirmations'] }}" @endif aria-label="{{ __('Blockchain confirmations') }}"></progress></div>
                    <p class="pw-monero__hint">{{ __('Services activate only after independent verification and invoice credit.') }}</p>
                </div>
            </section>
            <div class="pw-monero__payment" data-stage-payment @if(!$paymentAvailable) hidden @endif>
                <div class="pw-monero__scan">
                    <div class="pw-monero__qr">
                        <img data-checkout-qr @if($qr) src="{{ $qr }}" @else hidden @endif width="256" height="256" alt="{{ __('Monero payment QR code') }}">
                        <p>{{ __('QR unavailable. Use the amount and address instead.') }}</p>
                    </div>
                    <p class="pw-monero__hint">{{ __('Scan with your Monero wallet') }}</p>
                </div>
                <div class="pw-monero__fields">
                    <div>
                        <label for="stage-quote">{{ __('Exact amount (XMR)') }}</label>
                        <div class="pw-monero__input-row">
                            <input id="stage-quote" readonly value="{{ $paymentAvailable?\Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$row['atomic_amount']):'' }}">
                            <button type="button" class="pw-monero__button pw-monero__button--primary" data-stage-copy="stage-quote" @disabled(!$paymentAvailable)>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
                                <span data-copy-label>{{ __('Copy amount') }}</span>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label for="stage-address">{{ $row['network']==='stagenet'?__('Stagenet test receiving address'):__('Monero mainnet receiving address') }}</label>
                        <textarea id="stage-address" readonly rows="3" spellcheck="false">{{ $paymentAvailable?$row['address']:'' }}</textarea>
                        <button type="button" class="pw-monero__button" data-stage-copy="stage-address" @disabled(!$paymentAvailable)>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
                            <span data-copy-label>{{ __('Copy address') }}</span>
                        </button>
                    </div>
                    <p class="pw-monero__copy-feedback" role="status" data-checkout-copy-status></p>
                </div>
            </div>
            <div class="pw-monero__timely" data-checkout-timely @if(!$progress['detected_before_deadline'] || $phase==='credited') hidden @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22S3 18 3 10V5l9-3 9 3v5c0 8-9 12-9 12Z"/><path d="m8 12 3 3 5-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <div><strong>{{ __('Payment received before deadline') }}</strong>
                    <p class="pw-monero__hint">{{ __('The payment deadline no longer applies to this detected transfer. You can safely close this page while verification continues.') }}</p></div>
            </div>
            <section class="pw-monero__success" data-checkout-success @if($phase!=='credited') hidden @endif>
                <h2>{{ __('Payment successful') }}</h2>
                <p>{{ __('Your invoice is paid. Blockchain confirmations and independent wallet verification are complete.') }}</p>
                <span class="pw-monero__success-badge">{{ __('10/10 confirmations verified') }}</span>
            </section>
        </div>
        <footer class="pw-monero__footer">
            <div><p class="pw-monero__hint">{{ __('Last checked') }}: <span data-stage-checked>{{ $row['last_checked_at'] ?? '—' }}</span></p>
                <p class="pw-monero__hint">{{ __('Payments are monitored even if you leave this page. Services activate only after independent verification and invoice credit.') }}</p>
                <p class="pw-monero__hint pw-monero__refresh-feedback" data-checkout-refresh-status role="status"></p></div>
            <button type="button" class="pw-monero__button pw-monero__refresh" data-checkout-refresh>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14-5L3 9m0 0V3m0 6h6m-5 4a8 8 0 0 0 14 5l3-3m0 0v6m0-6h-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span data-refresh-label>{{ __('Refresh status') }}</span>
            </button>
            <noscript><a class="pw-monero__button" href="{{ route('extensions.paywarr-moneropay.checkout',['invoiceId'=>$invoice->id]) }}">{{ __('Refresh status') }}</a></noscript>
        </footer>
    </article>
    <a class="pw-monero__button pw-monero__button--primary pw-crypto__return" href="{{ route('invoices.show',$invoice) }}">{{ __('Back to invoice') }}</a>
</section>
<script src="{{ asset('paywarr/monero-stage.js') . '?v=0.6.5' }}" defer></script>
