@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="jd-page">
    <a class="jd-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
    <section class="jd-ident jd-plate jd-rim">
        <div class="jd-display"><div>
            <x-state :tone="$row['tone']" :text="$row['status']" />
            <h1>{{ $row['title'] }}</h1>
            <p>{{ $row['price'] }} {{ $row['period'] }}@if($row['renews'])<br>{{ __('services.renews_on') }} {{ $row['renews'] }}@endif</p>
        </div></div>
        @if($row['progress'] !== null && ($row['days'] > 0 || $row['tone'] === 'success'))<x-gauge :left="$row['days']" :of="max($row['length'], $row['days'])" :text="$row['days'] === 1 ? __('paywarr-theme::overview.time.left_one') : __('paywarr-theme::overview.time.left', ['count' => $row['days']])" />@endif
    </section>
    @include('parts.service.alert')
    @if(in_array($service->status, ['active', 'suspended'], true) && ($calendar = (require base_path('themes/paywarr/data/calendar.php'))($service))['rows'][0]['end'] !== null)
    @php($paid = $calendar['rows'][0])
    <section class="jd-plate jd-pad" aria-labelledby="jd-paid">
        <header class="jd-top"><div><h2 id="jd-paid">{{ $paid['state'] }}</h2><p class="jd-mut">{{ $paid['then'] }}</p></div>@if($paid['pay'])<a class="jd-btn {{ $paid['late'] ? '' : 'is-alt' }}" href="{{ $paid['pay']['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.calendar.pay', ['amount' => $paid['pay']['amount']]) }}</a>@endif</header>
        <x-fader :$calendar />
    </section>
    @endif
    <div @class(['jd-cols' => count($views) > 0])>
        @if(count($views) > 0)<section class="jd-plate jd-pad jd-access">@include('parts.service.extension')</section>@endif
        <aside class="jd-plate jd-pad jd-facts" aria-labelledby="jd-facts">
            <header class="jd-top"><h2 id="jd-facts">{{ __('services.product_details') }}</h2></header>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
