{{-- Every service as a slab: how many days are left, what it is, and the way in. --}}
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
@php($o = 'paywarr-theme::overview.')
@if($mine->isEmpty())
<div class="cr-new">
    <x-blank :title="__('services.no_services')" :text="__($o . 'hero_text')"><a class="cr-btn cr-go" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
    <x-next />
</div>
@else
<section class="cr-slabs" aria-label="{{ __('services.services') }}">
    @foreach($mine->take(6) as $row)
    @php($counts = $row['progress'] !== null && ($row['days'] > 0 || $row['tone'] === 'success'))
    <article @class(['cr-pane cr-slab', 'cr-soon' => $counts && $row['days'] <= 7])>
        <header>
            <div><h2><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></h2><p><i class="cr-led" data-tone="{{ $row['tone'] }}" aria-hidden="true"></i>{{ collect($row['media']['servers'] ?? [])->pluck('name')->prepend($row['status'])->implode(', ') }}</p></div>
            @if($counts)<p class="cr-count"><b class="cr-num">{{ $row['days'] }}</b> {{ trans_choice($o . 'days', $row['days']) }}</p>@endif
        </header>
        @if($counts)<x-days :$row />@endif
        <p class="cr-soft">{{ implode(', ', array_filter([$row['renews'] ? __($o . 'time.due', ['date' => $row['renews']]) : '', trim($row['price'] . ' ' . $row['period'])])) }}</p>
        <div class="cr-row"><x-ways-in :$row /></div>
    </article>
    @endforeach
</section>
@if($mine->count() > 6)<a class="cr-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ({{ $mine->count() }})</a>@endif
@endif
