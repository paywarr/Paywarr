@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php(require base_path('themes/paywarr/data/texts.php'))
@php($o = 'paywarr-theme::overview.')
<div class="jd-page">
    <header class="jd-head"><h1 id="jd-services">{{ __('paywarr-theme::overview.places.subscriptions') }}</h1><a class="jd-btn is-alt" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></header>
    <x-places-under key="subscriptions" />
    @if($services->isEmpty())
    <x-blank :title="__('services.no_services')" />
    @else
    <ul class="jd-rack jd-well" aria-labelledby="jd-services">
        @foreach($services as $service)
        @php($row = $record($service))
        <li><a class="jd-unit jd-rim" href="{{ $row['url'] }}" wire:navigate>
            <x-thumb :src="$row['image']" />
            <span><h2>{{ $row['title'] }}</h2><x-state :tone="$row['tone']" :text="$row['status']" /></span>
            <span class="jd-left">
                @if($row['progress'] !== null)<b>{{ $row['days'] === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $row['days']]) }}</b><i class="jd-gauge" aria-hidden="true" style="--jd-v: {{ round(1 - $row['progress'], 3) }}"></i>@endif
                @if($row['renews'])<small>{{ __('services.renews_on') }} {{ $row['renews'] }}</small>@endif
            </span>
            <span class="jd-sum">{{ $row['price'] }}<small>{{ $row['period'] }}</small></span>
        </a></li>
        @endforeach
    </ul>
    @endif
    {{ $services->links() }}
</div>
