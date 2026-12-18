@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="bn-page">
    @include('parts.service.alert')
    <div class="bn-service">
        <header class="bn-tile is-blue"><h1>{{ $service->product->name }}</h1><span class="bn-tag">{{ $row['status'] }}</span></header>
        <div class="bn-tile bn-service-facts">@include('parts.service.facts')</div>
        @if(count($views) > 0)<div class="bn-tile bn-service-access">@include('parts.service.extension')</div>@endif
        @if($service->cancellable || $service->upgradable || count($buttons) > 0)<div class="bn-tile bn-service-do"><h2>{{ __('services.actions') }}</h2>@include('parts.service.actions')</div>@endif
    </div>
</div>
