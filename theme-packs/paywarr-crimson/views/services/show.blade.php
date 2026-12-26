@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php($row['media'] = collect((require base_path('themes/paywarr/data/media.php'))()['services'])->firstWhere('id', $service->id))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="cr-wrap cr-page">
    <x-back :href="route('services')">{{ __('services.services') }}</x-back>
    @php($calendar = in_array($service->status, ['active', 'suspended'], true) ? (require base_path('themes/paywarr/data/calendar.php'))($service) : null)
    @php($paid = $calendar['rows'][0] ?? null)
    @php($wall = $paid && $paid['end'] !== null && count($calendar['says']) <= 100)
    <x-unit :$row tag="h1" :manage="false" :period="!$wall" class="cr-thread" />
    @include('parts.service.alert')
    @if($paid && $paid['end'] !== null)
    <section class="cr-pane cr-pad cr-paid" aria-labelledby="cr-state">
        <div><h2 id="cr-state">{{ $paid['state'] }}</h2><p class="cr-soft">{{ $paid['then'] }}</p>
        @if($paid['pay'])<a class="cr-btn {{ $paid['late'] ? 'cr-go' : '' }}" href="{{ $paid['pay']['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.calendar.pay', ['amount' => $paid['pay']['amount']]) }}</a>@endif</div>
        @if($wall)<x-wall :$calendar />@endif
    </section>
    @endif
    <div class="cr-svc-one">
        @if(count($views) > 0)
        <section class="cr-pane cr-pad cr-ext">@include('parts.service.extension')</section>
        @endif
        <section class="cr-pane cr-pad cr-side" aria-labelledby="cr-facts">
            <h2 class="cr-h" id="cr-facts">{{ __('services.product_details') }}</h2>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)
            @include('parts.service.actions')
            @endif
        </section>
    </div>
</div>
