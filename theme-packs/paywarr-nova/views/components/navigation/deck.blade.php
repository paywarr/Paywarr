{{-- The deck: the member's places, everything else under "More", and the next step from the shop's own records. --}}
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($o = 'paywarr-theme::overview.')
@php($more = array_merge($rest, ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
@php($paying = request()->routeIs('invoices.show', 'extensions.paywarr-btcpay.*', 'extensions.paywarr-moneropay.*'))
@php($soon = collect($renewals)->firstWhere('renews'))
<div class="nv-deck">
    <nav aria-label="{{ __('Main pages') }}">
        <div class="nv-places" data-pw-places>
            @foreach($places as $link)
            <a href="{{ $link['url'] }}" @if(!empty($link['screens'])) data-screens="{{ implode(' ', $link['screens']) }}" @endif @if($link['spa']) wire:navigate @endif @if($link['active']) aria-current="page" @endif><x-dynamic-component :component="$link['icon']" aria-hidden="true" /><span>{{ $link['name'] }}</span><x-navigation.count :link="$link" /></a>
            @endforeach
        </div>
        <x-navigation.more :links="$more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()"><x-ri-more-2-line aria-hidden="true" /></x-navigation.more>
    </nav>
    @if($nextDue)
    <div class="nv-next is-due" data-nv-next="{{ $nextDue['url'] }}">
        <p><b>{{ $nextDue['title'] }}</b><small>{{ $nextDue['total'] }}@if($nextDue['due']), {{ __('invoices.due_date') }} {{ $nextDue['due'] }}@endif</small></p>
        @unless($paying)<a class="nv-btn is-small" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a>@endunless
    </div>
    @elseif($soon)
    <div class="nv-next" style="--nv-v: {{ $soon['progress'] ?? 0 }}">
        <p><b>{{ $soon['title'] }}</b><small>{{ __($o . 'time.due', ['date' => $soon['renews']]) }}</small></p>
        <a class="nv-btn is-small is-quiet" href="{{ $soon['url'] }}" wire:navigate>{{ __('Manage') }}<span class="sr-only"> {{ $soon['title'] }}</span></a>
    </div>
    @elseif(!$renewals)
    <div class="nv-next">
        <p><b>{{ __($o . 'plans_title') }}</b><small>{{ __($o . 'no_renewal') }}</small></p>
        <a class="nv-btn is-small" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a>
    </div>
    @endif
</div>
