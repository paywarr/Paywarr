@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="mr-page">
    @include('parts.service.alert')
    @php($calendar = in_array($service->status, ['active', 'suspended'], true) ? (require base_path('themes/paywarr/data/calendar.php'))($service) : null)
    @php($paid = $calendar['rows'][0] ?? null)
    <header class="mr-greeting mr-term">
        <div class="mr-greeting-copy">
            <span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
            <h1>{{ $row['title'] }}</h1>
            <p class="mr-status">{{ trim($row['price'] . ' ' . $row['period']) }}@if($paid)<br><b>{{ $paid['state'] }}</b>@if($paid['then'])<br>{{ $paid['then'] }}@endif @endif</p>
            @if($paid['pay'] ?? null)<a class="mr-button {{ $paid['late'] ? '' : 'is-ghost' }}" href="{{ $paid['pay']['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.calendar.pay', ['amount' => $paid['pay']['amount']]) }}</a>@endif
        </div>
        @if($paid && $paid['bars'])<x-round :$calendar />@endif
    </header>
    <div class="mr-split">
        @if(count($views) > 0)
        <section class="mr-split-main"><h2>{{ __('Your streaming access') }}</h2>@include('parts.service.extension')</section>
        @endif
        <aside class="mr-sheet" aria-labelledby="mr-service-facts">
            <h2 id="mr-service-facts">{{ __('services.product_details') }}</h2>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
