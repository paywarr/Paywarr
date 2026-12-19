@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="pp-page">
    <header class="pp-head"><h1>{{ __('services.services') }}</h1></header>
    <div class="pp-passes">
        @forelse($services as $service)
        @php($row = $record($service))
        <a class="pp-pass" data-tone="{{ $row['tone'] }}" href="{{ $row['url'] }}" wire:navigate>
            <x-engraving />
            <span class="pp-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
            <strong>{{ $row['title'] }}</strong>
            <span class="pp-pass-foot"><span>{{ $row['price'] }} {{ $row['period'] }}</span>@if($row['renews'])<span>{{ __('services.renews_on') }}: {{ $row['renews'] }}</span>@endif</span>
        </a>
        @empty
        <p class="pp-empty">{{ __('services.no_services') }}</p>
        @endforelse
    </div>
    {{ $services->links() }}
</div>
