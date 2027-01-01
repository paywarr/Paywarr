@props(['kind' => 'page', 'title' => null, 'back' => null])
<div class="pw-frame {{ $kind === 'auth' ? 'jd-page' : 'pw-frame-page jd-page' }}">
    @if($kind === 'auth')
    @php($door = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    {{-- Two halves of a door with light in the gap: the shop, and the way in. --}}
    <div class="jd-gate">
        <div class="jd-plate jd-leaf" @if(!$door) aria-hidden="true" @endif>@if($door)<img class="jd-photo" src="{{ $door }}" alt="" decoding="async">@else<x-mark /><p>{{ config('app.name') }}</p>@endif</div>
        <i class="jd-gap" aria-hidden="true"></i>
        <div class="jd-plate jd-form">{{ $slot }}</div>
    </div>
    @else
    @if($back)<a class="pw-back" href="{{ $back[0] }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $back[1] }}</a>@endif
    <header class="jd-head"><h1>{{ $title ?? __('navigation.account') }}</h1></header>
    @if($kind === 'account')
    <x-navigation.account-tabs />
    <div class="jd-plate pw-sets">{{ $slot }}</div>
    @else
    {{ $slot }}
    @endif
    @endif
</div>
