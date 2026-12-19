@props(['kind' => 'page'])
<div class="pw-frame cn-frame {{ $kind === 'auth' ? 'cn-door' : 'pw-frame-page cn-page' }}">
    @if($kind === 'auth')
    <x-scene class="cn-door-scene" :screen="3" />
    @endif
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="{{ $kind === 'auth' ? 'cn-door-panel' : 'cn-native' }}">{{ $slot }}</div>
</div>
