<section class="mx-auto w-full max-w-xl space-y-6 p-4 sm:p-6">
    <header class="space-y-2">
        <h1 class="text-xl font-semibold">{{ __('Crypto checkout') }}</h1>
        <p>{{ __('Order') }} <span class="break-all">{{ $payment['order'] }}</span></p>
    </header>
    <ol class="grid grid-cols-3 gap-2 text-sm" aria-label="{{ __('Payment progress') }}">
        <li class="rounded-lg border border-neutral p-2">{{ __('1. Invoice') }}</li>
        <li class="rounded-lg border border-neutral p-2 font-semibold" @if($payment['state'] !== 'recorded') aria-current="step" @endif>{{ __('2. Payment') }}</li>
        <li class="rounded-lg border border-neutral p-2" @if($payment['state'] === 'recorded') aria-current="step" @endif>{{ __('3. Recorded') }}</li>
    </ol>
    <div class="space-y-4 rounded-lg border border-neutral p-4">
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <p class="text-sm">{{ __('Invoice amount') }}</p>
                <p class="text-xl font-semibold">{{ $payment['price'] }} {{ $payment['currency'] }}</p>
            </div>
            <div>
                <p class="text-sm">{{ __('Payment status') }}</p>
                <p role="status" class="font-semibold">{{ match($payment['state']) {
                    'pending' => __('Awaiting payment or verification'),
                    'recorded' => __('Payment recorded'),
                    default => __('Awaiting review'),
                } }}</p>
            </div>
        </div>
        @if($payment['continue_url'])
            <p>{{ __('Open the secure payment gateway to see the current crypto quote, payment address and expiration. Verify these details before sending funds.') }}</p>
            <a class="block rounded-lg border border-neutral p-3 text-center font-semibold focus-visible:outline focus-visible:outline-2" referrerpolicy="no-referrer" href="{{ $payment['continue_url'] }}">{{ __('Continue to payment') }}</a>
        @elseif($payment['state'] !== 'recorded')
            <p>{{ __('Payment continuation is unavailable. Do not send funds or create another payment until the invoice has been checked.') }}</p>
        @endif
        <p class="text-sm">{{ __('Payment processing continues after you leave this page. Only verified and recorded payments can activate services.') }}</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a class="rounded-lg border border-neutral px-4 py-2 focus-visible:outline focus-visible:outline-2" href="{{ $invoiceUrl }}">{{ __('Back to invoice') }}</a>
        <a class="rounded-lg border border-neutral px-4 py-2 focus-visible:outline focus-visible:outline-2" href="{{ $refreshUrl }}">{{ __('Refresh status') }}</a>
    </div>
</section>
