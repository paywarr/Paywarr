@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="pp-page">
    @include('parts.service.alert')
    <header class="pp-head"><span class="pp-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><h1>{{ $service->product->name }}</h1></header>
    <div class="pp-split">
        @if(count($views) > 0)
        <section class="pp-split-main"><h2>{{ __('Your streaming access') }}</h2>@include('parts.service.extension')</section>
        @endif
        <aside class="pp-sheet">
            <h2>{{ __('services.product_details') }}</h2>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
