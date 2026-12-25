@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="jd-page">
    <a class="jd-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
    <section class="jd-ident jd-plate jd-rim">
        <div>
            <x-state :tone="$row['tone']" :text="$row['status']" />
            <h1>{{ $row['title'] }}</h1>
            <p>{{ $row['price'] }} {{ $row['period'] }}@if($row['renews'])<br>{{ __('services.renews_on') }} {{ $row['renews'] }}@endif</p>
        </div>
        @if($row['renews'] && $row['progress'] !== null)<x-dial :big="$row['days']" :say="trans_choice('paywarr-theme::overview.days', $row['days'])" :left="$row['days']" :of="max($row['length'], $row['days'], 2)" />@endif
    </section>
    @include('parts.service.alert')
    <div @class(['jd-cols' => count($views) > 0])>
        @if(count($views) > 0)<section class="jd-plate jd-pad jd-access">@include('parts.service.extension')</section>@endif
        <aside class="jd-plate jd-pad jd-facts" aria-labelledby="jd-facts">
            <header class="jd-top"><h2 id="jd-facts">{{ __('services.product_details') }}</h2></header>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
