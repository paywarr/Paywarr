<div class="hub hub-page hub-services-show">
    @include('parts.service.alert')
    <header class="hub-service-heading"><span class="hub-product-icon" aria-hidden="true">▶</span><div><span class="hub-eyebrow">{{ app()->getLocale() === 'da' ? 'Mit abonnement' : 'My subscription' }}</span><h1>{{ $service->product->name }}</h1></div><span class="hub-service-badge" data-status="{{ $service->cancellation && $service->status === 'active' ? 'cancellation_pending' : $service->status }}">{{ __('services.statuses.' . ($service->cancellation && $service->status === 'active' ? 'cancellation_pending' : $service->status)) }}</span></header>
    <div class="hub-service-layout">
    <div class="hub-tile hub-detail hub-service-meta p-6 mt-2">
        <div class="flex flex-col md:flex-row justify-between">
            <h2 class="text-xl font-semibold">{{ __('services.services') }}</h2>
        </div>
        <div class="hub-service-facts">
            <div>
                <h4 class="text-lg font-semibold">{{ __('services.product_details') }}:</h4>
                @include('parts.service.facts')
            </div>
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)
            <div>
                <h4 class="text-lg font-semibold">{{ __('services.actions') }}:</h4>
                @include('parts.service.actions')
            </div>
            @endif
        </div>
    </div>

    @if (count($views) > 0)
    <section class="hub-tile hub-extension-panel"><header><span class="hub-eyebrow">{{ app()->getLocale() === 'da' ? 'Kom godt i gang' : 'Get started' }}</span><h2>{{ app()->getLocale() === 'da' ? 'Din streamingadgang' : 'Your streaming access' }}</h2></header>
        @include('parts.service.extension')
    </section>
    @endif
    </div>
</div>
