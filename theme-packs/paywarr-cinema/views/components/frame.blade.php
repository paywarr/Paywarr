@props(['kind' => 'page'])
<div class="pw-frame cn-frame {{ $kind === 'auth' ? 'cn-door' : 'pw-frame-page cn-page' }}">
    @if($kind === 'auth')
    <x-scene class="cn-door-scene" />
    @endif
    <div class="{{ $kind === 'auth' ? 'cn-door-panel' : 'cn-native' }}">{{ $slot }}</div>
</div>
