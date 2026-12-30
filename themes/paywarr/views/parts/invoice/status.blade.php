<div class="max-w-[300px] w-full">
    @if ($invoice->status == 'paid')
    <div class="text-green-500 mt-6 text-lg text-center font-semibold">
        {{ __('invoices.paid') }}
    </div>
    @elseif ($invoice->status == 'pending')
    @if($checkPayment || $invoice->transactions->where('status', \App\Enums\InvoiceTransactionStatus::Processing)->where('created_at', '>=', now()->subDays(1))->count() > 0)
    <div class="text-yellow-500 mb-6 text-lg text-center flex items-center justify-center">
        {{ __('invoices.payment_processing') }}
        <x-ri-loader-5-fill aria-hidden="true" class="size-6 ms-2 fill-yellow-600 animate-spin" />
    </div>
    @else
    <div class="mb-6 text-lg text-center">
        @if($invoice->transactions->where('status', \App\Enums\InvoiceTransactionStatus::Processing)->count() > 0)
        <span class="text-yellow-500">{{ __('invoices.payment_processing') }}</span>
        <p class="text-sm">{{ __('invoices.duplicate_payment') }}</p>
        @else
        <span class="text-yellow-500">{{ __('invoices.payment_pending') }}</span>
        @endif
    </div>
    <x-button.primary wire:click="$set('showPayModal', true)" class="mt-2" wire:loading.attr="disabled"
        wire:target="$set('showPayModal')">
        <span wire:loading wire:target="pay">Processing...</span>
        <span wire:loading.remove wire:target="pay">Pay</span>
    </x-button.primary>
    @endif
    @endif
</div>
