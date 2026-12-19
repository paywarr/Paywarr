@props(['kind' => 'page'])
<div class="pw-frame {{ $kind === 'auth' ? 'pp-auth' : 'pw-frame-page pp-page' }}">
    @if($kind === 'auth')
    <x-engraving />
    <a class="pp-auth-brand" href="{{ route('home') }}" wire:navigate><x-logo class="h-12" /><span>{{ config('app.name') }}</span></a>
    <div class="pp-auth-sheet">{{ $slot }}</div>
    @else
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="pp-sheet pp-native">{{ $slot }}</div>
    @endif
</div>
