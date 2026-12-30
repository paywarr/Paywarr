@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="em-page">
    <a class="em-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
    @php($calendar = in_array($service->status, ['active', 'suspended'], true) ? (require base_path('themes/paywarr/data/calendar.php'))($service) : null)
    @php($paid = $calendar['rows'][0] ?? null)
    <section @class(['em-carry', 'is-open', 'is-off' => $row['tone'] !== 'success'])>
        <header><h1>{{ $row['title'] }}</h1><span>{{ $row['status'] }}</span></header>
        <p>{{ $row['price'] }} {{ $row['period'] }}</p>
        @if($paid && $paid['end'] !== null)
        <p><b>{{ $paid['state'] }}.</b> {{ $paid['then'] }}</p>
        <x-punched :$calendar />
        @if($paid['pay'])<p class="em-carry-to"><a class="em-btn {{ $paid['late'] ? '' : 'is-quiet' }}" href="{{ $paid['pay']['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.calendar.pay', ['amount' => $paid['pay']['amount']]) }}</a></p>@endif
        @endif
    </section>
    <div class="em-cols">
        <div class="em-col">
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
