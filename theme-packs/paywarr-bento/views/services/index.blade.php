@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="bn-page">
    <h1>{{ __('services.services') }}</h1>
    <div class="bn-services">
        @forelse($services as $service)
        @php($row = $record($service))
        <a class="bn-tile" href="{{ $row['url'] }}" wire:navigate data-tone="{{ $row['tone'] }}">
            <div class="bn-service-art">@if($row['image'])<img src="{{ $row['image'] }}" alt="">@else<x-ri-play-fill aria-hidden="true" />@endif</div>
            <h2>{{ $row['title'] }}</h2>
            <p>{{ $row['price'] }} {{ $row['period'] }}</p>
            <span class="bn-state">{{ $row['status'] }}</span>
            @if($row['renews'])<small>{{ __('services.renews_on') }} {{ $row['renews'] }}</small>@endif
        </a>
        @empty
        <div class="bn-tile bn-none"><h2>{{ __('services.no_services') }}</h2></div>
        @endforelse
    </div>
    {{ $services->links() }}
</div>
