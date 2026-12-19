@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="bn-page">
    <h1>{{ __('services.services') }}</h1>
    <div class="bn-services">
        @forelse($services as $service)
        @php($row = $record($service))
        <a class="bn-tile" href="{{ $row['url'] }}" wire:navigate data-tone="{{ $row['tone'] }}">
            @if($row['image'])<div class="bn-service-art"><img src="{{ $row['image'] }}" alt=""></div>@else<x-film :nr="$row['product']" />@endif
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
