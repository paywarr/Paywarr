@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<article class="sx-show">
    <header class="sx-show-head">
        <x-backdrop :image="$row['image']" :still="$row['product']" />
        <p class="sx-eyebrow" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p>
        <h1>{{ $service->product->name }}</h1>
        <p class="sx-facts"><b>{{ $row['price'] }}</b><span>{{ $row['period'] }}</span>@if($row['renews'])<span>{{ __('services.renews_on') }} {{ $row['renews'] }}</span>@endif</p>
    </header>
    @include('parts.service.alert')
    @if(count($views) > 0)<section class="sx-panel">@include('parts.service.extension')</section>@endif
    <section class="sx-panel sx-split">
        <div><h2>{{ __('services.product_details') }}</h2>@include('parts.service.facts')</div>
        <div class="sx-actions">@include('parts.service.actions')</div>
    </section>
</article>
