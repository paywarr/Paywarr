@props(['kind' => 'page'])
<div class="pw-frame {{ $kind === 'auth' ? 'nv-auth' : 'pw-frame-page nv-page is-narrow' }}">
    @if($kind === 'auth')
    @php($door = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    <div class="nv-pane nv-form">{{ $slot }}</div>
    @if($door)<img class="nv-photo" src="{{ $door }}" alt="" decoding="async">@endif
    @else
    @if($kind === 'account')<header class="nv-head"><p class="nv-h1">{{ __('navigation.account') }}</p></header><x-navigation.account-tabs />@endif
    <div class="nv-native {{ $kind === 'account' ? 'nv-account' : '' }}">{{ $slot }}</div>
    @endif
</div>
