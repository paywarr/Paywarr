@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-page">
    <a class="nv-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
    <header class="nv-head"><div><h1>{{ $row['title'] }}</h1><p>{{ $row['price'] }} {{ $row['period'] }}</p></div><p class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p></header>
    @include('parts.service.alert')
    @php($calendar = in_array($service->status, ['active', 'suspended'], true) ? (require base_path('themes/paywarr/data/calendar.php'))($service) : null)
    @php($paid = $calendar['rows'][0] ?? null)
    @if($paid && $paid['bars'])
    @php($per = 100 / $calendar['days'])
    <section class="nv-pane nv-paid" aria-labelledby="nv-paid">
        <header><div><h2 id="nv-paid">{{ $paid['state'] }}</h2><p class="nv-mut">{{ $paid['then'] }}</p></div>@if($paid['pay'])<a class="nv-btn {{ $paid['late'] ? '' : 'is-quiet' }}" href="{{ $paid['pay']['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.calendar.pay', ['amount' => $paid['pay']['amount']]) }}</a>@endif</header>
        <x-scrub :label="$paid['name']" :says="$calendar['says']" :at="$calendar['today']"><x-flow class="is-big" :bars="$paid['bars']" :end="($paid['end'] + $calendar['today']) * $per" :span="max(1, $paid['len'] ?: $calendar['days']) * $per" /></x-scrub>
    </section>
    @endif
    <div @class(['nv-cols' => count($views) > 0])>
        @if(count($views) > 0)<section class="nv-pane nv-access">@include('parts.service.extension')</section>@endif
        <aside class="nv-pane nv-facts" aria-labelledby="nv-facts">
            <header><h2 id="nv-facts">{{ __('services.product_details') }}</h2></header>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
