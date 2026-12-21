@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
<x-navigation.scope class="sx-top">
    <div class="sx-top-inner">
        @include('parts.nav.brand')
        <nav class="sx-links" aria-label="{{ config('app.name') }}">
            @foreach($topLinks as $link)
            @if(!empty($link['children']))
            <details class="sx-menu"><summary @if($link['active'] ?? false) data-current @endif>{{ $link['name'] }}</summary>
                <div>@foreach($link['children'] as $child)<a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>@endforeach</div>
            </details>
            @else
            <a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
            @endif
            @endforeach
            @auth
            @foreach($sections as $section)
            @if($section['key'] === 'staff')<x-navigation.more :links="$more" />@endif
            @if($section['staffPanel'] ?? false)<a href="{{ route('filament.admin.pages.dashboard') }}">{{ __('navigation.admin') }}</a>@endif
            @endforeach
            @endauth
        </nav>
        <div class="sx-tools">@include('parts.nav.tools')</div>
    </div>
    @include('parts.nav.drawer')
</x-navigation.scope>
