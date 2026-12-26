@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-page">
    <header class="nv-head"><h1 id="nv-services">{{ __('paywarr-theme::overview.places.subscriptions') }}</h1><a class="nv-btn is-quiet" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></header>
    <x-places-under key="subscriptions" />
    @if($services->isEmpty())
    <x-blank :title="__('services.no_services')" />
    @else
    <ul class="nv-subs" aria-labelledby="nv-services">
        @foreach($services as $service)
        @php($row = $record($service))
        <li style="--nv-k: {{ min($loop->index, 8) }}"><a class="nv-sub" data-tone="{{ $row['tone'] }}" href="{{ $row['url'] }}" wire:navigate>
            <x-thumb :src="$row['image']" />
            <span><h2>{{ $row['title'] }}</h2><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></span>
            <span class="nv-sub-to">@if($row['renews'])<b>{{ $row['renews'] }}</b><small>{{ __('services.renews_on') }}</small>@endif</span>
            <span class="nv-sum">{{ $row['price'] }}<small>{{ $row['period'] }}</small></span>
            <x-period :row="$row" />
        </a></li>
        @endforeach
    </ul>
    @endif
    {{ $services->links() }}
</div>
