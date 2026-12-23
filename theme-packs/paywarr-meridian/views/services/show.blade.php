@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="mr-page">
    @include('parts.service.alert')
    <header class="mr-head"><span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><h1>{{ $service->product->name }}</h1></header>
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
