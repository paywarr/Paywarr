@php($total = $this->totalToday())
@php($back = $total->price < 0 && config('settings.credits_on_downgrade', true))
@php($per = fn ($product) => $service->plan->type === 'recurring' ? __('services.price_every_period', [
    'price' => $product->price(null, $service->plan->billing_period, $service->plan->billing_unit, $service->currency_code), 'period' => $service->plan->billing_period > 1 ? $service->plan->billing_period : '',
    'unit' => strtolower(trans_choice(__('services.billing_cycles.' . $service->plan->billing_unit), $service->plan->billing_period))]) : __('services.price_one_time', ['price' => $product->price(null, null, null, $service->currency_code)]))
@php($options = $upgradeProduct->upgradableConfigOptions()->count() > 0)
<x-frame kind="page" :title="__('services.upgrade_service', ['service' => $service->product->name])" :back="[route('services.show', $service), $service->label]">
    <div class="pw-swap">
        @if($step == 1)
        <fieldset class="pw-swap-plans">
            <legend>{{ __('Choose a plan') }}</legend>
            @foreach(collect([$service->product])->concat($service->productUpgrades()) as $product)
            <label class="pw-swap-plan">
                <input type="radio" name="upgrade" value="{{ $product->id }}" wire:model.live="upgrade">
                <span><b>{{ $product->name }}</b>@if($product->id == $service->product_id) <em>{{ __('services.current_plan') }}</em>@endif</span>
                <strong>{{ $per($product) }}</strong>
                <div class="prose dark:prose-invert">{!! $product->description !!}</div>
            </label>
            @endforeach
        </fieldset>
        @else
        <div class="pw-set-form">
            <h2>{{ __('services.upgrade_choose_config') }}</h2>
            @foreach($upgradeProduct->upgradableConfigOptions as $configOption)
            @php($tag = $configOption->children->contains(fn ($value) => !$value->price(billing_period: $service->plan->billing_period, billing_unit: $service->plan->billing_unit)->is_free))
            @php($text = fn ($value) => $value->name . ($tag && ($cost = $value->price(billing_period: $service->plan->billing_period, billing_unit: $service->plan->billing_unit))->available ? ' - ' . $cost : ''))
            <x-form.configoption :config="$configOption" :name="'configOptions.' . $configOption->id" :showPriceTag="$tag" :plan="$service->plan">
                @if($configOption->type == 'select')
                @foreach($configOption->children as $value)<option value="{{ $value->id }}">{{ $text($value) }}</option>@endforeach
                @elseif($configOption->type == 'radio')
                @foreach($configOption->children as $value)
                <label class="flex items-center gap-2"><input type="radio" id="{{ $value->id }}" name="{{ $configOption->id }}" wire:model.live="configOptions.{{ $configOption->id }}" value="{{ $value->id }}"> {{ $text($value) }}</label>
                @endforeach
                @endif
            </x-form.configoption>
            @endforeach
        </div>
        @endif
        <section class="pw-swap-sum" aria-label="{{ __('services.upgrade_summary') }}" aria-live="polite">
            <dl>
                <div><dt>{{ __('services.current_plan') }}</dt><dd>{{ $service->product->name }}</dd></div>
                @if($upgrade != $service->product_id)<div><dt>{{ __('services.new_plan') }}</dt><dd>{{ $upgradeProduct->name }}</dd></div>@endif
                <div class="pw-swap-total"><dt>{{ $back ? __('You get back') : __('services.total_today') }}</dt><dd>{{ $total->price < 0 ? new \App\Classes\Price(['price' => $back ? abs($total->price) : 0, 'currency' => $total->currency]) : $total }}</dd></div>
            </dl>
            @if($back)<p>{{ __('As credit on your account, for your next invoices.') }}</p>@endif
            @if($step == 1 && $options)
            <x-button.primary wire:click="nextStep">{{ __('services.next_step') }}</x-button.primary>
            @else
            <x-button.primary wire:click="doUpgrade" :disabled="$step == 1 && $upgrade == $service->product_id">{{ __('services.upgrade') }}</x-button.primary>
            @if($step == 1 && $upgrade == $service->product_id)<p>{{ __('You have this plan now. Choose another one to change.') }}</p>@endif
            @endif
        </section>
    </div>
</x-frame>
