{{-- The rack: the service in front, the others as slabs under it. Radio fields bring one forward, so it works without a script. --}}
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
@php($o = 'paywarr-theme::overview.')
@if($mine->isEmpty())
<div class="cr-new">
    <x-blank :title="__('services.no_services')" :text="__($o . 'hero_text')"><a class="cr-btn cr-go" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
    <x-next />
</div>
@else
<section class="cr-rack" @if($mine->count() > 1) role="radiogroup" @endif aria-label="{{ __('services.services') }}">
    @foreach($mine->take(4) as $row)
    <div class="cr-box" style="--cr-k: {{ $loop->index }}">
        @if($mine->count() > 1)
        <div class="cr-slot">
            <label><input type="radio" name="cr-rack" autocomplete="off" @checked($loop->first)><i class="cr-led" data-tone="{{ $row['tone'] }}" aria-hidden="true"></i><span class="cr-nm"><b>{{ $row['title'] }}</b><small>{{ collect($row['media']['servers'] ?? [])->pluck('name')->prepend($row['status'])->implode(', ') }}</small></span></label>
            <span class="cr-lf">@if($row['progress'] !== null && ($row['days'] > 0 || $row['tone'] === 'success'))<x-left :$row /><x-days :$row :most="12" />@endif</span>
            <x-ways-in :$row />
        </div>
        @endif
        <x-unit :$row />
    </div>
    @endforeach
</section>
@if($mine->count() > 4)<a class="cr-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ({{ $mine->count() }})</a>@endif
@endif
