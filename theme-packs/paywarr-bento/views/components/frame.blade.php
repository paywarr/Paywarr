@props(['kind' => 'page'])
<div class="pw-frame bn-page {{ $kind === 'auth' ? 'bn-entry' : 'pw-frame-page' }}">
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="bn-tile bn-native">{{ $slot }}</div>
    @if($kind === 'auth')<x-blocks />@endif
</div>
