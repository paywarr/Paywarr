@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="nv-service">
    <section class="nv-hero nv-detail">
        <div class="nv-scene"><x-picture :src="$row['image']" :key="$row['product']" :lazy="false" /><i class="nv-beam"></i></div>
        <div class="nv-wrap">
            <a class="nv-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
            <p class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p>
            <h1>{{ $row['title'] }}</h1>
            <p class="nv-lead">{{ $row['price'] }} {{ $row['period'] }}@if($row['renews']). {{ __('services.renews_on') }} {{ $row['renews'] }}@endif</p>
        </div>
    </section>
    <div class="nv-wrap">
        @include('parts.service.alert')
        <div class="nv-cols {{ count($views) > 0 ? 'is-side' : 'is-one' }}">
            @if(count($views) > 0)<section class="nv-pane nv-access">@include('parts.service.extension')</section>@endif
            <aside class="nv-pane" aria-labelledby="nv-facts">
                <header><h2 id="nv-facts">{{ __('services.product_details') }}</h2></header>
                @include('parts.service.facts')
                @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
            </aside>
        </div>
    </div>
</div>
