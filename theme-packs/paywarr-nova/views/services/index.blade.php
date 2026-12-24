@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-wrap">
    <header class="nv-head"><div><h1>{{ __('services.services') }}</h1></div><a class="nv-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></header>
    @if($services->isEmpty())
    <div class="nv-blank"><x-picture key="snow" /><div><h2>{{ __('services.no_services') }}</h2></div></div>
    @else
    <div class="nv-sec nv-wide">
        @foreach($services as $service)
        @php($row = $record($service))
        <a class="nv-card is-row" href="{{ $row['url'] }}" wire:navigate style="--nv-k: {{ min($loop->index, 8) }}">
            <x-picture :src="$row['image']" :key="$row['product']" />
            <span class="nv-tx"><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><h2>{{ $row['title'] }}</h2><span class="nv-say">{{ $row['price'] }} {{ $row['period'] }}</span>@if($row['renews'])<span class="nv-say">{{ __('services.renews_on') }}: {{ $row['renews'] }}</span>@endif</span>
        </a>
        @endforeach
    </div>
    @endif
    {{ $services->links() }}
</div>
