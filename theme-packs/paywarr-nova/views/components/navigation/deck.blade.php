{{-- The deck: the member's places, everything else under "More", and the next step from the shop's own records. --}}
@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($o = 'paywarr-theme::overview.')
@php($address = fn ($link) => (string) ($link['url'] ?? $link['children'][0]['url'] ?? ''))
@php($staff = collect($sections)->firstWhere('key', 'staff'))
@php($places = collect([
    ['name' => __('navigation.dashboard'), 'url' => route('dashboard'), 'icon' => 'ri-home-5-line', 'active' => request()->routeIs('dashboard')],
    ['name' => __('navigation.shop'), 'url' => route('home') . '#subscriptions', 'icon' => 'ri-shopping-bag-3-line', 'active' => request()->routeIs('home', 'category.show', 'products.*', 'cart')],
])->concat(collect($sections)->reject(fn ($section) => $section['key'] === 'staff')->flatMap(fn ($section) => $section['links'])->reject(fn ($link) => in_array(rtrim($address($link), '/'), ['', rtrim(route('dashboard'), '/')], true)))
    ->map(fn ($link) => ['active' => ($link['active'] ?? false) || str_starts_with(url()->current(), rtrim($address($link), '/') . '/')] + $link))
@php($extra = collect($topLinks)->flatMap(fn ($link) => empty($link['children']) ? [$link] : $link['children'])->filter(fn ($link) => ($link['condition'] ?? true) && !empty($link['url']) && !in_array(rtrim($link['url'], '/'), [...$dashboardUrls, rtrim(route('home'), '/')], true)))
@php($more = array_merge($more, $extra->all(), ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
@php($paying = request()->routeIs('invoices.show', 'extensions.paywarr-btcpay.*', 'extensions.paywarr-moneropay.*'))
@php($soon = collect($renewals)->firstWhere('renews'))
<div class="nv-deck">
    <nav aria-label="{{ __('Main pages') }}">
        <div class="nv-places">
            @foreach($places as $link)
            <a href="{{ $address($link) }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif><x-dynamic-component :component="$link['icon'] ?? 'ri-arrow-right-line'" aria-hidden="true" /><span>{{ $link['name'] }}</span><x-navigation.count :link="$link" /></a>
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
