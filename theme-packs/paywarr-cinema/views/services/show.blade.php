@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="cn-title">
    <section class="cn-hero is-short">
        <x-scene :image="$row['image']" />
        <div class="cn-hero-text"><h1>{{ $service->product->name }}</h1><p class="cn-hero-line" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p></div>
    </section>
    <div class="cn-wide">
        @include('parts.service.alert')
        @if(count($views) > 0)<section class="cn-block">@include('parts.service.extension')</section>@endif
        <section class="cn-block cn-specs">
            <h2>{{ __('services.product_details') }}</h2>
            <div>@include('parts.service.facts')</div>
            <div>@include('parts.service.actions')</div>
        </section>
    </div>
</div>
