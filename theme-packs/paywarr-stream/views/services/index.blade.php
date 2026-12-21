@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="sx-plain">
    <h1>{{ __('services.services') }}</h1>
    <div class="sx-episodes">
        @forelse($services as $service)
        @php($row = $record($service))
        <a class="sx-episode" href="{{ $row['url'] }}" wire:navigate>
            <span class="sx-episode-art">@if($row['image'])<img src="{{ $row['image'] }}" alt="" loading="lazy">@else<x-still :nr="$row['product']" />@endif<em data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</em></span>
            <b>{{ $row['title'] }}</b>
            <small>{{ $row['price'] }} {{ $row['period'] }}@if($row['renews']) · {{ __('services.renews_on') }} {{ $row['renews'] }}@endif</small>
        </a>
        @empty
        <p class="sx-empty">{{ __('services.no_services') }}</p>
        @endforelse
    </div>
    {{ $services->links() }}
</div>
