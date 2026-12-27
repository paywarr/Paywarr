{{-- On a phone: the four places used most, at the thumb. Every other one is in the menu at the top. --}}
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
<nav class="mr-dock" aria-label="{{ __('paywarr-theme::overview.places.menu') }}">
    @foreach($dock as $key)
    <a href="{{ $places[$key]['url'] }}" @if(!empty($places[$key]['screens'])) data-screens="{{ implode(' ', $places[$key]['screens']) }}" @endif @if($places[$key]['spa']) wire:navigate @endif @if($places[$key]['active']) aria-current="page" @endif><x-dynamic-component :component="$places[$key]['icon']" aria-hidden="true" /><span>{{ $places[$key]['name'] }}</span><x-navigation.count :link="$places[$key]" /></a>
    @endforeach
</nav>
