<section class="mx-auto w-full max-w-xl space-y-5 p-4 sm:p-6">
    <header class="space-y-2">
        <h1 class="text-xl font-semibold">{{ __('Pay with Monero') }} @if($row['network']==='stagenet') ({{ __('SANDBOX — Stagenet') }}) @endif</h1>
        @if($row['network']==='stagenet')
            <p role="alert" class="rounded-lg border border-neutral p-3 font-semibold">{{ __('Test XMR only. This sandbox payment pays the invoice and activates test services. Never send real XMR. A fictional fixed rate of 1,000 fiat units per test XMR is used.') }}</p>
        @endif
        <p>{{ __('Invoice') }} #{{ $invoice->id }} · {{ $row['fiat_price'] }} {{ $row['currency'] }}</p>
    </header>
    <ol class="grid grid-cols-3 gap-2 text-sm" aria-label="{{ __('Payment progress') }}">
        <li class="rounded-lg border border-neutral p-2">{{ __('1. Amount') }}</li>
        <li class="rounded-lg border border-neutral p-2" @if($row['state']!=='credited') aria-current="step" @endif>{{ __('2. Payment') }}</li>
        <li class="rounded-lg border border-neutral p-2" @if($row['state']==='credited') aria-current="step" @endif>{{ __('3. Recorded') }}</li>
    </ol>
    <article class="space-y-4 rounded-lg border border-neutral p-4" data-monero-stage
        data-status-url="{{ route('extensions.paywarr-moneropay.live-status',['invoiceId'=>$invoice->id]) }}" data-remaining="{{ $remaining }}">
        <div>
            <p class="text-sm">{{ __('Payment status') }}</p>
            <p role="status" class="font-semibold" data-stage-label>{{ $label }}</p>
        </div>
        <p class="text-sm">{{ __('Payment deadline') }}: <span class="font-mono" data-stage-countdown></span></p>
        @if($paymentAvailable)
            <div class="space-y-3" data-stage-payment>
                @if($qr)<img src="{{ $qr }}" width="256" height="256" class="mx-auto max-w-full" alt="{{ __('Monero payment QR code') }}">@endif
                <label for="stage-quote" class="block">{{ __('Exact amount (XMR)') }}</label>
                <input id="stage-quote" readonly value="{{ \Paymenter\Extensions\Gateways\PaywarrMoneroPay\AtomicAmount::format((int)$row['atomic_amount']) }}" class="w-full rounded border border-neutral bg-background-secondary p-2 font-mono">
                <button type="button" class="rounded border border-neutral px-3 py-1" data-stage-copy="stage-quote">{{ __('Copy amount') }}</button>
                <label for="stage-address" class="block">{{ $row['network']==='stagenet'?__('Stagenet test receiving address'):__('Monero mainnet receiving address') }}</label>
                <textarea id="stage-address" readonly rows="3" class="w-full break-all rounded border border-neutral bg-background-secondary p-2 font-mono">{{ $row['address'] }}</textarea>
                <button type="button" class="rounded border border-neutral px-3 py-1" data-stage-copy="stage-address">{{ __('Copy address') }}</button>
                <p class="text-sm">{{ $row['network']==='stagenet'?__('Send the exact amount once using your Stagenet test wallet. Never use mainnet.'):__('Send the exact amount once using Monero mainnet. Verify the destination before sending.') }}</p>
            </div>
        @elseif($row['state']!=='credited')
            <p>{{ __('Do not send additional funds. Contact support if payment is unavailable or requires review.') }}</p>
        @endif
        <p class="text-sm">{{ __('Last checked') }}: <span data-stage-checked>{{ $row['last_checked_at'] ?? '—' }}</span></p>
        <p class="text-sm">{{ __('Payments are monitored even if you leave this page. Services activate only after independent verification and invoice credit.') }}</p>
    </article>
    <div class="flex flex-wrap gap-3">
        <a class="rounded-lg border border-neutral px-4 py-2" href="{{ route('invoices.show',$invoice) }}">{{ __('Back to invoice') }}</a>
        <a class="rounded-lg border border-neutral px-4 py-2" href="{{ route('extensions.paywarr-moneropay.checkout',['invoiceId'=>$invoice->id]) }}">{{ __('Refresh status') }}</a>
    </div>
</section>
<script src="{{ asset('paywarr/monero-stage.js') }}" defer></script>
