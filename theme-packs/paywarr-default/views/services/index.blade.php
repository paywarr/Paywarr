@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
{{-- The calendar has the running ones already: the list is only the rest. --}}
@php($rest = $calendar['rest']($services->items()))
<div class="pd-page">
    <header class="pd-head"><h1>{{ __('paywarr-theme::overview.places.subscriptions') }}</h1><a class="pd-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></header>
    <x-places-under key="subscriptions" />
    @include('dashboard.calendar')
    @if($rest->isNotEmpty() || !$calendar['rows'])
    <section class="pd-card pd-part" aria-label="{{ __('services.services') }}">
        <ul class="pd-rows">
            @forelse($rest as $service)
            @php($row = $record($service))
            <li><a class="pd-row-link" href="{{ $row['url'] }}" wire:navigate><x-tile :src="$row['image']" /><span class="pd-grow"><b>{{ $row['title'] }}</b><small>{{ $row['price'] }} {{ $row['period'] }}@if($row['renews']). {{ __('services.renews_on') }}: {{ $row['renews'] }}@endif</small></span><span class="pd-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></a></li>
            @empty
            <li class="pd-soft">{{ __('services.no_services') }}</li>
            @endforelse
        </ul>
    </section>
    @endif
    {{ $services->links() }}
</div>
