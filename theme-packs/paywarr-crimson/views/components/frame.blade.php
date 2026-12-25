@props(['kind' => 'page'])
<div @class(['pw-frame cr-wrap cr-page', 'pw-frame-page cr-slim' => $kind !== 'auth', 'cr-door' => $kind === 'auth'])>
    @if($kind === 'account')
    <header class="cr-page-h"><p class="cr-h1">{{ __('navigation.account') }}</p></header>
    <x-navigation.account-tabs />
    @endif
    @if($kind === 'auth')
    {{-- The way in: a pass whose edge is lit as far as you have come, and the form under it. --}}
    @php($picture = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    @if($picture)<img class="cr-photo" src="{{ $picture }}" alt="" decoding="async">@endif
    <div class="cr-desk"><x-pass /><div class="cr-pane cr-form">{{ $slot }}</div></div>
    @else
    <div @class(['cr-native', 'cr-pane cr-pad' => $kind === 'account'])>{{ $slot }}</div>
    @endif
</div>
