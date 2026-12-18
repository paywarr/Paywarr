@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="cn-page">
    <h1>{{ __('services.services') }}</h1>
    @forelse($services as $service)
    @php($row = $record($service))
    <a class="cn-ticket" href="{{ $row['url'] }}" wire:navigate>
        @if($row['image'])<img src="{{ $row['image'] }}" alt="">@endif
        <div class="cn-ticket-main"><h2>{{ $row['title'] }}</h2><p>{{ $row['price'] }} {{ $row['period'] }}</p></div>
        <div class="cn-ticket-end"><strong data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</strong>@if($row['renews'])<span>{{ __('services.renews_on') }}<br>{{ $row['renews'] }}</span>@endif</div>
    </a>
    @empty
    <p class="cn-nothing">{{ __('services.no_services') }}</p>
    @endforelse
    {{ $services->links() }}
</div>
