@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="em-page">
    <a class="em-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
    <div class="em-cols">
        <div class="em-col">
            <section class="em-card em-item">
                <div class="em-id"><x-mark class="is-big" :name="$row['title']" :src="$row['image']" :key="$row['product']" /><div><h1>{{ $row['title'] }}</h1><p class="em-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p></div></div>
                @if($row['progress'] !== null && $row['renews'])
                <div class="em-span" style="--em-v: {{ $row['progress'] * 100 }}"><p>{{ Str::ucfirst(trim(trans_choice('paywarr-theme::overview.in_days', $row['days'], ['count' => $row['days']]))) }}</p><i aria-hidden="true"></i><p><small>{{ $row['price'] }} {{ $row['period'] }}</small><small>{{ __('services.renews_on') }} {{ $row['renews'] }}</small></p></div>
                @else
                <p class="em-price"><b>{{ $row['price'] }}</b> <small>{{ $row['period'] }}</small></p>
                @endif
            </section>
            @include('parts.service.alert')
            @if(count($views) > 0)<section class="em-card em-access">@include('parts.service.extension')</section>@endif
        </div>
        <aside class="em-card" aria-labelledby="em-facts">
            <header><h2 id="em-facts">{{ __('services.product_details') }}</h2></header>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
