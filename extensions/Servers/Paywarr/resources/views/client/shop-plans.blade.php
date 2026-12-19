<div class="pw-buy-plans">
    @foreach($product->plans as $plan)
        @php($price = $plan->price($currency))
        @continue(!$price->available || $price->is_free || $price->price <= 0)
        <div data-buy-plan="{{ $plan->id }}">
            <span>{{ $plan->name }}</span>
            <strong>{{ $price->formatted->price }}</strong>
            <small>{{ $plan->type === 'recurring' ? '/ ' . $plan->billing_period . ' ' . trans_choice('services.billing_cycles.' . $plan->billing_unit, $plan->billing_period) : $copy['buy_plan_once'] }}</small>
            @if($price->has_setup_fee)<small>+ {{ $price->formatted->setup_fee }} {{ __('product.setup_fee') }}</small>@endif
        </div>
    @endforeach
</div>
