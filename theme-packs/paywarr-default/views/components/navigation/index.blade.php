@php(require base_path('themes/paywarr/data/texts.php'))
@auth
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
@endauth
<x-navigation.scope class="pd-nav" style="--pd-n: {{ count($dock ?? []) + 1 }}">
    @auth
    <aside class="pd-side" aria-label="{{ config('app.name') }}">
        <div class="pd-brand">@include('parts.nav.brand')</div>
        <nav data-pw-places aria-label="{{ __('paywarr-theme::overview.places.menu') }}">
            @foreach($places as $place)<x-navigation.place :place="$place" />@endforeach
            <x-navigation.more :links="$rest"><x-ri-more-2-line aria-hidden="true" /></x-navigation.more>
        </nav>
        @if($staff && ($staff['staffPanel'] ?? false))
        <a class="pd-staff" href="{{ route('filament.admin.pages.dashboard') }}"><x-ri-settings-3-line aria-hidden="true" /><span>{{ __('navigation.admin') }}</span></a>
        @endif
    </aside>
    @endauth
    <header class="pd-top">
        <div class="pd-top-brand">@include('parts.nav.brand')</div>
        @guest
        @php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
        <nav class="pd-top-links" aria-label="{{ __('paywarr-theme::overview.places.menu') }}">
            @foreach($topLinks as $link)
            @foreach($link['children'] ?? [$link] as $one)<a href="{{ $one['url'] }}" @if($one['spa'] ?? true) wire:navigate @endif @if($one['active'] ?? false) aria-current="page" @endif>{{ $one['name'] }}</a>@endforeach
            @endforeach
        </nav>
        @endguest
        @include('parts.nav.studio-bar')
        <div class="pd-tools">@include('parts.nav.tools')</div>
    </header>
    @auth
    <nav class="pd-dock" aria-label="{{ __('paywarr-theme::overview.places.menu') }}">
        @foreach($dock as $key)<x-navigation.place :place="['count' => $key === 'support' ? $places[$key]['count'] : 0] + $places[$key]" />@endforeach
        {{-- The menu's own button (parts.nav.tools) lies over this place on a phone. --}}
        <span class="pd-dock-more" aria-hidden="true">{{ __('paywarr-theme::overview.places.more') }}</span>
    </nav>
    @endauth
    @include('parts.nav.drawer')
</x-navigation.scope>
