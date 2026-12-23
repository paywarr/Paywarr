@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="mr-page">
    <header class="mr-head"><h1>{{ __('services.services') }}</h1></header>
    <div class="mr-passes">
        @forelse($services as $service)
        @php($row = $record($service))
        <a class="mr-pass" data-tone="{{ $row['tone'] }}" href="{{ $row['url'] }}" wire:navigate>
            
            <span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
            <strong>{{ $row['title'] }}</strong>
            <span class="mr-pass-foot"><span>{{ $row['price'] }} {{ $row['period'] }}</span>@if($row['renews'])<span>{{ __('services.renews_on') }}: {{ $row['renews'] }}</span>@endif</span>
        </a>
        @empty
        <p class="mr-empty">{{ __('services.no_services') }}</p>
        @endforelse
    </div>
    {{ $services->links() }}
</div>
