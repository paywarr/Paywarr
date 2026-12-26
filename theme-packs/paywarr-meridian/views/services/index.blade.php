@php($o = 'paywarr-theme::overview.')
@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php($media = collect((require base_path('themes/paywarr/data/media.php'))()['services'])->keyBy('id'))
@php($rows = collect($services->items())->map(fn ($service) => $record($service) + ['media' => $media[$service->id] ?? null]))
<div class="mr-page">
    <header class="mr-head is-row"><h1>{{ __($o . 'places.subscriptions') }}</h1><a class="mr-button is-ghost" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></header>
    <x-places-under key="subscriptions" />
    @if($rows->isEmpty())
    <x-blank :title="__('services.no_services')" :text="__($o . 'no_services')" />
    @else
    <div class="mr-greeting"><div class="mr-greeting-copy"><x-bodies :$rows :$calendar price /></div><x-sky :$calendar /></div>
    @endif
    {{ $services->links() }}
</div>
