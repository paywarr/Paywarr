@if ($product->availablePlans()->count() > 1)
    <x-form.select wire:model.live="plan_id" name="plan_id" label="Select a plan">
        @foreach ($product->availablePlans() as $availablePlan)
            <option value="{{ $availablePlan->id }}">
                {{ $availablePlan->name }} -
                {{ $availablePlan->price()->formatted->price }}
                @if ($availablePlan->price()->has_setup_fee)
                    + {{ $availablePlan->price()->formatted->setup_fee }} {{ __('product.setup_fee') }}
                @endif
            </option>
        @endforeach
    </x-form.select>
@endif

@foreach ($product->configOptions as $configOption)
    @php
        $showPriceTag = $configOption->children->filter(fn ($value) => !$value->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->is_free)->count() > 0;
    @endphp
    <x-form.configoption :config="$configOption" :name="'configOptions.' . $configOption->id" :showPriceTag="$showPriceTag" :plan="$plan">
        @if ($configOption->type == 'select')
            @foreach ($configOption->children as $configOptionValue)
                <option value="{{ $configOptionValue->id }}">
                    {{ $configOptionValue->name }}
                    {{ ($showPriceTag && $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->available) ? ' - ' . $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit) : '' }}
                </option>
            @endforeach
        @elseif($configOption->type == 'radio')
            @foreach ($configOption->children as $configOptionValue)
                <div class="flex items-center gap-2">
                    <input type="radio" id="{{ $configOptionValue->id }}" name="{{ $configOption->id }}"
                        wire:model.live="configOptions.{{ $configOption->id }}"
                        value="{{ $configOptionValue->id }}" />
                    <label for="{{ $configOptionValue->id }}">
                        {{ $configOptionValue->name }}
                        {{ ($showPriceTag && $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->available) ? ' - ' . $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit) : '' }}
                    </label>
                </div>
            @endforeach
        @endif
    </x-form.configoption>
@endforeach
@foreach ($this->getCheckoutConfig() as $configOption)
    @php $configOption = (object) $configOption; @endphp
    <x-form.configoption :config="$configOption" :name="'checkoutConfig.' . $configOption->name">
        @if ($configOption->type == 'select')
            @foreach ($configOption->options as $configOptionValue => $configOptionValueName)
                <option value="{{ $configOptionValue }}">
                    {{ $configOptionValueName }}
                </option>
            @endforeach
        @elseif($configOption->type == 'radio')
            @foreach ($configOption->options as $configOptionValue => $configOptionValueName)
                <div class="flex items-center gap-2">
                    <input type="radio" id="{{ $configOptionValue }}" name="{{ $configOption->name }}"
                        wire:model.live="checkoutConfig.{{ $configOption->name }}"
                        value="{{ $configOptionValue }}" />
                    <label for="{{ $configOptionValue }}">
                        {{ $configOptionValueName }}
                    </label>
                </div>
            @endforeach
        @endif
    </x-form.configoption>
@endforeach
{{-- With many choices the summary is far below on a phone: the total follows along until the choices end. --}}
@if (count($product->configOptions) + count($this->getCheckoutConfig()) > 2)
<p class="pw-now" aria-hidden="true"><span>{{ __('product.total_today') }}</span> <b>{{ $total }}</b></p>
@endif
