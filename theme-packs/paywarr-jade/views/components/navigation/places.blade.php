@props(['as'])
{{-- The member's places: in the guide each with what is behind it, on a phone as a bar. Everything else is under "More" and in the menu. --}}
@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($tickets = $as === 'guide' ? (require base_path('themes/paywarr/data/dashboard.php'))()['tickets'] : 0)
@php($o = 'paywarr-theme::overview.')
@php($address = fn ($link) => rtrim((string) ($link['url'] ?? $link['children'][0]['url'] ?? ''), '/'))
@php($staff = collect($sections)->firstWhere('key', 'staff'))
@php($next = collect($renewals)->firstWhere('renews'))
@php($behind = [
    rtrim(route('dashboard'), '/') => $next ? [$next['title'], __($o . 'time.due', ['date' => $next['renews']])] : [__($o . 'no_renewal'), ''],
    rtrim(route('services'), '/') => [$activeCount . ' ' . Str::lower(__('dashboard.active_services')), collect($renewals)->pluck('title')->take(3)->implode(', ')],
    rtrim(route('invoices'), '/') => $nextDue ? [$nextDue['total'], __('invoices.due_date') . ' ' . $nextDue['due']] : [__($o . 'nothing_due'), ''],
    rtrim(route('tickets'), '/') => [$tickets ? trans_choice($o . 'waiting', $tickets, ['count' => $tickets]) : __('ticket.create_ticket'), ''],
])
@php($places = collect([
    ['name' => __('navigation.dashboard'), 'url' => route('dashboard'), 'icon' => 'ri-dashboard-horizontal-line', 'active' => request()->routeIs('dashboard')],
    ['name' => __('navigation.shop'), 'url' => route('home') . '#subscriptions', 'icon' => 'ri-shopping-bag-3-line', 'active' => request()->routeIs('home', 'category.show', 'products.*', 'cart'), 'say' => [__($o . 'plans_title'), __($o . 'explore')]],
])->concat(collect($sections)->reject(fn ($section) => $section['key'] === 'staff')->flatMap(fn ($section) => $section['links'])->reject(fn ($link) => in_array($address($link), ['', rtrim(route('dashboard'), '/')], true)))
    ->map(fn ($link) => ['active' => ($link['active'] ?? false) || str_starts_with(url()->current(), $address($link) . '/')] + $link + ['say' => $behind[$address($link)] ?? null]))
@if($as === 'tabs')
<nav class="jd-tabs" aria-label="{{ __('Main pages') }}">
    @foreach($places->take(5) as $link)
    <a href="{{ $link['url'] ?? $address($link) }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active']) aria-current="page" @endif><x-dynamic-component :component="$link['icon'] ?? 'ri-arrow-right-line'" aria-hidden="true" /><span>{{ $link['name'] }}</span>@if($nextDue && $address($link) === rtrim(route('invoices'), '/'))<em><span class="sr-only">{{ __($o . 'outstanding') }}</span></em>@endif<x-navigation.count :link="$link" /></a>
    @endforeach
</nav>
@else
@php($extra = collect($topLinks)->flatMap(fn ($link) => empty($link['children']) ? [$link] : $link['children'])->filter(fn ($link) => ($link['condition'] ?? true) && !empty($link['url']) && !in_array(rtrim($link['url'], '/'), [...$dashboardUrls, rtrim(route('home'), '/')], true)))
@php($rest = $places->slice(6)->map(fn ($link) => ['name' => $link['name'], 'url' => $address($link), 'spa' => $link['spa'] ?? true, 'active' => $link['active'], 'count' => $link['count'] ?? 0]))
@php($more = array_merge($rest->values()->all(), $more, $extra->all(), ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
<nav class="jd-ways" aria-label="{{ __('Main pages') }}">
    @foreach($places->take(6) as $link)
    <a class="jd-way" href="{{ $link['url'] ?? $address($link) }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active']) aria-current="page" @endif><b>{{ $link['name'] }}<x-navigation.count :link="$link" /></b>@if($link['say'])<span aria-hidden="true"><b>{{ $link['say'][0] }}</b>{{ $link['say'][1] }}</span>@endif</a>
    @endforeach
    <i class="jd-lens" aria-hidden="true"></i>
    <x-navigation.more :links="$more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()" />
</nav>
@endif
