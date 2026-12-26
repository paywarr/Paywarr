@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
@php($member = auth()->check())
@php($address = fn ($link) => (string) ($link['url'] ?? $link['children'][0]['url'] ?? ''))
@php($same = fn ($link, string $url) => rtrim($address($link), '/') === rtrim($url, '/'))
@php($staff = collect($sections)->firstWhere('key', 'staff'))
@php($links = collect($sections)->reject(fn ($section) => $section['key'] === 'staff')->flatMap(fn ($section) => $section['links'])->reject(fn ($link) => $address($link) === '' || $same($link, route('dashboard')))->values())
{{-- The rail: the overview, the shop and the links the shop keeps in front. The rest is behind "More". --}}
@php($rail = collect([
    ['name' => __('navigation.dashboard'), 'url' => route('dashboard'), 'icon' => 'ri-home-5-line', 'active' => request()->routeIs('dashboard')],
    ['name' => __('navigation.shop'), 'url' => route('home') . '#subscriptions', 'icon' => 'ri-shopping-bag-3-line', 'active' => request()->routeIs('home', 'category.show', 'products.*', 'cart')],
])->concat($links)->map(fn ($link) => ['active' => ($link['active'] ?? false) || str_starts_with(url()->current(), rtrim($address($link), '/') . '/')] + $link))
@php($extra = collect($topLinks)->flatMap(fn ($link) => empty($link['children']) ? [$link] : $link['children'])->filter(fn ($link) => ($link['condition'] ?? true) && !empty($link['url']) && !in_array(rtrim($link['url'], '/'), [...$dashboardUrls, rtrim(route('home'), '/')], true)))
@php($more = array_merge($more, $extra->all(), ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
@php($here = $member ? ($rail->merge($more)->firstWhere('active', true)['name'] ?? config('app.name')) : '')
@if($member)
<nav class="em-rail" aria-label="{{ __('Main pages') }}">
    <a class="em-logo" href="{{ route('dashboard') }}" aria-label="{{ config('app.name') }}" wire:navigate><x-logo class="h-8" /></a>
    <div class="em-places">
        @foreach($rail as $link)
        <a href="{{ $address($link) }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif><x-dynamic-component :component="$link['icon'] ?? 'ri-arrow-right-line'" aria-hidden="true" /><span>{{ $link['name'] }}</span><x-navigation.count :link="$link" /></a>
        @endforeach
    </div>
    <x-navigation.more :links="$more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()"><x-ri-more-2-line aria-hidden="true" /></x-navigation.more>
</nav>
@endif
<header class="em-header">
    <x-navigation.scope class="em-top em-card">
        <div class="em-brand">@include('parts.nav.brand')</div>
        @if($member)
        <b class="em-here">{{ $here }}</b>
        <x-finder :links="$rail->merge($more)->merge($accountLinks)" />
        @else
        <nav class="em-links" aria-label="{{ __('Main pages') }}">
            @foreach($topLinks as $link)
            @if(empty($link['children']))
            <a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
            @else
            <details class="pw-more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false">
                <summary @if($link['active'] ?? false) data-current @endif><span>{{ $link['name'] }}</span></summary>
                <div>@foreach($link['children'] as $child)<a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>@endforeach</div>
            </details>
            @endif
            @endforeach
        </nav>
        @endif
        <div class="em-tools">@include('parts.nav.tools')</div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
</header>
