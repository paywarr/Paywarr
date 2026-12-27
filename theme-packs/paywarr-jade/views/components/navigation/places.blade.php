@props(['as'])
{{-- The member's places: in the guide each with what is behind it, on a phone as a bar. Everything else is under "More" and in the menu. --}}
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($tickets = $as === 'guide' ? (require base_path('themes/paywarr/data/dashboard.php'))()['tickets'] : 0)
@php($o = 'paywarr-theme::overview.')
@php($next = collect($renewals)->firstWhere('renews'))
@php($behind = [
    'home' => $next ? [$next['title'], __($o . 'time.due', ['date' => $next['renews']])] : [__($o . 'no_renewal'), ''],
    'subscriptions' => [$activeCount . ' ' . Str::lower(__('dashboard.active_services')), collect($renewals)->pluck('title')->take(3)->implode(', ')],
    'billing' => $nextDue ? [$nextDue['total'], __('invoices.due_date') . ' ' . $nextDue['due']] : [__($o . 'nothing_due'), ''],
    'support' => [$tickets ? trans_choice($o . 'waiting', $tickets, ['count' => $tickets]) : __('ticket.create_ticket'), ''],
    'shop' => [__($o . 'plans_title'), __($o . 'explore')],
])
@if($as === 'tabs')
<nav class="jd-tabs" aria-label="{{ __('Main pages') }}">
    @foreach(array_intersect_key($places, array_flip($dock)) as $link)
    <a href="{{ $link['url'] }}" @if(!empty($link['screens'])) data-screens="{{ implode(' ', $link['screens']) }}" @endif @if($link['spa']) wire:navigate @endif @if($link['active']) aria-current="page" @endif><x-dynamic-component :component="$link['icon']" aria-hidden="true" /><span>{{ $link['name'] }}</span><x-navigation.count :link="$link" /></a>
    @endforeach
</nav>
@else
@php($more = array_merge($rest, ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
<nav class="jd-ways" data-pw-places aria-label="{{ __('Main pages') }}">
    @foreach($places as $link)
    @php($say = $behind[$link['key']] ?? null)
    <a class="jd-way" href="{{ $link['url'] }}" @if(!empty($link['screens'])) data-screens="{{ implode(' ', $link['screens']) }}" @endif @if($link['spa']) wire:navigate @endif @if($link['active']) aria-current="page" @endif><b>{{ $link['name'] }}<x-navigation.count :link="$link" /></b>@if($say)<span aria-hidden="true"><b>{{ $say[0] }}</b>{{ $say[1] }}</span>@endif</a>
    @endforeach
    <i class="jd-lens" aria-hidden="true"></i>
    <x-navigation.more :links="$more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()" />
</nav>
@endif
