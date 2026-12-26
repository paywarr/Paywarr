@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="em-page">
    <header class="em-head"><h1>{{ __('paywarr-theme::overview.places.subscriptions') }}</h1><a class="em-btn is-quiet" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></header>
    <x-places-under key="subscriptions" />
    @if($services->isEmpty())
    <x-blank :title="__('services.no_services')" />
    @else
    <div class="em-subs is-page">@foreach($services as $service)<x-pass :row="$record($service)" :level="2" style="--em-k: {{ min($loop->index, 8) }}" />@endforeach</div>
    @endif
    {{ $services->links() }}
</div>
