@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
<x-navigation.scope class="mc-nav">
    <div class="mc-line">
        <div class="mc-line-brand">@include('parts.nav.brand')</div>
        <ul class="mc-cats">
            @foreach($topLinks as $link)
            @continue(auth()->check() && in_array(rtrim($link['url'] ?? '', '/'), $dashboardUrls, true))
            <li>
                @if(empty($link['children']))
                <a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
                @else
                <details name="mc-cats"><summary>{{ $link['name'] }}</summary><ul>@foreach($link['children'] as $child)<li><a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif>{{ $child['name'] }}</a></li>@endforeach</ul></details>
                @endif
            </li>
            @endforeach
        </ul>
        <div class="mc-line-tools">@include('parts.nav.tools')</div>
    </div>
    @auth
    <div class="mc-account">
        <ul>
            <li><a href="{{ route('dashboard') }}" wire:navigate @if(request()->routeIs('dashboard')) aria-current="page" @endif>{{ __('Overview') }}</a></li>
            @foreach($sections as $section)
            @foreach($section['links'] as $link)
            @php($to = $link['url'] ?? $link['children'][0]['url'] ?? null)
            @continue(!$to || rtrim($to, '/') === rtrim(route('dashboard'), '/'))
            <li><a href="{{ $to }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a></li>
            @endforeach
            @if($section['key'] === 'staff' && $more)<li><x-navigation.more :links="$more" /></li>@endif
            @if($section['staffPanel'] ?? false)<li class="mc-account-staff"><a href="{{ route('filament.admin.pages.dashboard') }}">{{ __('navigation.admin') }}</a></li>@endif
            @endforeach
        </ul>
    </div>
    @endauth
    @include('parts.nav.drawer')
</x-navigation.scope>
