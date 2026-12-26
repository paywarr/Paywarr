@props(['as'])
{{-- The member's places: words in the bar, or a dock on a phone. What there is no room for is under "More" and in the menu. --}}
@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
@php($due = (require base_path('themes/paywarr/data/overview.php'))()['nextDue'])
@php($to = fn (array $link): string => rtrim((string) ($link['url'] ?? $link['children'][0]['url'] ?? ''), '/'))
@php($home = rtrim(route('dashboard'), '/'))
@php($staff = collect($sections)->firstWhere('key', 'staff'))
@php($places = collect($sections)->reject(fn ($section) => $section['key'] === 'staff')->pluck('links')->flatten(1)->filter(fn ($link) => !in_array($to($link), ['', $home], true))
    ->prepend(['name' => __('navigation.shop'), 'url' => route('home') . '#subscriptions', 'icon' => 'ri-store-2-line', 'active' => request()->routeIs('home', 'category.show', 'products.*', 'cart')])
    ->prepend(['name' => __('navigation.home') === 'navigation.home' ? __('navigation.dashboard') : __('navigation.home'), 'url' => route('dashboard'), 'icon' => 'ri-home-5-line', 'active' => request()->routeIs('dashboard')])
    ->map(fn ($link) => ['to' => $link['url'] ?? $to($link), 'active' => ($link['active'] ?? false) || str_starts_with(url()->current() . '/', $to($link) . '/')] + $link)->values())
@if($as === 'dock')
<nav class="cr-tabs" aria-label="{{ __('Main pages') }}">
    @foreach($places->take(5) as $place)
    <a href="{{ $place['to'] }}" @if($place['spa'] ?? true) wire:navigate @endif @if($place['active']) aria-current="page" @endif>
        <x-dynamic-component :component="$place['icon'] ?? 'ri-arrow-right-s-line'" aria-hidden="true" /><span>{{ $place['name'] }}</span>
        @if($due && $to($place) === rtrim(route('invoices'), '/'))<em><span class="sr-only">{{ __('paywarr-theme::overview.outstanding') }}</span></em>@endif
        <x-navigation.count :link="$place" />
    </a>
    @endforeach
</nav>
@else
@php($known = [$home, rtrim(route('home'), '/'), ...$dashboardUrls])
@php($more = $places->slice(5)->map(fn ($place) => ['name' => $place['name'], 'url' => $place['to'], 'spa' => $place['spa'] ?? true, 'active' => $place['active'], 'count' => $place['count'] ?? 0, 'count_says' => $place['count_says'] ?? null])
    ->concat($more)
    ->concat(collect($topLinks)->flatMap(fn ($link) => $link['children'] ?? [] ?: [$link])->filter(fn ($link) => !empty($link['url']) && ($link['condition'] ?? true) && !in_array(rtrim($link['url'], '/'), $known, true)))
    ->when($staff['staffPanel'] ?? false, fn ($links) => $links->push(['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]))
    ->concat(collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))))
<nav class="cr-words" aria-label="{{ __('Main pages') }}">
    @foreach($places->take(5) as $place)<a href="{{ $place['to'] }}" @if($place['spa'] ?? true) wire:navigate @endif @if($place['active']) aria-current="page" @endif>{{ $place['name'] }}<x-navigation.count :link="$place" /></a>@endforeach
    <x-navigation.more :links="$more->values()->all()" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()" />
</nav>
@endif
