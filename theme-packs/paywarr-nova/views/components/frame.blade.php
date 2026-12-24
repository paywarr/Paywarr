@props(['kind' => 'page'])
<div class="pw-frame {{ $kind === 'auth' ? 'nv-hero nv-auth' : 'pw-frame-page nv-wrap is-narrow' }}">
    @if($kind === 'auth')
    <div class="nv-scene"><x-picture :src="(require base_path('themes/paywarr/data/picture.php'))('art_door')" key="forest" :lazy="false" /><i class="nv-beam"></i></div>
    <div class="nv-wrap"><div class="nv-form">{{ $slot }}</div></div>
    @else
    @if($kind === 'account')<header class="nv-head"><p class="nv-h1">{{ __('navigation.account') }}</p></header><x-navigation.account-tabs />@endif
    <div class="nv-pane nv-native {{ $kind === 'account' ? 'nv-account' : '' }}">{{ $slot }}</div>
    @endif
</div>
