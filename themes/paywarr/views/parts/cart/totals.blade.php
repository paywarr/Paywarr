<div class="font-semibold flex justify-between">
    <h4>{{ __('invoices.subtotal') }}:</h4> {{ $total->format($total->subtotal) }}
</div>
@if ($total->tax > 0)
<div class="font-semibold flex justify-between">
    <h4>{{ \App\Classes\Settings::tax()->name }} ({{ \App\Classes\Settings::tax()->rate }}%):</h4> {{ $total->format($total->tax) }}
</div>
@endif
<div class="text-lg font-semibold flex justify-between mt-1">
    <h4>{{ __('invoices.total') }}:</h4> {{ $total->format($total->total) }}
</div>
