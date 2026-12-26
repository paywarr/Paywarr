@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))($service))
@php($row = $calendar['rows'][0])
@php($c = 'paywarr-theme::overview.calendar.')
<div class="pd-page">
    @include('parts.service.alert')
    <header class="pd-sub-head"><x-tile big :src="$row['image']" /><div><h1>{{ $row['title'] }}</h1><p class="pd-soft">{{ $service->product->name }}. {{ $row['price'] }} {{ $row['period'] }}</p></div><span class="pd-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></header>
    @if(in_array($service->status, ['active', 'suspended'], true))
    <section class="pd-card pd-paid" @if($row['late']) data-late @endif aria-labelledby="pd-state">
        <header><div><h2 id="pd-state">{{ $row['state'] }}</h2><p class="pd-soft">@if($row['end'] !== null && !$row['late']){{ trans_choice($c . 'days_left', $row['end'], ['count' => $row['end']]) }}. @endif{{ $row['then'] }}</p></div>
        @if($row['pay'])<a class="pd-btn {{ $row['late'] ? 'is-main' : '' }}" href="{{ $row['pay']['url'] }}" wire:navigate>{{ __($c . 'pay', ['amount' => $row['pay']['amount']]) }}</a>@endif</header>
        <x-days :calendar="$calendar" />
    </section>
    @endif
    <div class="pd-two pd-part">
        @if(count($views) > 0)
        <section class="pd-card pd-ext">@include('parts.service.extension')</section>
        @endif
        <aside class="pd-card pd-native" aria-labelledby="pd-facts">
            <h2 id="pd-facts">{{ __('services.product_details') }}</h2>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
