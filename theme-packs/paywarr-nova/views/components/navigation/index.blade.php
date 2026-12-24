@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
{{-- The staff's links go behind "More": the bar belongs to the shop. --}}
@php($staff = collect($sections)->firstWhere('key', 'staff'))
@php($more = array_merge($more, ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
@php($first = [['name' => __('navigation.dashboard'), 'url' => route('dashboard'), 'icon' => 'ri-home-5-line', 'active' => request()->routeIs('dashboard')]])
@php($places = [...$first, ['name' => __('services.services'), 'url' => route('services'), 'icon' => 'ri-stack-line', 'active' => request()->routeIs('services*')], ['name' => __('paywarr-theme::overview.plans_title'), 'url' => route('home') . '#subscriptions', 'icon' => 'ri-shopping-bag-3-line', 'active' => request()->routeIs('home', 'category.show', 'products.*', 'cart')], ['name' => __('navigation.invoices'), 'url' => route('invoices'), 'icon' => 'ri-bill-line', 'active' => request()->routeIs('invoices*')], ['name' => __('navigation.tickets'), 'url' => route('tickets'), 'icon' => 'ri-chat-3-line', 'active' => request()->routeIs('tickets*')]])
<header class="nv-header">
    <x-navigation.scope class="nv-nav">
        <div class="nv-brand">@include('parts.nav.brand')</div>
        <nav class="nv-links" aria-label="{{ config('app.name') }}">
            @auth<x-navigation.item :link="$first[0]" />@endauth
            @foreach($topLinks as $link)
            @unless(in_array(rtrim($link['url'] ?? '', '/'), $dashboardUrls, true))<x-navigation.item :link="$link" />@endunless
            @endforeach
            @foreach(collect($sections)->reject(fn ($section) => $section['key'] === 'staff') as $section)
            @foreach($section['links'] as $link)
            @unless(rtrim($link['url'] ?? '', '/') === rtrim(route('dashboard'), '/'))<x-navigation.item :link="$link" />@endunless
            @endforeach
            @endforeach
            <x-navigation.more :links="$more" />
        </nav>
        <div class="nv-me">@include('parts.nav.tools')</div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
</header>
@auth
<nav class="nv-places" aria-label="{{ __('Main pages') }}">
    @foreach($places as $place)
    @continue($place['icon'] === 'ri-chat-3-line' && config('settings.tickets_disabled', false))
    <a href="{{ $place['url'] }}" wire:navigate @if($place['active']) aria-current="page" @endif><x-dynamic-component :component="$place['icon']" aria-hidden="true" /><span>{{ $place['name'] }}</span></a>
    @endforeach
</nav>
@endauth
