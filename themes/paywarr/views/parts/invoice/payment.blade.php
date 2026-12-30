{{-- Asks for the payment's result while it is being handled, and the window to pay in. --}}
<div @if ($checkPayment) wire:poll.5s="checkPaymentStatus" @endif>
    @if ($this->pay || $showPayModal)
    @include('invoices.partials.payment-modal')
    @endif
</div>
