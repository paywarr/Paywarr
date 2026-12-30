@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
@php($mine = collect((require base_path('themes/paywarr/data/media.php'))())->only('services', 'links'))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="cr-wrap cr-page">
    <header class="cr-page-h"><h1>{{ __('paywarr-theme::overview.places.subscriptions') }}</h1><a class="cr-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></header>
    <x-places-under key="subscriptions" />
    @forelse($services as $service)
    @php($row = $record($service) + ['media' => collect($mine['services'])->firstWhere('id', $service->id)])
    <details class="cr-svc cr-pane" @if($loop->first) open @endif>
        <summary>
            <i class="cr-led" data-tone="{{ $row['tone'] }}" aria-hidden="true"></i>
            <h2 class="cr-nm">{{ $row['title'] }}<small>{{ collect($row['media']['servers'] ?? [])->pluck('name')->prepend($row['status'])->implode(', ') }}</small></h2>
            <span class="cr-lf">@if($row['progress'] !== null && ($row['days'] > 0 || $row['tone'] === 'success'))<x-left :$row /><x-days :$row :most="12" />@endif</span>
            <i class="cr-cv" aria-hidden="true"></i>
        </summary>
        <div class="cr-svc-in">
            <div class="cr-well"><x-thumb :src="$row['image']" /><x-bays :$row /></div>
            <div class="cr-acts">
                <x-ways-in :$row />
                @if($row['media'] && $row['media']['servers'])
                @foreach(array_intersect_key($mine['links'], ['devices' => 1, 'requests' => 1, 'report' => 1]) as $link)<a class="cr-act" href="{{ $link[1] }}">{{ $link[0] }}<x-ri-arrow-right-s-line aria-hidden="true" /></a>@endforeach
                @endif
            </div>
        </div>
    </details>
    @empty
    <x-blank :title="__('services.no_services')" :text="__('paywarr-theme::overview.no_services')" />
    @endforelse
    {{ $services->links() }}
</div>
