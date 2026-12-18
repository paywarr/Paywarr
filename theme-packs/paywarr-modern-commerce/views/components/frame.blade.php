@props(['kind' => 'page'])
<div class="pw-frame {{ ['auth' => 'mc-sign', 'account' => 'pw-frame-page mc-page'][$kind] ?? 'pw-frame-page mc-page' }}">
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="mc-native">{{ $slot }}</div>
</div>
