<div class="mt-4 sm:mt-0">
    <p class="uppercase font-bold">{{ __('invoices.issued_to') }}</p>
    <p>{{ $invoice->user_name }}</p>
    @foreach($invoice->user_properties as $property)
    <p>{{ $property }}</p>
    @endforeach
</div>
<div class="mt-4 sm:mt-0 text-right">
    <p class="uppercase font-bold">{{ __('invoices.bill_to') }}</p>
    <p>{!! nl2br(e($invoice->bill_to)) !!}</p>
</div>
