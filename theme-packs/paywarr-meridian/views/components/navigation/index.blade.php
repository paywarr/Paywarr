@guest
@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
@else
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
@endguest
<x-navigation.scope class="mr-nav">
    @auth
    <aside class="mr-side" aria-label="{{ config('app.name') }}">
        <div class="mr-side-brand">@include('parts.nav.brand')</div>
        {{-- The places a member looks for things; the one this page is in shows its other pages. --}}
        <nav class="mr-side-links" data-pw-places aria-label="{{ __('paywarr-theme::overview.places.menu') }}">
            @foreach($places as $place)
            @php($child = $place['active'] && collect($place['links'])->contains('active', true))
            <a class="mr-link" href="{{ $place['url'] }}" @if(!empty($place['screens'])) data-screens="{{ implode(' ', $place['screens']) }}" @endif @if($place['spa']) wire:navigate @endif @if($place['active']) aria-current="{{ $child ? 'true' : 'page' }}" @endif>{{ $place['name'] }}<x-navigation.count :link="$place" /></a>
            @if($place['active'])
            @foreach($place['links'] as $link)<x-navigation.item :link="$link" child />@endforeach
            @endif
            @endforeach
            <x-navigation.more :links="$rest" />
        </nav>
        @if($staff && ($staff['staffPanel'] ?? false))
        <nav class="mr-side-staff" aria-label="{{ $staff['name'] }}"><x-navigation.item :link="['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]" /></nav>
        @endif
    </aside>
    @endauth
    <header class="mr-top">
        <div class="mr-top-brand">@include('parts.nav.brand')</div>
        @guest
        <nav class="mr-top-links" aria-label="{{ config('app.name') }}">
            @foreach($topLinks as $link)<x-navigation.item :link="$link" />@endforeach
        </nav>
        @endguest
        @include('parts.nav.studio-bar')
        <div class="mr-top-tools">
            @include('parts.nav.tools')
        </div>
    </header>
    @include('parts.nav.drawer')
</x-navigation.scope>
