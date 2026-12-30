<div class="mt-2 hub-fact-list">
    @include('services.partials.label')
    <div class="flex items-center text-base">
        <span class="mr-2">{{ __('services.price') }}:</span>
        <span class="text-base/50">{{ $service->formattedPrice }}</span>
    </div>
    @if($service->plan->type == 'recurring')
    <div class="flex items-center text-base">
        <span class="mr-2">{{ __('services.billing_cycle') }}:</span>
        <span class="text-base/50">{{ __('services.every_period', [
            'period' => $service->plan->billing_period > 1 ? $service->plan->billing_period : '',
            'unit' => trans_choice(__('services.billing_cycles.' . $service->plan->billing_unit),
            $service->plan->billing_period)
            ])
            }}</span>
    </div>
    @if($service->expires_at)
    <div class="flex items-center text-base">
        <span class="mr-2">{{ __('services.renews_on') }}:</span>
        <span class="text-base/50">
            {{ $service->expires_at->format('M d, Y') }}
        </span>
    </div>
    @endif
    @endif
    <div class="flex items-center text-base">
        <span class="mr-2">{{ __('services.status') }}:</span>
        @if($service->cancellation && $service->status == 'active')
        <span class="font-semibold text-orange-500">
            {{ __('services.statuses.cancellation_pending') }}
        </span>
        @else
        <span
            class="font-semibold @if ($service->status == 'active') text-green-500 @elseif($service->status == 'cancelled') text-red-500  @else text-orange-500 @endif">
            {{ __('services.statuses.' . $service->status) }}
        </span>
        @endif
    </div>
    @include('services.partials.billing-agreement')
    <br>
    @foreach ($fields as $field)
    <div class="flex items-center text-base">
        <span class="mr-2">{{ $field['label'] }}:</span>
        <span class="text-base/50">{{ $field['text'] }}</span>
    </div>
    @endforeach
</div>
