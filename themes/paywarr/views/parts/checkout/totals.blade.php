@if ($total->total_tax > 0)
    <div class="font-semibold flex justify-between">
        <h4>{{ __('invoices.subtotal') }}:</h4> {{ $total->format($total->subtotal) }}
    </div>
    <div class="font-semibold flex justify-between">
        <h4>{{ \App\Classes\Settings::tax()->name }} ({{ \App\Classes\Settings::tax()->rate }}%):</h4> {{ $total->formatted->total_tax }}
    </div>
@endif
<div class="text-lg font-semibold flex justify-between">
    <h4>{{ __('product.total_today') }}:</h4> {{ $total }}
</div>
{{-- What comes later is said before the first payment, also when it is the same amount. --}}
@if ($plan->type == 'recurring' && $total->price > 0)
    <div class="text- font-semibold flex justify-between ">
        <h4>{{ __('product.then_after_x', ['time' => $plan->billing_period . ' ' . trans_choice(__('services.billing_cycles.' . $plan->billing_unit), $plan->billing_period)]) }}:
        </h4> {{ $total->format($total->price) }}
    </div>
@endif
