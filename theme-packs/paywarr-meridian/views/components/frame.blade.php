@props(['kind' => 'page', 'title' => null, 'back' => null])
<div class="pw-frame {{ $kind === 'auth' ? 'mr-auth' : 'pw-frame-page mr-page' }}">
    @if($kind === 'auth')
    <a class="mr-auth-brand" href="{{ route('home') }}" wire:navigate><x-logo class="h-10" /><span>{{ config('app.name') }}</span></a>
    <div class="mr-auth-sheet">{{ $slot }}</div>
    @else
    @if($back)<a class="pw-back" href="{{ $back[0] }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $back[1] }}</a>@endif
    <header class="mr-head"><h1>{{ $title ?? __('navigation.account') }}</h1></header>
    @if($kind === 'account')
    <x-navigation.account-tabs />
    <div class="mr-sheet pw-sets">{{ $slot }}</div>
    @else
    {{ $slot }}
    @endif
    @endif
</div>
