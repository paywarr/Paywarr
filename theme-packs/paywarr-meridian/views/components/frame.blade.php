@props(['kind' => 'page'])
<div class="pw-frame {{ $kind === 'auth' ? 'mr-auth' : 'pw-frame-page mr-page' }}">
    @if($kind === 'auth')
    <a class="mr-auth-brand" href="{{ route('home') }}" wire:navigate><x-logo class="h-10" /><span>{{ config('app.name') }}</span></a>
    <div class="mr-auth-sheet">{{ $slot }}</div>
    @else
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="mr-sheet mr-native">{{ $slot }}</div>
    @endif
</div>
